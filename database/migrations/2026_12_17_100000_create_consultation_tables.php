<?php

use App\Models\ConsultationType;
use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Case Consultation Center (1.8). Only new tables are added; no existing table or row changes.
 * Clinical text and files are encrypted with the consultation keyring (see ConsultationVault),
 * so the columns holding them are plain text/blob columns containing ciphertext.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_types', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('kind', 30); // educational | second_opinion | clinical
            $t->text('description')->nullable();
            $t->text('guidance')->nullable();
            $t->unsignedSmallInteger('response_hours')->default(72);
            $t->unsignedSmallInteger('retention_months')->default(24); // 0 = never deleted automatically
            $t->string('deletion_policy', 20)->default('grace'); // grace | retain
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('consultation_reviewers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('credentials')->nullable();
            $t->text('license_number')->nullable();
            $t->string('license_country', 60)->nullable();
            $t->json('kinds')->nullable();
            $t->unsignedSmallInteger('max_open')->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('verified_at')->nullable();
            $t->date('expires_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('consultation_reviewer_topic', function (Blueprint $t) {
            $t->foreignId('consultation_reviewer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $t->primary(['consultation_reviewer_id', 'topic_id']);
        });

        Schema::create('consultations', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 16)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('consultation_type_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 30);
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 160)->nullable();
            $t->string('status', 30)->default('draft')->index();
            $t->string('submitter_role', 20)->default('clinician');
            $t->string('eye', 3)->nullable();
            $t->unsignedTinyInteger('patient_age')->nullable();
            $t->string('patient_sex', 10)->nullable();
            $t->longText('clinical')->nullable();            // encrypted JSON
            $t->text('wrapped_key')->nullable();             // data key, wrapped by the active master key
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->string('close_reason', 40)->nullable();
            $t->timestamp('due_at')->nullable()->index();
            $t->timestamp('last_activity_at')->nullable();
            $t->unsignedTinyInteger('reopen_count')->default(0);
            $t->unsignedTinyInteger('follow_up_count')->default(0);
            $t->json('consent')->nullable();
            $t->text('submitter_snapshot')->nullable();      // encrypted name/email, kept when the account is deleted
            $t->boolean('legal_hold')->default(false);
            $t->string('legal_hold_reason')->nullable();
            $t->timestamp('deletion_requested_at')->nullable();
            $t->timestamp('purge_after')->nullable()->index();
            $t->timestamp('purged_at')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['user_id', 'status']);
            $t->index(['assigned_to', 'status']);
        });

        Schema::create('consultation_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 30);
            $t->boolean('is_internal')->default(false);
            $t->longText('body')->nullable(); // encrypted JSON
            $t->timestamps();
        });

        Schema::create('consultation_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('consultation_message_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('state', 12)->default('pending'); // pending | attached
            $t->string('path');
            $t->string('preview_path')->nullable();
            $t->text('name');                 // encrypted original file name
            $t->string('mime', 60);
            $t->string('extension', 8);
            $t->unsignedBigInteger('size');
            $t->char('sha256', 64);
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->foreignId('modality_id')->nullable()->constrained()->nullOnDelete();
            $t->string('eye', 3)->nullable();
            $t->date('taken_on')->nullable();
            $t->timestamps();
        });

        Schema::create('consultation_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event', 40);
            $t->string('from_status', 30)->nullable();
            $t->string('to_status', 30)->nullable();
            $t->json('data')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('consultation_reads', function (Blueprint $t) {
            $t->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('read_at');
            $t->primary(['consultation_id', 'user_id']);
        });

        ConsultationType::ensureDefaults();

        if (Schema::hasTable('roles') && Role::query()->exists()) {
            Permissions::sync(); // adds the consultation permissions; existing roles are not changed
        }
    }

    public function down(): void
    {
        foreach (['consultation_reads', 'consultation_events', 'consultation_files', 'consultation_messages', 'consultations', 'consultation_reviewer_topic', 'consultation_reviewers', 'consultation_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

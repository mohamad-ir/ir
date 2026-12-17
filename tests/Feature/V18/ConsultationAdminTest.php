<?php

use App\Filament\Pages\Consultations\ConsultationKeys;
use App\Filament\Pages\Consultations\ConsultationReports;
use App\Filament\Pages\Settings\ConsultationSettings;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ConsultationReviewers\Pages\CreateConsultationReviewer;
use App\Filament\Resources\ConsultationReviewers\Pages\ListConsultationReviewers;
use App\Filament\Resources\Consultations\Pages\ListConsultations;
use App\Filament\Resources\Consultations\Pages\ViewConsultation;
use App\Filament\Resources\ConsultationTypes\Pages\ListConsultationTypes;
use App\Models\ActivityLog;
use App\Models\ConsultationReviewer;
use App\Services\Consultations\ConsultationVault;
use App\Support\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seedRoles();
    Mail::fake();
    cnSetup();
});

it('renders every management page for a super administrator', function () {
    $case = cnSubmitted(cnMember());
    $this->actingAsStaff();

    Livewire::test(ListConsultations::class)->assertOk()->assertCanSeeTableRecords([$case]);
    Livewire::test(ViewConsultation::class, ['record' => $case->reference])->assertOk()->assertSee($case->reference)->assertDontSee('Persistent fluid');
    Livewire::test(ListConsultationTypes::class)->assertOk()->assertSee('Second opinion');
    Livewire::test(ListConsultationReviewers::class)->assertOk();
    Livewire::test(ConsultationSettings::class)->assertOk();
    Livewire::test(ConsultationKeys::class)->assertOk()->assertSee('k1');
    Livewire::test(ConsultationReports::class)->assertOk();
});

it('keeps clinical content closed in the dashboard until a view_all holder opens it, and logs that', function () {
    $case = cnSubmitted(cnMember());
    $admin = $this->actingAsStaff();

    Livewire::test(ViewConsultation::class, ['record' => $case->reference])->assertActionHidden('reveal');

    $admin->givePermissionTo('consultations.view_all');
    Livewire::test(ViewConsultation::class, ['record' => $case->reference])
        ->callAction('reveal')->assertSee('Persistent fluid')->assertSee('Continue anti-VEGF?');
    expect(ActivityLog::where('event', 'consultation.viewed')->where('subject_id', $case->id)->where('user_id', $admin->id)->exists())->toBeTrue();
});

it('assigns a case from the dashboard', function () {
    $case = cnSubmitted(cnMember());
    $reviewer = cnReviewer();
    $this->actingAsStaff();

    Livewire::test(ListConsultations::class)->callTableAction('assign', $case, ['reviewer' => $reviewer->id])->assertHasNoTableActionErrors();
    expect($case->refresh()->assigned_to)->toBe($reviewer->id)->and($case->status)->toBe('assigned');
});

it('keeps the management area from editors and other staff', function () {
    $case = cnSubmitted(cnMember());
    $this->actingAsStaff('editor');

    $this->get('/admin/consultations/cases')->assertForbidden();
    $this->get('/admin/consultations/cases/'.$case->reference)->assertForbidden();
    $this->get('/admin/consultations/settings')->assertForbidden();
    $this->get('/admin/consultations/keys')->assertForbidden();
    $this->get('/admin/consultations/reviewers')->assertForbidden();
});

it('creates a reviewer and grants answering only to that account', function () {
    $doctor = cnMember();
    $admin = $this->actingAsStaff();

    Livewire::test(CreateConsultationReviewer::class)->fillForm([
        'user_id' => $doctor->id, 'credentials' => 'MD', 'kinds' => ['educational'], 'max_open' => 5, 'is_active' => true, 'can_respond' => true,
    ])->call('create')->assertHasNoFormErrors();

    $profile = ConsultationReviewer::where('user_id', $doctor->id)->firstOrFail();
    expect($profile->verified_by)->toBe($admin->id)->and($profile->isCurrent())->toBeTrue()
        ->and($doctor->fresh()->hasDirectPermission('consultations.respond'))->toBeTrue()
        ->and($admin->fresh()->hasDirectPermission('consultations.respond'))->toBeFalse();
});

it('refuses to switch consultations on without keys and versions a changed consent text', function () {
    $this->actingAsStaff();
    Settings::set('consultations.mode', 'off');
    $vault = app(ConsultationVault::class);
    File::delete($vault->keyPath());
    $vault->reset();
    expect($vault->isReady())->toBeFalse();

    Livewire::test(ConsultationSettings::class)->set('data.consultations.mode', 'on')->call('save')->assertHasErrors();
    expect(Settings::get('consultations.mode'))->toBe('off');

    Settings::set('consultations.sealed_keyring', null);
    cnSetup('off');
    Livewire::test(ConsultationSettings::class)->set('data.consultations.mode', 'on')->set('data.consultations.consent_text', 'New declaration')->call('save')->assertHasNoErrors();
    expect(Settings::get('consultations.mode'))->toBe('on')->and((int) Settings::get('consultations.consent_version'))->toBe(2)
        ->and(Settings::get('consultations.sealed_keyring'))->not->toBeNull();
});

it('hides consultation access entries from staff without the audit permission', function () {
    $case = cnSubmitted(cnMember());
    ActivityLog::record('consultation.viewed', 'Consultation opened', $case);
    $this->actingAsStaff('administrator');

    Livewire::test(ListActivityLogs::class)->assertDontSee('Consultation opened');
});

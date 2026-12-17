<?php

use App\Filament\Resources\Consultations\Pages\ViewConsultation;
use App\Mail\ConsultationUpdate;
use App\Models\ActivityLog;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\ConsultationType;
use App\Services\Consultations\ConsultationVault;
use App\Services\Consultations\ConsultationWorkflow;
use App\Support\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

// Regressions for the findings of the 1.8 security review.

beforeEach(function () {
    $this->seedRoles();
    Mail::fake();
    $this->vault = cnSetup();
});

it('cannot reveal clinical content in the dashboard by setting the Livewire property', function () {
    $case = cnSubmitted(cnMember());
    $this->actingAsStaff(); // super administrator without "read every case"

    expect(fn () => Livewire::test(ViewConsultation::class, ['record' => $case->reference])->set('revealed', true))
        ->toThrow(CannotUpdateLockedPropertyException::class);
    expect(ActivityLog::where('event', 'consultation.viewed')->exists())->toBeFalse();
});

it('never loses a rotated key when an older recovery kit is imported', function () {
    $oldKit = $this->vault->recoveryKit();
    $this->vault->rotate(CN_PASSPHRASE);
    $case = cnSubmitted(cnMember());
    expect($case->wrapped_key)->toStartWith('k2:');

    // same passphrase: the old kit and the newer copy are merged
    File::delete($this->vault->keyPath());
    $this->vault->reset();
    $this->vault->importRecoveryKit($oldKit, CN_PASSPHRASE);
    $this->vault->reset();
    expect(Settings::get('consultations.sealed_keyring')['key_ids'])->toContain('k2')
        ->and($case->fresh()->clinical()['summary'])->toBe('VA 6/12, SRF on OCT');

    // passphrase changed since the old kit: the newer copy cannot be opened with it, so the import is refused
    $this->vault->changePassphrase('the newer passphrase');
    File::delete($this->vault->keyPath());
    $this->vault->reset();
    expect(fn () => $this->vault->importRecoveryKit($oldKit, CN_PASSPHRASE))->toThrow(RuntimeException::class, 'older');
    expect(Settings::get('consultations.sealed_keyring')['key_ids'])->toContain('k2');
    $this->vault->unlock('the newer passphrase');
    $this->vault->reset();
    expect($case->fresh()->clinical()['summary'])->toBe('VA 6/12, SRF on OCT');
});

it('merges keys when a kit is imported and keeps the recovery copy in step with the key file', function () {
    $oldKit = $this->vault->recoveryKit();
    $this->vault->rotate(CN_PASSPHRASE);
    $case = cnSubmitted(cnMember());

    // the key file holds k1+k2, the database copy is lost and only the old kit is at hand
    Settings::set('consultations.sealed_keyring', null);
    $this->vault->reset();
    $this->vault->importRecoveryKit($oldKit, CN_PASSPHRASE);
    expect(Settings::get('consultations.sealed_keyring')['key_ids'])->toEqualCanonicalizing(['k1', 'k2']);
    $this->vault->reset();
    expect($case->fresh()->clinical()['question'])->toBe('Continue anti-VEGF?');
});

it('never gives one case two data keys when requests run in parallel', function () {
    $member = cnMember();
    $case = Consultation::create(['user_id' => $member->id, 'consultation_type_id' => ConsultationType::first()->id, 'kind' => 'educational', 'status' => 'draft']);
    $a = Consultation::find($case->id);
    $b = Consultation::find($case->id); // loaded before either request stored a key

    $first = $this->vault->dataKey($a);
    $second = (new ConsultationVault)->dataKey($b);
    expect($second)->toBe($first);

    $started = app(ConsultationWorkflow::class)->start(cnMember(), ConsultationType::first());
    expect($started->fresh()->wrapped_key)->not->toBeNull();
});

it('does not show members the names of files attached to internal notes', function () {
    $member = cnMember();
    $case = cnSubmitted($member);
    $reviewer = cnReviewer();
    $workflow = app(ConsultationWorkflow::class);
    $workflow->assign($case, $reviewer, $reviewer);
    $note = $workflow->note($case->refresh(), $reviewer, 'See attached');
    $file = (new ConsultationFile)->forceFill(['consultation_id' => $case->id, 'consultation_message_id' => $note->id, 'user_id' => $reviewer->id, 'state' => 'attached', 'name' => 'x', 'path' => 'x', 'mime' => 'image/jpeg', 'extension' => 'jpg', 'size' => 1, 'sha256' => 'x']);
    $file->setRelation('consultation', $case);
    $file->setDisplayName('INTERNAL-SECRET-NAME.jpg');
    $file->save();

    $this->actingAs($member)->get("/account/consultations/{$case->reference}")->assertOk()->assertDontSee('INTERNAL-SECRET-NAME');
    expect($this->actingAs($member)->get('/account/export')->assertOk()->streamedContent())->not->toContain('INTERNAL-SECRET-NAME');
});

it('keeps reviewers off their own cases and notes off finished cases', function () {
    $reviewer = cnReviewer();
    $case = cnSubmitted($reviewer); // a reviewer submits a case of their own
    $workflow = app(ConsultationWorkflow::class);
    Settings::set('consultations.assignment', 'claim');

    expect($workflow->eligibleReviewers($case)->pluck('user_id'))->not->toContain($reviewer->id)
        ->and($reviewer->can('claim', $case))->toBeFalse()
        ->and(fn () => $workflow->assign($case, $this->staff(), $reviewer))->toThrow(ValidationException::class);

    $other = cnSubmitted(cnMember());
    $workflow->assign($other, $reviewer, $reviewer);
    $workflow->close($other->refresh(), $reviewer);
    expect(fn () => $workflow->note($other->refresh(), $reviewer, 'late'))->toThrow(ValidationException::class);
});

it('links manager emails to the dashboard case page', function () {
    Settings::set('consultations.manager_email', 'cases@example.test');
    $case = cnSubmitted(cnMember());

    Mail::assertQueued(ConsultationUpdate::class, fn ($mail) => $mail->hasTo('cases@example.test')
        && str_ends_with($mail->url, '/consultations/cases/'.$case->reference));
    $this->actingAsStaff();
    $this->get(parse_url(url(config('cms.admin_path').'/consultations/cases/'.$case->reference), PHP_URL_PATH))->assertOk();
});

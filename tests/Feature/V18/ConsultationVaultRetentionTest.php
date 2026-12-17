<?php

use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Services\Consultations\ConsultationRetention;
use App\Services\Consultations\ConsultationWorkflow;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seedRoles();
    Mail::fake();
    $this->vault = cnSetup();
});

/* ---------------- Keys ---------------- */

it('keeps case data unreadable without the key and recovers it with the passphrase after a "server move"', function () {
    $case = cnSubmitted(cnMember());
    $raw = $case->getRawOriginal('clinical');

    // the key file disappears (new server, restored backup) — the sealed copy is still in the database
    File::delete($this->vault->keyPath());
    $this->vault->reset();
    expect($this->vault->status())->toBe('locked')->and(fn () => $case->fresh()->clinical())->toThrow(RuntimeException::class);
    $this->actingAs($case->user)->get('/account/consultations')->assertStatus(503);

    expect(fn () => $this->vault->unlock('wrong passphrase here'))->toThrow(RuntimeException::class);
    $this->vault->unlock(CN_PASSPHRASE);
    $this->vault->reset();
    expect($this->vault->status())->toBe('ready')->and($case->fresh()->clinical()['summary'])->toBe('VA 6/12, SRF on OCT')
        ->and($raw)->not->toContain('SRF')->and(json_encode(Settings::get('consultations.sealed_keyring')))->not->toContain('SRF');
});

it('cannot be opened with the application key alone', function () {
    $case = cnSubmitted(cnMember());
    expect(fn () => Crypt::decryptString($case->getRawOriginal('clinical')))->toThrow(Exception::class)
        ->and(fn () => Crypt::decryptString(json_encode(Settings::get('consultations.sealed_keyring'))))->toThrow(Exception::class);
});

it('rotates the master key and re-wraps data keys in batches', function () {
    $a = cnSubmitted(cnMember());
    $b = cnSubmitted(cnMember());
    expect($a->wrapped_key)->toStartWith('k1:');

    expect(fn () => $this->vault->rotate('not the passphrase'))->toThrow(RuntimeException::class);
    expect($this->vault->rotate(CN_PASSPHRASE))->toBe('k2')->and($this->vault->summary()['pending_rewrap'])->toBe(2);
    $c = cnSubmitted(cnMember());
    expect($c->wrapped_key)->toStartWith('k2:');

    expect($this->vault->rewrapBatch(1))->toBe(1)->and($this->vault->rewrapBatch(10))->toBe(1)->and($this->vault->summary()['pending_rewrap'])->toBe(0);
    $this->vault->reset();
    expect($a->fresh()->clinical()['question'])->toBe('Continue anti-VEGF?')->and($b->fresh()->wrapped_key)->toStartWith('k2:');

    expect($this->vault->removeRetiredKeys(CN_PASSPHRASE))->toBe(1)->and($this->vault->summary()['keys'])->toBe(['k2']);
});

it('restores from a downloaded recovery kit on an empty installation', function () {
    $case = cnSubmitted(cnMember());
    $kit = $this->vault->recoveryKit();
    expect($kit)->not->toContain('VA 6/12');

    File::delete($this->vault->keyPath());
    Settings::set('consultations.sealed_keyring', null);
    $this->vault->reset();
    expect($this->vault->status())->toBe('missing');

    expect(fn () => $this->vault->importRecoveryKit('{"format":"other"}', CN_PASSPHRASE))->toThrow(RuntimeException::class);
    expect(fn () => $this->vault->importRecoveryKit($kit, 'wrong passphrase!!'))->toThrow(RuntimeException::class);
    $this->vault->importRecoveryKit($kit, CN_PASSPHRASE);
    $this->vault->reset();
    expect($case->fresh()->clinical()['summary'])->toBe('VA 6/12, SRF on OCT');
});

it('changes the passphrase without touching case data', function () {
    $case = cnSubmitted(cnMember());
    $this->vault->changePassphrase('a completely new passphrase');
    File::delete($this->vault->keyPath());
    $this->vault->reset();
    expect(fn () => $this->vault->unlock(CN_PASSPHRASE))->toThrow(RuntimeException::class);
    $this->vault->unlock('a completely new passphrase');
    expect($case->fresh()->clinical()['summary'])->toBe('VA 6/12, SRF on OCT');
});

/* ---------------- Retention ---------------- */

function cnClosed(string $kind = 'educational'): Consultation
{
    $case = cnSubmitted(cnMember(), $kind);
    $reviewer = cnReviewer();
    $workflow = app(ConsultationWorkflow::class);
    $workflow->assign($case, $reviewer, $reviewer);
    $workflow->answer($case->refresh(), $reviewer, ['summary' => 'S', 'impression' => 'I']);
    $workflow->close($case->refresh(), $reviewer);

    return $case->refresh();
}

it('schedules deletion by the service retention period and purges by crypto-shredding', function () {
    $case = cnClosed();
    expect($case->purge_after->toDateString())->toBe($case->closed_at->copy()->addMonths(24)->toDateString());

    $this->travelTo($case->purge_after->copy()->addDay());
    expect(app(ConsultationRetention::class)->run())->toBe(1);
    $case = Consultation::withTrashed()->find($case->id);
    expect($case->purged_at)->not->toBeNull()->and($case->wrapped_key)->toBeNull()->and($case->clinical)->toBeNull()
        ->and($case->messages()->count())->toBe(0)->and($case->files()->count())->toBe(0)
        ->and($case->reference)->not->toBeEmpty(); // statistics stub remains
});

it('lets members delete educational cases with a grace period, and restores them on request', function () {
    $case = cnClosed();
    $message = app(ConsultationRetention::class)->requestDeletion($case, $case->user);
    expect($message)->toContain('removed')->and(Consultation::find($case->id))->toBeNull();

    $trashed = Consultation::withTrashed()->find($case->id);
    expect($trashed->purge_after->isFuture())->toBeTrue();
    $this->actingAs($trashed->user)->get("/account/consultations/{$trashed->reference}")->assertNotFound();

    app(ConsultationRetention::class)->restore($trashed, $this->staff());
    expect($trashed->fresh()->trashed())->toBeFalse()->and($trashed->fresh()->deletion_requested_at)->toBeNull();
});

it('keeps legally retained services and legal holds despite a deletion request', function () {
    $opinion = cnClosed('second_opinion');
    expect(ConsultationType::find($opinion->consultation_type_id)->deletion_policy)->toBe('retain');
    $message = app(ConsultationRetention::class)->requestDeletion($opinion, $opinion->user);
    expect($message)->toContain('legal')->and($opinion->fresh()->trashed())->toBeFalse()->and($opinion->fresh()->deletion_requested_at)->not->toBeNull();

    $held = cnClosed();
    app(ConsultationWorkflow::class)->setLegalHold($held, $this->staff(), true, 'Pending complaint');
    app(ConsultationRetention::class)->requestDeletion($held->refresh(), $held->user);
    $this->travelTo(now()->addYears(5));
    app(ConsultationRetention::class)->run();
    expect($held->fresh()->purged_at)->toBeNull()->and($held->fresh()->clinical()['summary'])->toBe('VA 6/12, SRF on OCT');
});

it('handles account deletion by the legal rule of each case', function () {
    $member = cnMember();
    $draft = app(ConsultationWorkflow::class)->start($member, ConsultationType::where('kind', 'educational')->first());
    $open = cnSubmitted($member);
    $retained = cnSubmitted($member, 'second_opinion');

    $member->delete();

    expect(Consultation::withTrashed()->find($draft->id))->toBeNull();
    expect(Consultation::withTrashed()->find($open->id)->purged_at)->not->toBeNull();
    $kept = Consultation::withTrashed()->find($retained->id);
    expect($kept->status)->toBe('withdrawn')->and($kept->purged_at)->toBeNull()->and($kept->user_id)->toBeNull()
        ->and(json_decode(Crypt::decryptString($kept->submitter_snapshot), true)['email'])->toBe($member->email);
});

it('removes unsent drafts after the configured number of days', function () {
    $draft = app(ConsultationWorkflow::class)->start(cnMember(), ConsultationType::where('kind', 'educational')->first());
    $this->travelTo(now()->addDays(31));
    app(ConsultationRetention::class)->run();
    expect(Consultation::withTrashed()->find($draft->id))->toBeNull();
});

it('auto-closes answered cases and reminds members about requested information', function () {
    $case = cnSubmitted(cnMember());
    $reviewer = cnReviewer();
    $workflow = app(ConsultationWorkflow::class);
    $workflow->assign($case, $reviewer, $reviewer);
    $workflow->requestInformation($case->refresh(), $reviewer, 'Please add the fellow eye');

    $this->travelTo(now()->addDays(8));
    $workflow->housekeeping();
    expect($case->fresh()->reminded_at)->not->toBeNull()->and($case->fresh()->status)->toBe('awaiting_info');

    $this->travelTo(now()->addDays(14));
    $workflow->housekeeping();
    expect($case->fresh()->status)->toBe('closed');
});

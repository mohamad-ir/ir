<?php

namespace App\Services\Consultations;

use App\Models\ActivityLog;
use App\Models\Consultation;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;

/**
 * Keeping and deleting medical case data, by the rules of each consultation type:
 *
 * - retention_months: how long a finished case is kept (0 = until deleted by hand);
 * - deletion_policy "grace": a member's deletion request removes the case after a grace period
 *   during which a super administrator can restore it; "retain": the request is recorded and the
 *   case is deleted when its retention period ends (for records the law requires to be kept);
 * - a legal hold stops every deletion until it is lifted.
 *
 * Purging deletes files, messages and clinical text and destroys the case's data key
 * (crypto-shredding). A non-identifying stub stays for the statistics.
 */
class ConsultationRetention
{
    public function __construct(protected ConsultationVault $vault, protected ConsultationFiles $files) {}

    /** Sets when a finished case will be deleted. */
    public function schedule(Consultation $c): void
    {
        $months = (int) ($c->type?->retention_months ?? 24);
        $c->forceFill(['purge_after' => $months > 0 ? ($c->closed_at ?? now())->copy()->addMonths($months) : null])->save();
    }

    /** A member asks for a finished (or draft) case to be deleted. Returns a message for the member. */
    public function requestDeletion(Consultation $c, ?User $by): string
    {
        if ($c->status === 'draft') {
            $this->purge($c, hard: true);

            return 'The draft has been deleted.';
        }
        abort_unless($c->isFinished(), 422, 'Only finished cases can be deleted. Withdraw the case first.');

        $c->forceFill(['deletion_requested_at' => now()])->save();
        app(ConsultationWorkflow::class)->event($c, $by, 'deletion_requested');
        ActivityLog::record('consultation.deletion_requested', "Deletion requested for consultation {$c->reference}", $c);

        if ($c->legal_hold || $c->type?->deletion_policy === 'retain') {
            return $c->purge_after
                ? 'This case must be kept for legal reasons. It will be deleted automatically on '.$c->purge_after->format('j M Y').'.'
                : 'This case must be kept for legal reasons. The site administrator has been informed of your request.';
        }

        $c->forceFill(['purge_after' => now()->addDays((int) Settings::get('consultations.grace_days', 30))])->save();
        $c->delete();

        return 'The case has been removed from your account and will be permanently deleted.';
    }

    /** Super administrators can bring back a case during its grace period. */
    public function restore(Consultation $c, User $by): void
    {
        abort_if($c->purged_at !== null, 422, 'This case has already been permanently deleted.');
        $c->restore();
        $c->forceFill(['deletion_requested_at' => null])->save();
        $this->schedule($c);
        app(ConsultationWorkflow::class)->event($c, $by, 'restored');
        ActivityLog::record('consultation.restored', "Consultation {$c->reference} restored", $c);
    }

    /** The member's account is being deleted. */
    public function accountDeleted(User $user): void
    {
        Consultation::withTrashed()->where('user_id', $user->id)->get()->each(function (Consultation $c) use ($user) {
            if ($c->status === 'draft') {
                $this->purge($c, hard: true);

                return;
            }
            if ($c->isOpen()) {
                $c->forceFill(['status' => 'withdrawn', 'closed_at' => now(), 'close_reason' => 'account_deleted', 'due_at' => null])->save();
                app(ConsultationWorkflow::class)->event($c, null, 'withdrawn', null, 'withdrawn', ['reason' => 'account_deleted']);
                $this->schedule($c);
            }
            if ($c->legal_hold || $c->type?->deletion_policy === 'retain') {
                // Kept for its legal retention period, with an encrypted record of who submitted it.
                $c->forceFill([
                    'submitter_snapshot' => Crypt::encryptString(json_encode(['id' => $user->id, 'name' => $user->name, 'email' => $user->email])),
                    'deletion_requested_at' => now(),
                ])->save();
            } else {
                $this->purge($c);
            }
        });
    }

    /** Scheduler: deletes what is due, plus drafts nobody finished. */
    public function run(int $limit = 50): int
    {
        $done = 0;
        Consultation::withTrashed()->whereNull('purged_at')->where('legal_hold', false)->whereNotNull('purge_after')->where('purge_after', '<=', now())
            ->limit($limit)->get()->each(function (Consultation $c) use (&$done) {
                $this->purge($c);
                $done++;
            });
        $draftDays = (int) Settings::get('consultations.draft_days', 30);
        if ($draftDays > 0) {
            Consultation::where('status', 'draft')->where('updated_at', '<', now()->subDays($draftDays))->limit($limit)->get()
                ->each(function (Consultation $c) use (&$done) {
                    $this->purge($c, hard: true);
                    $done++;
                });
        }

        return $done;
    }

    public function purge(Consultation $c, bool $hard = false): void
    {
        if ($c->legal_hold) {
            return;
        }
        $this->files->deleteAllFor($c);
        $c->messages()->delete();
        $this->vault->forget($c);
        \DB::table('consultation_reads')->where('consultation_id', $c->id)->delete();

        if ($hard) {
            $c->events()->delete();
            $c->forceDelete();

            return;
        }
        $c->forceFill([
            'clinical' => null, 'wrapped_key' => null, 'submitter_snapshot' => null, 'title' => null, 'user_id' => null,
            'patient_age' => null, 'patient_sex' => null, 'eye' => null, 'consent' => null, 'purged_at' => now(),
        ])->saveQuietly();
        ActivityLog::record('consultation.purged', "Consultation {$c->reference} permanently deleted", $c);
    }
}

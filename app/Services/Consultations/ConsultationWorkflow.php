<?php

namespace App\Services\Consultations;

use App\Models\ActivityLog;
use App\Models\Consultation;
use App\Models\ConsultationEvent;
use App\Models\ConsultationMessage;
use App\Models\ConsultationReviewer;
use App\Models\ConsultationType;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place where a case changes status. Each step checks the status it starts from, writes
 * a workflow event (no clinical content), records the activity and sends the notifications.
 * Permission checks happen before (ConsultationPolicy); the rules here are about the case itself.
 */
class ConsultationWorkflow
{
    public function __construct(protected ConsultationNotifier $notifier) {}

    /* ---------------- Members ---------------- */

    /** Whether this member may start a new case; returns the reason when not. */
    public function cannotStart(User $user): ?string
    {
        if (! $user->hasVerifiedEmail()) {
            return 'Please confirm your email address before requesting a consultation.';
        }
        $rule = Settings::get('consultations.eligibility', 'verified');
        if ($rule === 'members' && ! $user->isMember() && ! $user->isStaff()) {
            return 'Consultations are available to members with an active membership.';
        }
        if ($rule === 'stages' && ! in_array($user->career_stage, (array) Settings::get('consultations.eligible_stages', []), true) && ! $user->isStaff()) {
            return 'Consultations are not available for the career stage in your profile.';
        }
        $open = Consultation::where('user_id', $user->id)->whereIn('status', ['draft', ...Consultation::OPEN])->count();
        if ($open >= (int) Settings::get('consultations.max_open', 3)) {
            return 'You have reached the number of open consultations. Close or withdraw one to start another.';
        }
        $month = Consultation::withTrashed()->where('user_id', $user->id)->whereNotNull('submitted_at')->where('submitted_at', '>=', now()->subDays(30))->count();
        if ($month >= (int) Settings::get('consultations.max_per_month', 5)) {
            return 'You have reached the number of consultations for the last 30 days.';
        }

        return null;
    }

    public function start(User $user, ConsultationType $type): Consultation
    {
        if ($reason = $this->cannotStart($user)) {
            throw ValidationException::withMessages(['type' => $reason]);
        }
        $c = Consultation::create(['user_id' => $user->id, 'consultation_type_id' => $type->id, 'kind' => $type->kind, 'status' => 'draft', 'last_activity_at' => now()]);
        app(ConsultationVault::class)->dataKey($c); // the case key exists before any parallel upload or save
        $this->event($c, $user, 'created');

        return $c;
    }

    /** Saves the draft form (validated by the controller). */
    public function saveDraft(Consultation $c, array $data): void
    {
        $this->expect($c, ['draft']);
        $c->fill(collect($data)->only(['topic_id', 'title', 'submitter_role', 'eye', 'patient_age', 'patient_sex'])->all());
        $c->setClinical($data);
        $c->save();
    }

    /** @param  array<int, string>  $accepted  consent items ticked */
    public function submit(Consultation $c, User $user, array $accepted): void
    {
        $this->expect($c, ['draft']);
        $clinical = $c->clinical();
        if (blank($c->title) || blank($c->topic_id) || blank($clinical['summary']) || blank($clinical['question'])) {
            throw ValidationException::withMessages(['title' => 'Please complete the title, topic, case description and your question before submitting.']);
        }
        $required = ['not_emergency', 'deidentified', 'service', 'rights'];
        if (array_diff($required, $accepted) !== []) {
            throw ValidationException::withMessages(['consent' => 'Please confirm every statement before submitting.']);
        }
        if ($reason = $this->cannotSubmitCount($user, $c)) {
            throw ValidationException::withMessages(['consent' => $reason]);
        }

        DB::transaction(function () use ($c, $user, $accepted, $clinical) {
            $message = $this->message($c, $user, 'question', ['text' => $clinical['question']]);
            $c->files()->where('state', 'pending')->where('user_id', $user->id)->update(['state' => 'attached', 'consultation_message_id' => $message->id]);
            $c->forceFill([
                'status' => 'submitted',
                'submitted_at' => now(),
                'due_at' => now()->addHours($c->type?->response_hours ?: 72),
                'consent' => [
                    'version' => (int) Settings::get('consultations.consent_version', 1),
                    'items' => array_values($accepted),
                    'accepted_at' => now()->toIso8601String(),
                    'ip_hash' => hash('sha256', request()?->ip().'|'.config('app.key')),
                ],
            ])->save();
            $this->event($c, $user, 'submitted', 'draft', 'submitted');
        });
        $this->touch($c);
        ActivityLog::record('consultation.submitted', "Consultation {$c->reference} submitted", $c);
        $this->notifier->submitted($c);
    }

    /** Member message: an answer to a request, a follow-up after the opinion, or extra details meanwhile. */
    public function memberMessage(Consultation $c, User $user, string $text): ConsultationMessage
    {
        $this->expect($c, ['submitted', 'assigned', 'in_review', 'awaiting_info', 'answered']);
        $text = $this->cleanText($text);

        return DB::transaction(function () use ($c, $user, $text) {
            $from = $c->status;
            $type = match ($from) {
                'awaiting_info' => 'info_response',
                'answered' => 'follow_up',
                default => 'message',
            };
            if ($type === 'follow_up') {
                if ($c->follow_up_count >= (int) Settings::get('consultations.max_follow_ups', 3)) {
                    throw ValidationException::withMessages(['text' => 'The number of follow-up questions for this case has been reached.']);
                }
                $c->follow_up_count++;
            }
            $message = $this->message($c, $user, $type, ['text' => $text]);
            $attached = $this->attachPending($c, $user, $message);
            if (in_array($type, ['info_response', 'follow_up'], true)) {
                $c->status = $c->assigned_to ? 'in_review' : 'submitted';
                $c->due_at = now()->addHours($c->type?->response_hours ?: 72);
            }
            $c->reminded_at = null;
            $c->save();
            $this->event($c, $user, match ($type) {
                'info_response' => 'info_provided', 'follow_up' => 'follow_up', default => 'message'
            }, $from, $c->status, $attached ? ['files' => $attached] : null);
            $this->touch($c);
            $this->notifier->memberReplied($c);

            return $message;
        });
    }

    /** Documents added on their own (without a message). */
    public function addDocuments(Consultation $c, User $user): int
    {
        $this->expect($c, ['submitted', 'assigned', 'in_review', 'awaiting_info', 'answered']);
        $count = $c->files()->where('state', 'pending')->where('user_id', $user->id)->update(['state' => 'attached']);
        if ($count) {
            $this->event($c, $user, 'files_added', null, null, ['files' => $count]);
            $this->touch($c);
            $this->notifier->memberReplied($c);
        }

        return $count;
    }

    public function withdraw(Consultation $c, User $user): void
    {
        $this->expect($c, ['submitted', 'assigned', 'in_review', 'awaiting_info']);
        $this->finish($c, $user, 'withdrawn', 'withdrawn', 'withdrawn');
    }

    /** The member marks an answered case as resolved. */
    public function resolve(Consultation $c, User $user): void
    {
        $this->expect($c, ['answered']);
        $this->finish($c, $user, 'closed', 'resolved', 'closed');
    }

    public function canReopen(Consultation $c): bool
    {
        $days = (int) Settings::get('consultations.reopen_days', 14);

        return $c->status === 'closed' && $c->close_reason !== 'declined' && $days > 0 && $c->closed_at?->gt(now()->subDays($days))
            && $c->reopen_count < (int) Settings::get('consultations.max_reopens', 1) && $c->purged_at === null;
    }

    public function reopen(Consultation $c, User $user, bool $asManager = false): void
    {
        if (! $asManager && ! $this->canReopen($c)) {
            throw ValidationException::withMessages(['text' => 'This case can no longer be reopened. Please start a new consultation.']);
        }
        $this->expect($c, ['closed', 'withdrawn', 'declined']);
        $from = $c->status;
        $c->forceFill([
            'status' => $c->assigned_to ? 'in_review' : 'submitted', 'closed_at' => null, 'close_reason' => null, 'purge_after' => null,
            'reopen_count' => $c->reopen_count + ($asManager ? 0 : 1), 'due_at' => now()->addHours($c->type?->response_hours ?: 72),
        ])->save();
        $this->event($c, $user, 'reopened', $from, $c->status);
        $this->touch($c);
        $this->notifier->memberReplied($c);
    }

    /* ---------------- Reviewers ---------------- */

    /** Active, verified reviewers allowed to answer this case's kind (and topic). */
    public function eligibleReviewers(Consultation $c): Collection
    {
        return ConsultationReviewer::with(['user', 'topics'])->get()
            ->filter(fn (ConsultationReviewer $r) => $r->user_id !== $c->user_id && $r->isCurrent() && $r->handlesKind($c->kind) && $r->user->checkPermissionTo('consultations.respond'))
            ->sortByDesc(fn (ConsultationReviewer $r) => $r->handlesTopic($c->topic_id))
            ->values();
    }

    public function reviewerFor(User $user): ?ConsultationReviewer
    {
        $reviewer = ConsultationReviewer::with('topics', 'user')->where('user_id', $user->id)->first();

        return $reviewer && $reviewer->isCurrent() && $user->checkPermissionTo('consultations.respond') ? $reviewer : null;
    }

    public function assign(Consultation $c, User $by, User $reviewer, ?string $reason = null): void
    {
        $this->expect($c, ['submitted', 'assigned', 'in_review', 'awaiting_info', 'answered']);
        $profile = $this->reviewerFor($reviewer);
        if (! $profile || ! $profile->handlesKind($c->kind)) {
            throw ValidationException::withMessages(['reviewer' => 'This person is not a verified reviewer for this kind of case.']);
        }
        if ($reviewer->id === $c->user_id) {
            throw ValidationException::withMessages(['reviewer' => 'A case cannot be reviewed by the person who submitted it.']);
        }
        if ($c->assigned_to === $reviewer->id) {
            return;
        }
        $from = $c->status;
        $previous = $c->assigned_to;
        $c->assigned_to = $reviewer->id;
        if (in_array($c->status, ['submitted', 'in_review'], true)) {
            $c->status = 'assigned';
        }
        $c->save();
        $event = $previous === null ? ($by->is($reviewer) ? 'claimed' : 'assigned') : 'transferred';
        $this->event($c, $by, $event, $from, $c->status, array_filter(['to' => $reviewer->name, 'reason' => $reason ? mb_substr(strip_tags($reason), 0, 200) : null]));
        $this->touch($c);
        ActivityLog::record('consultation.'.$event, "Consultation {$c->reference} {$event} to {$reviewer->name}", $c);
        $this->notifier->assigned($c, $reviewer);
    }

    public function claim(Consultation $c, User $reviewer): void
    {
        if (Settings::get('consultations.assignment', 'manual') !== 'claim' || $c->status !== 'submitted' || $c->assigned_to !== null) {
            throw ValidationException::withMessages(['reviewer' => 'This case cannot be taken.']);
        }
        $this->assign($c, $reviewer, $reviewer);
    }

    /** First opening of an assigned case by its reviewer. */
    public function startReview(Consultation $c, User $reviewer): void
    {
        if ($c->status === 'assigned' && $c->assigned_to === $reviewer->id) {
            $c->forceFill(['status' => 'in_review'])->save();
            $this->event($c, $reviewer, 'review_started', 'assigned', 'in_review');
        }
    }

    /** @param  array<int, string>  $items  what is needed, one line each */
    public function requestInformation(Consultation $c, User $reviewer, string $text, array $items = []): ConsultationMessage
    {
        $this->expect($c, ['assigned', 'in_review', 'answered']);
        $items = array_values(array_filter(array_map(fn ($i) => mb_substr(trim(strip_tags($i)), 0, 200), $items)));

        return DB::transaction(function () use ($c, $reviewer, $text, $items) {
            $from = $c->status;
            $message = $this->message($c, $reviewer, 'info_request', ['text' => $this->cleanText($text), 'items' => $items]);
            $this->attachPending($c, $reviewer, $message);
            $c->forceFill(['status' => 'awaiting_info', 'reminded_at' => null])->save();
            $this->event($c, $reviewer, 'info_requested', $from, 'awaiting_info');
            $this->touch($c);
            $this->notifier->informationRequested($c);

            return $message;
        });
    }

    /** @param  array<string, string>  $sections  summary, impression, recommendations, limitations */
    public function answer(Consultation $c, User $reviewer, array $sections): ConsultationMessage
    {
        $this->expect($c, ['assigned', 'in_review', 'awaiting_info', 'answered']);
        $sections = collect(ConsultationMessage::OPINION_SECTIONS)->keys()
            ->mapWithKeys(fn ($k) => [$k => $this->cleanHtml($sections[$k] ?? '')])->filter(fn ($v) => filled(strip_tags($v)))->all();
        if (blank($sections['summary'] ?? null) && blank($sections['impression'] ?? null)) {
            throw ValidationException::withMessages(['summary' => 'Please write at least the summary or the impression.']);
        }

        return DB::transaction(function () use ($c, $reviewer, $sections) {
            $from = $c->status;
            $message = $this->message($c, $reviewer, $from === 'answered' ? 'addendum' : 'opinion', [
                'sections' => $sections,
                'reviewer' => ['name' => $reviewer->name, 'credentials' => $this->reviewerFor($reviewer)?->credentials],
                'kind' => $c->kind,
            ]);
            $this->attachPending($c, $reviewer, $message);
            $c->forceFill([
                'status' => 'answered',
                'answered_at' => now(),
                'first_response_at' => $c->first_response_at ?? now(),
                'due_at' => null,
            ])->save();
            $this->event($c, $reviewer, $from === 'answered' ? 'addendum' : 'answered', $from, 'answered');
            $this->touch($c);
            ActivityLog::record('consultation.answered', "Consultation {$c->reference} answered", $c);
            $this->notifier->answered($c);

            return $message;
        });
    }

    public function note(Consultation $c, User $user, string $text): ConsultationMessage
    {
        $this->expect($c, Consultation::OPEN);
        $message = $this->message($c, $user, 'note', ['text' => $this->cleanText($text)], internal: true);
        $this->attachPending($c, $user, $message);

        return $message;
    }

    /* ---------------- Reviewers and managers ---------------- */

    public function close(Consultation $c, User $by, string $reason = 'completed'): void
    {
        $this->expect($c, Consultation::OPEN);
        $this->finish($c, $by, 'closed', $reason, 'closed');
    }

    public function decline(Consultation $c, User $by, string $text): void
    {
        $this->expect($c, ['submitted', 'assigned', 'in_review', 'awaiting_info']);
        DB::transaction(function () use ($c, $by, $text) {
            $this->message($c, $by, 'message', ['text' => $this->cleanText($text), 'declined' => true]);
            $this->finish($c, $by, 'declined', 'declined', 'declined');
        });
    }

    public function setLegalHold(Consultation $c, User $by, bool $hold, ?string $reason): void
    {
        $c->forceFill(['legal_hold' => $hold, 'legal_hold_reason' => $hold ? mb_substr((string) $reason, 0, 250) : null])->save();
        $this->event($c, $by, 'legal_hold', null, null, ['on' => $hold]);
        ActivityLog::record('consultation.legal_hold', 'Legal hold '.($hold ? 'placed on' : 'removed from')." consultation {$c->reference}", $c, ['reason' => $reason]);
    }

    /* ---------------- Internals ---------------- */

    protected function finish(Consultation $c, ?User $by, string $status, string $reason, string $event): void
    {
        $from = $c->status;
        $c->forceFill(['status' => $status, 'closed_at' => now(), 'close_reason' => $reason, 'due_at' => null])->save();
        app(ConsultationRetention::class)->schedule($c);
        $this->event($c, $by, $event, $from, $status, ['reason' => $reason]);
        $this->touch($c);
        ActivityLog::record('consultation.'.$event, "Consultation {$c->reference} {$event}", $c);
        $this->notifier->finished($c, $by);
    }

    /** Closes cases nobody followed up, sends reminders and due-soon alerts. Run by the scheduler. */
    public function housekeeping(): void
    {
        $answeredDays = (int) Settings::get('consultations.auto_close_answered_days', 14);
        if ($answeredDays > 0) {
            Consultation::where('status', 'answered')->where('last_activity_at', '<', now()->subDays($answeredDays))->limit(100)->get()
                ->each(fn (Consultation $c) => $this->finish($c, null, 'closed', 'auto_answered', 'closed'));
        }
        $infoClose = (int) Settings::get('consultations.auto_close_info_days', 21);
        $infoRemind = (int) Settings::get('consultations.info_reminder_days', 7);
        Consultation::where('status', 'awaiting_info')->limit(200)->get()->each(function (Consultation $c) use ($infoClose, $infoRemind) {
            if ($infoClose > 0 && $c->last_activity_at?->lt(now()->subDays($infoClose))) {
                $this->finish($c, null, 'closed', 'no_response', 'closed');
            } elseif ($infoRemind > 0 && $c->reminded_at === null && $c->last_activity_at?->lt(now()->subDays($infoRemind))) {
                $c->forceFill(['reminded_at' => now()])->save();
                $this->event($c, null, 'reminder');
                $this->notifier->informationRequested($c, reminder: true);
            }
        });
        $soon = (int) Settings::get('consultations.due_soon_hours', 12);
        Consultation::whereIn('status', ['submitted', 'assigned', 'in_review'])->whereNotNull('due_at')->whereNull('reminded_at')
            ->where('due_at', '<', now()->addHours($soon))->limit(200)->get()
            ->each(function (Consultation $c) {
                $c->forceFill(['reminded_at' => now()])->save();
                $this->notifier->dueSoon($c);
            });
    }

    protected function cannotSubmitCount(User $user, Consultation $c): ?string
    {
        $month = Consultation::withTrashed()->where('user_id', $user->id)->whereKeyNot($c->id)->whereNotNull('submitted_at')->where('submitted_at', '>=', now()->subDays(30))->count();

        return $month >= (int) Settings::get('consultations.max_per_month', 5) ? 'You have reached the number of consultations for the last 30 days.' : null;
    }

    protected function message(Consultation $c, User $user, string $type, array $content, bool $internal = false): ConsultationMessage
    {
        $message = new ConsultationMessage(['consultation_id' => $c->id, 'user_id' => $user->id, 'type' => $type, 'is_internal' => $internal]);
        $message->setRelation('consultation', $c);
        $message->setContent($content);
        $message->save();

        return $message;
    }

    protected function attachPending(Consultation $c, User $user, ConsultationMessage $message): int
    {
        return $c->files()->where('state', 'pending')->where('user_id', $user->id)->update(['state' => 'attached', 'consultation_message_id' => $message->id]);
    }

    public function event(Consultation $c, ?User $user, string $event, ?string $from = null, ?string $to = null, ?array $data = null): void
    {
        ConsultationEvent::create(['consultation_id' => $c->id, 'user_id' => $user?->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'data' => $data, 'created_at' => now()]);
    }

    protected function touch(Consultation $c): void
    {
        $c->forceFill(['last_activity_at' => now()])->saveQuietly();
    }

    protected function expect(Consultation $c, array $statuses): void
    {
        if ($c->purged_at !== null || $c->trashed() || ! in_array($c->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => 'This action is not available while the case is '.strtolower($c->statusLabel()).'.']);
        }
    }

    protected function cleanText(string $text): string
    {
        $text = trim(strip_tags($text));
        if ($text === '') {
            throw ValidationException::withMessages(['text' => 'Please write a message.']);
        }

        return mb_substr($text, 0, 10000);
    }

    /** Opinion sections are plain text (shown with their line breaks); no markup is kept. */
    public function cleanHtml(string $text): string
    {
        return mb_substr(trim(strip_tags($text)), 0, 20000);
    }
}

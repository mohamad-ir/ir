<?php

namespace App\Services\Consultations;

use App\Mail\ConsultationUpdate;
use App\Models\Consultation;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Who hears about what. Emails carry only the case reference and a link; the content is read on
 * the site after signing in. The site itself marks cases with new activity (consultation_reads).
 */
class ConsultationNotifier
{
    public function submitted(Consultation $c): void
    {
        $this->toMember($c, 'request received', 'We have received your consultation request. You will be notified when a reviewer replies.');
        $this->toManagers($c, 'new case to assign', 'A new consultation has been submitted and is waiting to be assigned.');
        if (Settings::get('consultations.assignment') === 'claim') {
            foreach (app(ConsultationWorkflow::class)->eligibleReviewers($c) as $reviewer) {
                if ($reviewer->handlesTopic($c->topic_id)) {
                    $this->toReviewer($c, $reviewer->user, 'new case in your area', 'A new consultation in your area is waiting for a reviewer.');
                }
            }
        }
    }

    public function assigned(Consultation $c, User $reviewer): void
    {
        $this->toReviewer($c, $reviewer, 'assigned to you', 'A consultation has been assigned to you.');
    }

    public function memberReplied(Consultation $c): void
    {
        if ($c->assignee) {
            $this->toReviewer($c, $c->assignee, 'new reply from the member', 'The member has added information to a consultation assigned to you.');
        } else {
            $this->toManagers($c, 'case updated', 'A consultation waiting to be assigned has been updated.');
        }
    }

    public function informationRequested(Consultation $c, bool $reminder = false): void
    {
        $this->toMember($c, $reminder ? 'reminder: information requested' : 'information requested',
            'The reviewer has asked for more information about your case. Please sign in to answer'.($reminder ? ' — the case closes automatically if there is no reply.' : '.'));
    }

    public function answered(Consultation $c): void
    {
        $this->toMember($c, 'reply available', 'The reviewer has replied to your consultation. Please sign in to read the answer.');
    }

    public function finished(Consultation $c, ?User $by): void
    {
        if ($by?->id !== $c->user_id) {
            $this->toMember($c, 'case '.strtolower($c->statusLabel()), 'Your consultation is now '.strtolower($c->statusLabel()).'. You can still read it in your account.');
        }
        if ($c->assignee && $by?->id !== $c->assigned_to) {
            $this->toReviewer($c, $c->assignee, 'case '.strtolower($c->statusLabel()), 'A consultation assigned to you is now '.strtolower($c->statusLabel()).'.');
        }
    }

    public function dueSoon(Consultation $c): void
    {
        $text = 'A consultation is due for a reply by '.$c->due_at?->timezone(Settings::get('site.timezone', 'UTC'))->format('j M Y, H:i').'.';
        if ($c->assignee) {
            $this->toReviewer($c, $c->assignee, 'reply due soon', $text);
        }
        $this->toManagers($c, 'reply due soon', $text);
    }

    protected function toMember(Consultation $c, string $headline, string $text): void
    {
        if (Settings::get('consultations.notify_members', true) && $c->user?->is_active) {
            $this->send($c->user->email, new ConsultationUpdate($c->reference, $headline, $text, route('account.consultations.show', $c)));
        }
    }

    protected function toReviewer(Consultation $c, User $reviewer, string $headline, string $text): void
    {
        if (Settings::get('consultations.notify_reviewers', true) && $reviewer->is_active) {
            $this->send($reviewer->email, new ConsultationUpdate($c->reference, $headline, $text, route('account.review.show', $c), 'Open in the workspace'));
        }
    }

    protected function toManagers(Consultation $c, string $headline, string $text): void
    {
        if (! Settings::get('consultations.notify_managers', true)) {
            return;
        }
        $emails = collect();
        try {
            $emails = User::permission('consultations.assign')->where('is_active', true)->pluck('email');
        } catch (Throwable) {
            // permission not created yet (files uploaded before the database update)
        }
        if ($extra = Settings::get('consultations.manager_email')) {
            $emails->push($extra);
        }
        $url = url(config('cms.admin_path').'/consultations/cases/'.$c->reference);
        foreach ($emails->filter()->unique() as $email) {
            $this->send($email, new ConsultationUpdate($c->reference, $headline, $text, $url, 'Open in the dashboard'));
        }
    }

    protected function send(string $to, ConsultationUpdate $mail): void
    {
        try {
            Mail::to($to)->queue($mail);
        } catch (Throwable $e) {
            Log::warning('Consultation email could not be queued', ['reference' => $mail->reference, 'error' => $e->getMessage()]);
        }
    }
}

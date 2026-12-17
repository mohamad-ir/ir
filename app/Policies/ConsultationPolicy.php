<?php

namespace App\Policies;

use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\User;
use App\Services\Consultations\ConsultationWorkflow;
use App\Support\Settings;

/**
 * Who may see and do what with a medical case. Super administrators get no shortcut here
 * (see Gate::before): only the member who submitted the case, the reviewer it is assigned to and
 * people explicitly given "consultations.view_all" read clinical content; managers see metadata.
 */
class ConsultationPolicy
{
    public function __construct(protected ConsultationWorkflow $workflow) {}

    /** Dashboard list of cases (metadata only). */
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->checkPermissionTo('consultations.assign') || $user->checkPermissionTo('consultations.manage')
            || $user->checkPermissionTo('consultations.audit') || $user->checkPermissionTo('consultations.view_all'));
    }

    /** Case metadata in the dashboard: reference, status, dates, assignee, workflow history. */
    public function viewMeta(User $user, Consultation $c): bool
    {
        return $this->viewAny($user);
    }

    /** Clinical content, correspondence and documents. */
    public function view(User $user, Consultation $c): bool
    {
        if (! $user->is_active || $c->purged_at !== null) {
            return false;
        }
        if ($this->owns($user, $c)) {
            return ! $c->trashed();
        }

        return $this->reviews($user, $c) || $this->canClaim($user, $c) || $user->checkPermissionTo('consultations.view_all');
    }

    public function update(User $user, Consultation $c): bool
    {
        return $this->owns($user, $c) && $c->status === 'draft' && ! $c->trashed();
    }

    /** The member writes to the case or adds documents. */
    public function participate(User $user, Consultation $c): bool
    {
        return $this->owns($user, $c) && ! $c->trashed() && $c->purged_at === null;
    }

    /** Reviewer actions: answer, request information, internal note, close, decline, transfer. */
    public function respond(User $user, Consultation $c): bool
    {
        return $this->reviews($user, $c) && $c->purged_at === null && ! $c->trashed();
    }

    public function claim(User $user, Consultation $c): bool
    {
        return $this->canClaim($user, $c);
    }

    /** Internal notes are shown to reviewers and to people who may read every case. */
    public function seeInternal(User $user, Consultation $c): bool
    {
        return $this->reviews($user, $c) || $user->checkPermissionTo('consultations.view_all');
    }

    public function assign(User $user, Consultation $c): bool
    {
        return $user->is_active && $user->checkPermissionTo('consultations.assign') && $c->purged_at === null;
    }

    /** Legal hold, restore and immediate deletion. */
    public function manage(User $user, ?Consultation $c = null): bool
    {
        return $user->is_active && $user->isSuperAdmin() && $user->checkPermissionTo('consultations.manage');
    }

    public function audit(User $user): bool
    {
        return $user->is_active && $user->checkPermissionTo('consultations.audit');
    }

    public function viewFile(User $user, ConsultationFile $file): bool
    {
        $c = $file->consultation;
        if (! $c || ! $this->view($user, $c)) {
            return false;
        }
        if ($file->state === 'pending') {
            return $file->user_id === $user->id; // not yet sent: only the uploader
        }
        if ($file->message?->is_internal) {
            return $this->seeInternal($user, $c);
        }

        return true;
    }

    protected function owns(User $user, Consultation $c): bool
    {
        return $c->user_id !== null && $c->user_id === $user->id;
    }

    /** Assigned to this user, who is still a current reviewer with the respond permission. */
    protected function reviews(User $user, Consultation $c): bool
    {
        if ($c->assigned_to !== $user->id || ! $user->is_active) {
            return false;
        }
        $reviewer = $this->workflow->reviewerFor($user);

        return $reviewer !== null && $reviewer->handlesKind($c->kind);
    }

    protected function canClaim(User $user, Consultation $c): bool
    {
        if (Settings::get('consultations.assignment', 'manual') !== 'claim' || $c->status !== 'submitted' || $c->assigned_to !== null || $c->trashed()
            || $c->user_id === $user->id) { // nobody reviews their own case
            return false;
        }
        $reviewer = $this->workflow->reviewerFor($user);

        return $reviewer !== null && $reviewer->handlesKind($c->kind) && $reviewer->handlesTopic($c->topic_id);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Workflow history of a case. Never contains clinical content. */
class ConsultationEvent extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'created' => 'Draft started',
        'submitted' => 'Case submitted',
        'assigned' => 'Assigned to a reviewer',
        'claimed' => 'Taken by a reviewer',
        'transferred' => 'Transferred to another reviewer',
        'review_started' => 'Review started',
        'info_requested' => 'More information requested',
        'info_provided' => 'Information provided',
        'answered' => 'Expert opinion sent',
        'follow_up' => 'Follow-up question',
        'message' => 'Message added',
        'addendum' => 'Addendum added',
        'files_added' => 'Documents added',
        'closed' => 'Case closed',
        'reopened' => 'Case reopened',
        'withdrawn' => 'Withdrawn by the member',
        'declined' => 'Declined',
        'status_changed' => 'Status changed',
        'legal_hold' => 'Legal hold changed',
        'deletion_requested' => 'Deletion requested',
        'restored' => 'Restored',
        'reminder' => 'Reminder sent',
    ];

    protected $fillable = ['consultation_id', 'user_id', 'event', 'from_status', 'to_status', 'data', 'created_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->event] ?? str($this->event)->headline()->toString();
    }
}

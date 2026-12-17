<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A clinician an administrator has verified to answer consultations of given kinds and topics. */
class ConsultationReviewer extends Model
{
    protected $fillable = ['user_id', 'credentials', 'license_number', 'license_country', 'kinds', 'max_open', 'is_active', 'verified_by', 'verified_at', 'expires_at', 'notes'];

    protected function casts(): array
    {
        return [
            'kinds' => 'array',
            'is_active' => 'boolean',
            'verified_at' => 'datetime',
            'expires_at' => 'date',
            'license_number' => 'encrypted',
            'max_open' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'consultation_reviewer_topic');
    }

    /** Verified, switched on and not expired. */
    public function isCurrent(): bool
    {
        return $this->is_active && $this->verified_at !== null && ($this->expires_at === null || $this->expires_at->endOfDay()->isFuture())
            && (bool) $this->user?->is_active;
    }

    public function handlesKind(string $kind): bool
    {
        return in_array($kind, $this->kinds ?? [], true);
    }

    /** No topics = every topic. A case's topic also matches through its parent topics. */
    public function handlesTopic(?int $topicId): bool
    {
        $mine = $this->topics->pluck('id')->all();
        if ($mine === [] || $topicId === null) {
            return true;
        }
        $topic = Topic::find($topicId);
        while ($topic) {
            if (in_array($topic->id, $mine, true)) {
                return true;
            }
            $topic = $topic->parent_id ? Topic::find($topic->parent_id) : null;
        }

        return false;
    }

    public function openCount(): int
    {
        return Consultation::where('assigned_to', $this->user_id)->whereIn('status', Consultation::OPEN)->count();
    }
}

<?php

namespace App\Models;

use App\Services\Consultations\ConsultationVault;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A member's request for a case review. Clinical text is kept encrypted with the case's own data
 * key (wrapped by the consultation keyring); everything outside "clinical", messages and file
 * names is non-identifying metadata used for lists, workflow and reports.
 */
class Consultation extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Submitted',
        'assigned' => 'Assigned',
        'in_review' => 'Under review',
        'awaiting_info' => 'Information requested',
        'answered' => 'Answered',
        'closed' => 'Closed',
        'withdrawn' => 'Withdrawn',
        'declined' => 'Declined',
    ];

    /** Cases still being handled (count towards limits and reviewer workload). */
    public const OPEN = ['submitted', 'assigned', 'in_review', 'awaiting_info', 'answered'];

    /** Cases whose handling has ended (retention starts from closed_at). */
    public const FINISHED = ['closed', 'withdrawn', 'declined'];

    public const EYES = ['OD' => 'Right eye (OD)', 'OS' => 'Left eye (OS)', 'OU' => 'Both eyes (OU)'];

    public const CLINICAL_FIELDS = ['summary', 'history', 'treatment', 'question'];

    protected $fillable = [
        'user_id', 'consultation_type_id', 'kind', 'topic_id', 'title', 'status', 'submitter_role', 'eye', 'patient_age', 'patient_sex',
        'assigned_to', 'submitted_at', 'first_response_at', 'answered_at', 'closed_at', 'close_reason', 'due_at', 'last_activity_at',
        'reopen_count', 'follow_up_count', 'consent', 'legal_hold', 'legal_hold_reason', 'deletion_requested_at', 'purge_after', 'purged_at', 'reminded_at',
    ];

    protected $hidden = ['clinical', 'wrapped_key', 'submitter_snapshot'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime', 'first_response_at' => 'datetime', 'answered_at' => 'datetime', 'closed_at' => 'datetime',
            'due_at' => 'datetime', 'last_activity_at' => 'datetime', 'deletion_requested_at' => 'datetime', 'purge_after' => 'datetime',
            'purged_at' => 'datetime', 'reminded_at' => 'datetime', 'consent' => 'array', 'legal_hold' => 'boolean',
            'patient_age' => 'integer', 'reopen_count' => 'integer', 'follow_up_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Consultation $c) {
            $c->reference ??= static::newReference();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** Short, random and not guessable: CN-7K4M-92QD (no I, L, O or U). */
    public static function newReference(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, 31)];
            }
            $ref = 'CN-'.substr($code, 0, 4).'-'.substr($code, 4);
        } while (static::withTrashed()->where('reference', $ref)->exists());

        return $ref;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ConsultationType::class, 'consultation_type_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConsultationMessage::class)->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ConsultationFile::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ConsultationEvent::class)->orderBy('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function scopeNotPurged(Builder $query): Builder
    {
        return $query->whereNull('purged_at');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function kindLabel(): string
    {
        return ConsultationType::KINDS[$this->kind] ?? $this->kind;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, self::FINISHED, true);
    }

    public function isOverdue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast() && in_array($this->status, ['submitted', 'assigned', 'in_review'], true);
    }

    /** Tailwind classes for the status chip (website). */
    public function statusTone(): string
    {
        return match ($this->status) {
            'draft' => 'bg-subtle text-muted ring-line',
            'submitted', 'assigned' => 'bg-primary/10 text-primary ring-primary/20',
            'in_review' => 'bg-accent/10 text-accent ring-accent/25',
            'awaiting_info' => 'bg-highlight/15 text-ink ring-highlight/30',
            'answered' => 'bg-emerald-50 text-emerald-800 ring-emerald-200 dark:bg-emerald-950 dark:text-emerald-200 dark:ring-emerald-800',
            default => 'bg-subtle text-muted ring-line',
        };
    }

    /** Filament badge colour. */
    public function statusColor(): string
    {
        return match ($this->status) {
            'submitted' => 'warning', 'assigned', 'in_review' => 'info', 'awaiting_info' => 'warning', 'answered' => 'success', 'declined' => 'danger', default => 'gray',
        };
    }

    /** Decrypted clinical text: summary, history, treatment, question. */
    public function clinical(): array
    {
        if ($this->clinical === null) {
            return array_fill_keys(self::CLINICAL_FIELDS, null);
        }

        return array_replace(array_fill_keys(self::CLINICAL_FIELDS, null), json_decode(app(ConsultationVault::class)->decryptText($this, $this->clinical, 'clinical'), true) ?: []);
    }

    public function setClinical(array $values): void
    {
        $data = array_intersect_key($values, array_flip(self::CLINICAL_FIELDS));
        $this->clinical = app(ConsultationVault::class)->encryptText($this, json_encode($data, JSON_UNESCAPED_UNICODE), 'clinical');
    }

    /** Messages a participant may see: internal notes only for reviewers and case managers. */
    public function visibleMessages(bool $withInternal)
    {
        return $this->messages()->with('user:id,name')->when(! $withInternal, fn ($q) => $q->where('is_internal', false))->get();
    }

    public function unreadFor(User $user): bool
    {
        $read = \DB::table('consultation_reads')->where('consultation_id', $this->id)->where('user_id', $user->id)->value('read_at');

        return $this->last_activity_at !== null && ($read === null || $this->last_activity_at->gt($read));
    }

    public function markRead(User $user): void
    {
        \DB::table('consultation_reads')->upsert([['consultation_id' => $this->id, 'user_id' => $user->id, 'read_at' => now()]], ['consultation_id', 'user_id'], ['read_at']);
    }
}

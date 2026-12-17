<?php

namespace App\Models;

use App\Services\Consultations\ConsultationVault;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entry of the case correspondence. Entries are never edited once sent; corrections are added
 * as an addendum. The body is encrypted JSON: {"text": …, "sections": {...}, "items": [...]}.
 */
class ConsultationMessage extends Model
{
    public const TYPES = [
        'question' => 'Case submitted',
        'follow_up' => 'Follow-up question',
        'info_request' => 'Information requested',
        'info_response' => 'Information provided',
        'opinion' => 'Expert opinion',
        'addendum' => 'Addendum',
        'note' => 'Internal note',
        'message' => 'Message',
    ];

    public const OPINION_SECTIONS = ['summary' => 'Summary', 'impression' => 'Impression', 'recommendations' => 'Recommendations', 'limitations' => 'Limitations'];

    protected $fillable = ['consultation_id', 'user_id', 'type', 'is_internal'];

    protected $hidden = ['body'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean'];
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(ConsultationFile::class)->orderBy('id');
    }

    public function content(): array
    {
        if ($this->body === null) {
            return ['text' => null];
        }

        return json_decode(app(ConsultationVault::class)->decryptText($this->consultation, $this->body, 'message'), true) ?: ['text' => null];
    }

    public function setContent(array $content): void
    {
        $this->body = app(ConsultationVault::class)->encryptText($this->consultation, json_encode($content, JSON_UNESCAPED_UNICODE), 'message');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}

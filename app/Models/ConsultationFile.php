<?php

namespace App\Models;

use App\Services\Consultations\ConsultationVault;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An encrypted document of a case, stored on the private "consultations" disk. */
class ConsultationFile extends Model
{
    protected $fillable = ['consultation_id', 'consultation_message_id', 'user_id', 'state', 'path', 'preview_path', 'mime', 'extension', 'size', 'sha256', 'width', 'height', 'modality_id', 'eye', 'taken_on'];

    protected $hidden = ['name', 'path', 'preview_path'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'taken_on' => 'date'];
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ConsultationMessage::class, 'consultation_message_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function modality(): BelongsTo
    {
        return $this->belongsTo(Modality::class);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function displayName(): string
    {
        try {
            return app(ConsultationVault::class)->decryptText($this->consultation, $this->name, 'file-name');
        } catch (\Throwable) {
            return 'document.'.$this->extension;
        }
    }

    public function setDisplayName(string $name): void
    {
        $this->name = app(ConsultationVault::class)->encryptText($this->consultation, $name, 'file-name');
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}

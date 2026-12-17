<?php

namespace App\Filament\Resources\ConsultationReviewers\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\ConsultationReviewers\ConsultationReviewerResource;
use App\Models\ActivityLog;
use Filament\Resources\Pages\CreateRecord;

class CreateConsultationReviewer extends CreateRecord
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationReviewerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['verified_by' => auth()->id(), 'verified_at' => now()];
    }

    protected function afterCreate(): void
    {
        ActivityLog::record('consultation.reviewer_added', "Consultation reviewer {$this->record->user?->name} added", $this->record);
        ConsultationReviewerResource::syncRespond($this->record, (bool) ($this->data['can_respond'] ?? false));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

<?php

namespace App\Filament\Resources\ConsultationReviewers\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\ConsultationReviewers\ConsultationReviewerResource;
use App\Models\ActivityLog;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditConsultationReviewer extends EditRecord
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationReviewerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verify')->label(__('Verified today'))->icon('heroicon-o-check-badge')->color('success')->requiresConfirmation()
                ->modalDescription(__('Confirm that you have checked this reviewer’s identity, qualifications and licence.'))
                ->action(fn () => ConsultationReviewerResource::markVerified($this->record)),
        ];
    }

    protected function afterSave(): void
    {
        ActivityLog::record('consultation.reviewer_updated', "Consultation reviewer {$this->record->user?->name} updated", $this->record);
        ConsultationReviewerResource::syncRespond($this->record, (bool) ($this->data['can_respond'] ?? false));
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getResource()::getUrl('index');
    }
}

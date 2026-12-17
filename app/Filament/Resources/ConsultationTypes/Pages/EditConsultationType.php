<?php

namespace App\Filament\Resources\ConsultationTypes\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\ConsultationTypes\ConsultationTypeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditConsultationType extends EditRecord
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getResource()::getUrl('index');
    }
}

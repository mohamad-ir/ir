<?php

namespace App\Filament\Resources\ConsultationTypes\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\ConsultationTypes\ConsultationTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateConsultationType extends CreateRecord
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

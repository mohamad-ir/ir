<?php

namespace App\Filament\Resources\ConsultationTypes\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\ConsultationTypes\ConsultationTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListConsultationTypes extends ListRecords
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('New service'))->icon('heroicon-m-plus')];
    }
}

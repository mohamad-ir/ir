<?php

namespace App\Filament\Resources\ConsultationReviewers\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\ConsultationReviewers\ConsultationReviewerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListConsultationReviewers extends ListRecords
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationReviewerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('Add reviewer'))->icon('heroicon-m-plus')];
    }
}

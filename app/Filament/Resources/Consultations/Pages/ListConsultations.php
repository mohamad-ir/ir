<?php

namespace App\Filament\Resources\Consultations\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Consultations\ConsultationResource;
use App\Models\Consultation;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListConsultations extends ListRecords
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationResource::class;

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Open')->label(__('Open cases'))->modifyQueryUsing(fn ($query) => $query->whereIn('status', Consultation::OPEN)->whereNull('deleted_at')),
            'unassigned' => Tab::make('Not assigned')->label(__('Not assigned'))->modifyQueryUsing(fn ($query) => $query->where('status', 'submitted')->whereNull('assigned_to')->whereNull('deleted_at'))
                ->badge(Consultation::where('status', 'submitted')->whereNull('assigned_to')->count() ?: null)->badgeColor('warning'),
            'overdue' => Tab::make('Overdue')->label(__('Overdue'))->modifyQueryUsing(fn ($query) => $query->whereIn('status', ['submitted', 'assigned', 'in_review'])->where('due_at', '<', now())),
            'finished' => Tab::make('Finished')->label(__('Finished'))->modifyQueryUsing(fn ($query) => $query->whereIn('status', Consultation::FINISHED)),
            'all' => Tab::make('All')->label(__('All')),
        ];
    }
}

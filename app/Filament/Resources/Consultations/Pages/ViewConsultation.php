<?php

namespace App\Filament\Resources\Consultations\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Consultations\ConsultationResource;
use App\Models\ActivityLog;
use App\Models\Consultation;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\Locked;

/**
 * One case in the dashboard: metadata and workflow history for case managers; clinical content
 * only after "Show clinical content" by someone allowed to read every case (logged each time).
 */
class ViewConsultation extends ViewRecord
{
    use TranslatesPageLabels;

    protected static string $resource = ConsultationResource::class;

    protected string $view = 'filament.consultations.view';

    /** Set only by the logged "reveal" action; locked so the browser cannot switch it on. */
    #[Locked]
    public bool $revealed = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        abort_unless(auth()->user()->can('viewMeta', $this->record), 403);
    }

    public function getTitle(): string
    {
        return __('Consultation').' '.$this->record->reference;
    }

    protected function getHeaderActions(): array
    {
        $case = fn (): Consultation => $this->record;

        return [
            Action::make('reveal')->label(__('Show clinical content'))->icon('heroicon-o-eye')->color('gray')
                ->visible(fn () => ! $this->revealed && $case()->purged_at === null && auth()->user()->can('view', $case()))
                ->requiresConfirmation()->modalDescription(__('Medical information is confidential. Opening it is recorded in the access log.'))
                ->action(function () use ($case) {
                    abort_unless(auth()->user()->can('view', $case()), 403);
                    $this->revealed = true;
                    ActivityLog::record('consultation.viewed', "Consultation {$case()->reference} clinical content opened in the dashboard", $case());
                }),
            Action::make('workspace')->label(__('Open in the workspace'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->visible(fn () => auth()->user()->can('respond', $case()))
                ->url(fn () => route('account.review.show', $case()), shouldOpenInNewTab: true),
            ConsultationResource::assignAction(),
            ConsultationResource::closeAction(),
            ConsultationResource::reopenAction(),
            ConsultationResource::legalHoldAction(),
            ConsultationResource::restoreAction(),
            ConsultationResource::purgeAction()->successRedirectUrl(ConsultationResource::getUrl()),
        ];
    }

    protected function getViewData(): array
    {
        $c = $this->record->load('type', 'topic', 'assignee:id,name', 'events.user:id,name', 'files.modality');
        $user = auth()->user();
        $show = $this->revealed && $c->purged_at === null && $user->can('view', $c); // checked on every render

        return [
            'case' => $c,
            'clinical' => $show ? $c->clinical() : null,
            'messages' => $show ? $c->visibleMessages(true) : collect(),
            'documents' => $show ? $c->files->where('state', 'attached')->values() : collect(),
            'accessLog' => $user->can('audit', Consultation::class)
                ? ActivityLog::with('user:id,name')->where('subject_type', 'consultation')->where('subject_id', $c->id)->latest('id')->limit(100)->get()
                : null,
            'fileCount' => $c->files->where('state', 'attached')->count(),
            'messageCount' => $c->messages()->count(),
        ];
    }
}

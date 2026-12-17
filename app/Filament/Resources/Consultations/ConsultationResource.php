<?php

namespace App\Filament\Resources\Consultations;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\Topic;
use App\Models\User;
use App\Services\Consultations\ConsultationRetention;
use App\Services\Consultations\ConsultationWorkflow;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Consultation Management: assignment, follow-up, legal hold and deletion. Lists show metadata
 * only; clinical content is opened on purpose, by people with "consultations.view_all", and logged.
 */
class ConsultationResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = Consultation::class;

    protected static ?string $navigationLabel = 'Consultation cases';

    protected static ?string $modelLabel = 'Consultation';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|\UnitEnum|null $navigationGroup = 'Consultations';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'consultations/cases';

    protected static ?string $recordRouteKeyName = 'reference';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', Consultation::class) ?? false;
    }

    /**
     * The dashboard page shows metadata, so it is authorised with the policy's "viewMeta" ability;
     * "view" (clinical content) stays stricter and is checked separately for the reveal action.
     */
    public static function getViewAuthorizationResponse(Model $record): Response
    {
        return Gate::inspect('viewMeta', $record);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = Consultation::where('status', 'submitted')->whereNull('assigned_to')->count();

        return $waiting ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('status', '!=', 'draft')->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('submitted_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->fontFamily('mono')->weight('medium')
                    ->description(fn (Consultation $r) => $r->purged_at ? __('Permanently deleted') : ($r->trashed() ? __('Deleted — restorable') : null)),
                TextColumn::make('type.name')->label(__('Service'))->placeholder('—'),
                TextColumn::make('topic.name')->label(__('Topic'))->placeholder('—')->toggleable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => __(Consultation::STATUSES[$state] ?? $state))
                    ->color(fn (Consultation $r) => $r->statusColor()),
                TextColumn::make('assignee.name')->label(__('Reviewer'))->placeholder(__('Not assigned')),
                TextColumn::make('submitted_at')->label(__('Submitted'))->dateTime('j M Y H:i')->sortable(),
                TextColumn::make('due_at')->label(__('Reply due'))->dateTime('j M H:i')->sortable()->placeholder('—')
                    ->color(fn (Consultation $r) => $r->isOverdue() ? 'danger' : null),
                TextColumn::make('last_activity_at')->label(__('Last activity'))->since()->sortable()->toggleable(),
                IconColumn::make('legal_hold')->label(__('Legal hold'))->boolean()->trueIcon('heroicon-o-lock-closed')->falseIcon('')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(Consultation::STATUSES)->except('draft')->map(fn ($l) => __($l))->all())->multiple(),
                SelectFilter::make('consultation_type_id')->label(__('Service'))->options(fn () => ConsultationType::orderBy('sort_order')->pluck('name', 'id')->all()),
                SelectFilter::make('topic_id')->label(__('Topic'))->options(fn () => Topic::orderBy('name')->pluck('name', 'id')->all())->searchable(),
                SelectFilter::make('assigned_to')->label(__('Reviewer'))->options(fn () => User::whereIn('id', Consultation::whereNotNull('assigned_to')->distinct()->pluck('assigned_to'))->pluck('name', 'id')->all()),
                Filter::make('submitted')->schema([DatePicker::make('from')->label(__('Submitted from')), DatePicker::make('until')->label(__('Submitted until'))])
                    ->query(fn (Builder $q, array $data) => $q->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('submitted_at', '>=', $d))->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('submitted_at', '<=', $d))),
                Filter::make('overdue')->label(__('Reply overdue'))->toggle()
                    ->query(fn (Builder $q) => $q->whereIn('status', ['submitted', 'assigned', 'in_review'])->where('due_at', '<', now())),
                Filter::make('unassigned')->label(__('Not assigned'))->toggle()->query(fn (Builder $q) => $q->whereNull('assigned_to')->whereIn('status', Consultation::OPEN)),
                TernaryFilter::make('legal_hold')->label(__('Legal hold')),
                TrashedFilter::make()->label(__('Deleted cases')),
            ])
            ->recordActions([
                ViewAction::make()->label(__('Open')),
                static::assignAction(),
            ]);
    }

    public static function assignAction(): Action
    {
        return Action::make('assign')->label(fn (Consultation $record) => $record->assigned_to ? __('Reassign') : __('Assign'))->icon('heroicon-o-user-plus')
            ->visible(fn (Consultation $record) => $record->isOpen() && ! $record->trashed() && auth()->user()->can('assign', $record))
            ->schema(fn (Consultation $record) => [
                Select::make('reviewer')->label(__('Reviewer'))->required()->native(false)
                    ->options(app(ConsultationWorkflow::class)->eligibleReviewers($record)->mapWithKeys(fn ($r) => [
                        $r->user_id => $r->user->name.($r->credentials ? ', '.$r->credentials : '').' — '.trans_choice(':count open case|:count open cases', $r->openCount(), ['count' => $r->openCount()])
                            .($r->handlesTopic($record->topic_id) ? '' : ' · '.__('other topics')),
                    ])->all())
                    ->helperText(__('Only verified reviewers for this kind of case are listed (Consultations › Reviewers).')),
                Textarea::make('reason')->label(__('Note for the history (optional)'))->rows(2)->maxLength(200),
            ])
            ->action(function (Consultation $record, array $data) {
                try {
                    app(ConsultationWorkflow::class)->assign($record, auth()->user(), User::findOrFail($data['reviewer']), $data['reason'] ?? null);
                    Notification::make()->success()->title(__('Reviewer assigned'))->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                }
            });
    }

    public static function closeAction(): Action
    {
        return Action::make('close')->label(__('Close case'))->icon('heroicon-o-check-circle')->color('gray')->requiresConfirmation()
            ->visible(fn (Consultation $record) => $record->isOpen() && ! $record->trashed() && auth()->user()->can('assign', $record))
            ->action(fn (Consultation $record) => app(ConsultationWorkflow::class)->close($record, auth()->user(), 'closed_by_manager'));
    }

    public static function reopenAction(): Action
    {
        return Action::make('reopen')->label(__('Reopen'))->icon('heroicon-o-arrow-path')->color('gray')->requiresConfirmation()
            ->visible(fn (Consultation $record) => $record->isFinished() && ! $record->trashed() && $record->purged_at === null && auth()->user()->can('assign', $record))
            ->action(fn (Consultation $record) => app(ConsultationWorkflow::class)->reopen($record, auth()->user(), asManager: true));
    }

    public static function legalHoldAction(): Action
    {
        return Action::make('legal_hold')->label(fn (Consultation $record) => $record->legal_hold ? __('Lift legal hold') : __('Place legal hold'))
            ->icon('heroicon-o-lock-closed')->color('warning')
            ->visible(fn (Consultation $record) => $record->purged_at === null && auth()->user()->can('manage', $record))
            ->schema(fn (Consultation $record) => $record->legal_hold ? [] : [
                Textarea::make('reason')->label(__('Reason'))->required()->rows(2)->maxLength(250)
                    ->helperText(__('While a legal hold is in place, the case is never deleted — not by its retention period, nor at the member’s request.')),
            ])
            ->requiresConfirmation(fn (Consultation $record) => $record->legal_hold)
            ->action(fn (Consultation $record, array $data) => app(ConsultationWorkflow::class)->setLegalHold($record, auth()->user(), ! $record->legal_hold, $data['reason'] ?? null));
    }

    public static function restoreAction(): Action
    {
        return Action::make('restore_case')->label(__('Restore'))->icon('heroicon-o-arrow-uturn-left')->requiresConfirmation()
            ->visible(fn (Consultation $record) => $record->trashed() && $record->purged_at === null && auth()->user()->can('manage', $record))
            ->action(fn (Consultation $record) => app(ConsultationRetention::class)->restore($record, auth()->user()));
    }

    public static function purgeAction(): Action
    {
        return Action::make('purge')->label(__('Delete permanently'))->icon('heroicon-o-trash')->color('danger')
            ->visible(fn (Consultation $record) => ($record->isFinished() || $record->trashed()) && $record->purged_at === null && ! $record->legal_hold && auth()->user()->can('manage', $record))
            ->modalDescription(__('Files, correspondence and clinical text are destroyed and cannot be recovered, also not from backups made afterwards. Only non-identifying statistics remain.'))
            ->schema(fn (Consultation $record) => [
                TextInput::make('confirm')->label(__('Type the reference :reference to confirm', ['reference' => $record->reference]))->required()->in([$record->reference]),
            ])
            ->action(function (Consultation $record) {
                app(ConsultationRetention::class)->purge($record);
                Notification::make()->success()->title(__('The case has been permanently deleted'))->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsultations::route('/'),
            'view' => Pages\ViewConsultation::route('/{record}'),
        ];
    }
}

<?php

namespace App\Filament\Resources\ConsultationReviewers;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Models\ActivityLog;
use App\Models\ConsultationReviewer;
use App\Models\ConsultationType;
use App\Models\User;
use App\Support\Ui;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Consultations › Reviewers: the clinicians verified to answer cases. Being listed here is not
 * enough — the "Can answer cases" switch grants the separate consultations.respond permission,
 * so an administrator account never answers cases by accident.
 */
class ConsultationReviewerResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = ConsultationReviewer::class;

    protected static ?string $navigationLabel = 'Reviewers';

    protected static ?string $modelLabel = 'Reviewer';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|\UnitEnum|null $navigationGroup = 'Consultations';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'consultations/reviewers';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('consultations.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false; // switch a reviewer off instead: the profile is part of the cases' history
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('user_id')->label(__('Account'))->required()->searchable()->native(false)
                    ->disabledOn('edit')
                    ->unique(ignoreRecord: true)
                    ->getSearchResultsUsing(fn (string $search) => User::where('is_active', true)
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->whereNotIn('id', ConsultationReviewer::pluck('user_id'))
                        ->limit(20)->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->email})"])->all())
                    ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? "{$u->name} ({$u->email})" : null),
                TextInput::make('credentials')->label(__('Credentials shown with answers'))->maxLength(150)->placeholder('MD, FRCOphth — Retina specialist'),
                TextInput::make('license_number')->label(__('Licence number'))->maxLength(60)->helperText(__('Stored encrypted; never shown to members.')),
                TextInput::make('license_country')->label(__('Licensing country'))->maxLength(60),
                CheckboxList::make('kinds')->label(__('Services'))->required()->options(Ui::options(ConsultationType::KINDS))
                    ->helperText(__('The kinds of case this reviewer may answer.')),
                Select::make('topics')->label(__('Topics'))->multiple()->relationship('topics', 'name')->preload()->native(false)
                    ->helperText(__('Leave empty for all topics. A topic includes its subtopics.')),
                TextInput::make('max_open')->label(__('Maximum open cases'))->numeric()->minValue(1)->maxValue(200)->default(10)->required(),
                DatePicker::make('expires_at')->label(__('Verification valid until'))->native(false)->helperText(__('E.g. when the licence must be checked again. Empty = no end date.')),
                Toggle::make('is_active')->label(__('Active'))->default(true),
                Toggle::make('can_respond')->label(__('Can answer cases'))->dehydrated(false)
                    ->afterStateHydrated(fn (Toggle $component, ?ConsultationReviewer $record) => $component->state($record ? (bool) $record->user?->hasDirectPermission('consultations.respond') : true))
                    ->helperText(__('Grants the “Answer consultations” permission to this account only.')),
                Textarea::make('notes')->label(__('Internal notes on the verification'))->rows(3)->maxLength(1000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('user.name')->label(__('Reviewer'))->weight('medium')->searchable()->description(fn (ConsultationReviewer $r) => $r->credentials),
            TextColumn::make('kinds')->label(__('Services'))->badge()->color('gray')->formatStateUsing(fn ($state) => __(ConsultationType::KINDS[$state] ?? $state)),
            TextColumn::make('topics.name')->label(__('Topics'))->badge()->placeholder(__('All topics'))->limitList(3),
            TextColumn::make('open')->label(__('Open cases'))->state(fn (ConsultationReviewer $r) => $r->openCount().' / '.$r->max_open),
            TextColumn::make('verified_at')->label(__('Verified'))->date('j M Y')->placeholder('—')
                ->description(fn (ConsultationReviewer $r) => $r->expires_at ? __('until :date', ['date' => $r->expires_at->format('j M Y')]) : null),
            IconColumn::make('current')->label(__('Can answer'))->boolean()
                ->state(fn (ConsultationReviewer $r) => $r->isCurrent() && $r->user?->hasDirectPermission('consultations.respond')),
        ])->recordActions([
            EditAction::make(),
            Action::make('verify')->label(__('Verified today'))->icon('heroicon-o-check-badge')->color('success')->requiresConfirmation()
                ->modalDescription(__('Confirm that you have checked this reviewer’s identity, qualifications and licence.'))
                ->action(fn (ConsultationReviewer $record) => static::markVerified($record)),
        ]);
    }

    public static function markVerified(ConsultationReviewer $reviewer): void
    {
        $reviewer->update(['verified_by' => auth()->id(), 'verified_at' => now()]);
        ActivityLog::record('consultation.reviewer_verified', "Consultation reviewer {$reviewer->user?->name} verified", $reviewer);
    }

    /** Keeps the account's direct "consultations.respond" permission in step with the form switch. */
    public static function syncRespond(ConsultationReviewer $reviewer, bool $canRespond): void
    {
        $user = $reviewer->user;
        if (! $user || $user->hasDirectPermission('consultations.respond') === $canRespond) {
            return;
        }
        $canRespond ? $user->givePermissionTo('consultations.respond') : $user->revokePermissionTo('consultations.respond');
        ActivityLog::record('consultation.reviewer_permission', ($canRespond ? 'Granted' : 'Removed')." consultation answering for {$user->name}", $reviewer);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsultationReviewers::route('/'),
            'create' => Pages\CreateConsultationReviewer::route('/create'),
            'edit' => Pages\EditConsultationReviewer::route('/{record}/edit'),
        ];
    }
}

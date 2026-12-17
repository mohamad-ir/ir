<?php

namespace App\Filament\Resources\ConsultationTypes;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Models\ConsultationType;
use App\Support\Ui;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Consultations › Services: what members can request, response times and the retention rule of each. */
class ConsultationTypeResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = ConsultationType::class;

    protected static ?string $navigationLabel = 'Services';

    protected static ?string $modelLabel = 'Service';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|\UnitEnum|null $navigationGroup = 'Consultations';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'consultations/services';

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
        return static::canViewAny() && ! $record->consultations()->withTrashed()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(100),
                Select::make('kind')->label(__('Kind of answer'))->required()->native(false)->live()
                    ->options(Ui::options(ConsultationType::KINDS))
                    ->disabled(fn (?ConsultationType $record) => $record?->consultations()->withTrashed()->exists())
                    ->helperText(fn (Get $get) => __(ConsultationType::KIND_NOTES[$get('kind')] ?? '')),
                Textarea::make('description')->rows(2)->maxLength(300)->columnSpanFull()->helperText(__('Shown when members choose a service.')),
                Textarea::make('guidance')->label(__('Guidance for members'))->rows(3)->maxLength(1000)->columnSpanFull()
                    ->helperText(__('Shown on the case form, e.g. which images and information to include.')),
                TextInput::make('response_hours')->label(__('Expected response time (hours)'))->numeric()->required()->minValue(1)->maxValue(2160)->default(72),
                TextInput::make('sort_order')->numeric()->default(0),
                Toggle::make('is_active')->label(__('Members can request this service'))->default(true)->columnSpanFull(),
            ]),
            Section::make('Retention')->heading(__('Retention and deletion'))->columns(2)->schema([
                Text::make(__('Medical records may have to be kept for a period set by law. Confirm these values with your legal adviser for each service.'))->columnSpanFull(),
                TextInput::make('retention_months')->label(__('Keep closed cases for … months'))->numeric()->required()->minValue(0)->maxValue(600)->default(24)
                    ->helperText(__('0 = keep until deleted by a manager.')),
                Radio::make('deletion_policy')->label(__('When the member asks to delete a case'))->default('grace')->options(Ui::options([
                    'grace' => 'Delete it (restorable during the grace period, then destroyed)',
                    'retain' => 'Keep it until the retention period ends (legal record) and record the request',
                ])),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->reorderable('sort_order')->columns([
            TextColumn::make('name')->weight('medium')->description(fn (ConsultationType $r) => __($r->kindLabel())),
            TextColumn::make('response_hours')->label(__('Response time'))->formatStateUsing(fn ($state) => trans_choice(':count hour|:count hours', $state, ['count' => $state])),
            TextColumn::make('retention_months')->label(__('Retention'))->formatStateUsing(fn ($state) => $state ? trans_choice(':count month|:count months', $state, ['count' => $state]) : __('Until deleted')),
            TextColumn::make('deletion_policy')->label(__('Member deletion'))->badge()->color(fn ($state) => $state === 'retain' ? 'warning' : 'gray')
                ->formatStateUsing(fn ($state) => $state === 'retain' ? __('Kept (legal record)') : __('Allowed')),
            TextColumn::make('consultations_count')->counts('consultations')->label(__('Cases')),
            IconColumn::make('is_active')->label(__('Active'))->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsultationTypes::route('/'),
            'create' => Pages\CreateConsultationType::route('/create'),
            'edit' => Pages\EditConsultationType::route('/{record}/edit'),
        ];
    }
}

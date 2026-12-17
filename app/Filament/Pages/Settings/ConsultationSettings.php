<?php

namespace App\Filament\Pages\Settings;

use App\Models\CareerStage;
use App\Services\Consultations\ConsultationFiles;
use App\Services\Consultations\ConsultationVault;
use App\Support\Settings;
use App\Support\Ui;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;

/** Consultations › Settings: availability, limits, workflow and SLA, notifications, retention and consent. */
class ConsultationSettings extends SettingsPage
{
    protected static ?string $slug = 'consultations/settings';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Consultation settings';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static string|\UnitEnum|null $navigationGroup = 'Consultations';

    protected static ?int $navigationSort = 5;

    protected function groups(): array
    {
        return ['consultations'];
    }

    protected function permission(): string
    {
        return 'consultations.manage';
    }

    protected function mutateStateBeforeFill(array $state): array
    {
        unset($state['consultations']['sealed_keyring']); // the sealed keyring is managed on the Encryption keys page only

        return $state;
    }

    protected function mutateStateBeforeSave(array $state): array
    {
        $c = &$state['consultations'];
        unset($c['sealed_keyring'], $c['consent_version']);

        if (($c['mode'] ?? 'off') !== 'off' && ! app(ConsultationVault::class)->isReady()) {
            throw ValidationException::withMessages(['data.consultations.mode' => __('Set up or unlock the encryption key first (Consultations › Encryption keys).')]);
        }
        // A changed consent text gets a new version, so each case records which wording the member accepted.
        if (trim((string) ($c['consent_text'] ?? '')) !== trim((string) Settings::get('consultations.consent_text'))
            || trim((string) ($c['rights_text'] ?? '')) !== trim((string) Settings::get('consultations.rights_text'))) {
            $c['consent_version'] = (int) Settings::get('consultations.consent_version', 1) + 1;
        }

        return $state;
    }

    protected function components(): array
    {
        $files = app(ConsultationFiles::class);
        $server = __('Server: upload_max_filesize :u, post_max_size :p, memory_limit :m. Files are uploaded in pieces of :c, so large files work even with small server limits.', [
            'u' => ini_get('upload_max_filesize'), 'p' => ini_get('post_max_size'), 'm' => ini_get('memory_limit'),
            'c' => round($files->chunkBytes() / 1048576, 1).' MB',
        ]);

        return [
            Tabs::make()->persistTabInQueryString()->tabs([
                Tab::make('General')->label(__('General'))->icon('heroicon-o-power')->schema([
                    Section::make()->columns(2)->schema([
                        Radio::make('consultations.mode')->label(__('Availability'))->columnSpanFull()->options(Ui::options([
                            'off' => 'Off — hidden from everyone',
                            'team' => 'Team only — staff and reviewers can try it before launch',
                            'on' => 'On — open to eligible members',
                        ]))->helperText(__('Before opening it to members, complete the legal review in the admin guide (Consultation Center › Before launch).')),
                        TextInput::make('consultations.notice')->label(__('Notice'))->required()->maxLength(160)->columnSpanFull()
                            ->helperText(__('Shown on every consultation page and before submitting. Default: “This service is not for emergencies.”')),
                        Textarea::make('consultations.intro')->label(__('Introduction'))->rows(3)->maxLength(600)->columnSpanFull(),
                        Radio::make('consultations.eligibility')->label(__('Who can submit cases'))->live()->options(Ui::options([
                            'verified' => 'Every member with a confirmed email address',
                            'members' => 'Paying members only',
                            'stages' => 'Members in selected career stages',
                        ])),
                        CheckboxList::make('consultations.eligible_stages')->label(__('Career stages'))->options(fn () => CareerStage::options(false))
                            ->visible(fn (Get $get) => $get('consultations.eligibility') === 'stages'),
                        Radio::make('consultations.assignment')->label(__('Assignment'))->columnSpanFull()->options(Ui::options([
                            'manual' => 'A case manager assigns each case to a reviewer',
                            'claim' => 'Verified reviewers can also take new cases themselves',
                        ])),
                        Toggle::make('consultations.allow_transfer')->label(__('Reviewers can transfer a case to a colleague'))->columnSpanFull(),
                    ]),
                ]),
                Tab::make('Limits')->label(__('Limits'))->icon('heroicon-o-scale')->schema([
                    Section::make()->columns(2)->schema([
                        TextInput::make('consultations.max_open')->label(__('Open cases per member'))->numeric()->minValue(1)->maxValue(50)->required(),
                        TextInput::make('consultations.max_per_month')->label(__('New cases per member in 30 days'))->numeric()->minValue(1)->maxValue(100)->required(),
                        TextInput::make('consultations.max_files')->label(__('Files per case'))->numeric()->minValue(1)->maxValue(100)->required(),
                        TextInput::make('consultations.max_file_mb')->label(__('Maximum file size (MB)'))->numeric()->minValue(1)->maxValue((int) (config('consultations.max_file_bytes') / 1048576))->required()
                            ->helperText(__('Images larger than about 25 MB need a PHP memory limit of 256 MB to remove their metadata.')),
                        CheckboxList::make('consultations.file_types')->label(__('Allowed files'))->required()->columns(4)->columnSpanFull()
                            ->options(['jpg' => 'JPEG', 'png' => 'PNG', 'webp' => 'WebP', 'pdf' => 'PDF'])
                            ->helperText(__('Images are checked, rotated upright and stripped of metadata; PDFs with scripts, attachments or forms are refused.')),
                        Toggle::make('consultations.clamav')->label(__('Scan uploads with ClamAV when the server has it'))->columnSpanFull()
                            ->helperText(ConsultationFiles::clamavBinary() ? __('ClamAV was found on this server.') : __('ClamAV is not available on this server; the other checks still apply.')),
                        Text::make($server)->columnSpanFull(),
                    ]),
                ]),
                Tab::make('Workflow')->label(__('Workflow & response times'))->icon('heroicon-o-arrow-path')->schema([
                    Section::make()->columns(2)->schema([
                        Text::make(__('The expected response time is set per service (Consultations › Services).'))->columnSpanFull(),
                        TextInput::make('consultations.due_soon_hours')->label(__('Warn the reviewer … hours before the reply is due'))->numeric()->minValue(0)->maxValue(168),
                        TextInput::make('consultations.max_follow_ups')->label(__('Follow-up questions after an answer'))->numeric()->minValue(0)->maxValue(20),
                        TextInput::make('consultations.reopen_days')->label(__('Members can reopen a closed case within … days'))->numeric()->minValue(0)->maxValue(365),
                        TextInput::make('consultations.max_reopens')->label(__('Times a case can be reopened'))->numeric()->minValue(0)->maxValue(10),
                        TextInput::make('consultations.auto_close_answered_days')->label(__('Close answered cases after … days without activity'))->numeric()->minValue(1)->maxValue(365),
                        TextInput::make('consultations.info_reminder_days')->label(__('Remind the member about requested information after … days'))->numeric()->minValue(1)->maxValue(90),
                        TextInput::make('consultations.auto_close_info_days')->label(__('Close the case if the information does not arrive within … days'))->numeric()->minValue(1)->maxValue(365),
                    ]),
                ]),
                Tab::make('Notifications')->label(__('Notifications'))->icon('heroicon-o-bell')->schema([
                    Section::make()->schema([
                        Text::make(__('Emails only say that something changed and link to the case; they never contain clinical details.')),
                        Toggle::make('consultations.notify_members')->label(__('Email members about replies and status changes')),
                        Toggle::make('consultations.notify_reviewers')->label(__('Email reviewers about assigned cases, new information and due dates')),
                        Toggle::make('consultations.notify_managers')->label(__('Email case managers about new and overdue cases')),
                        TextInput::make('consultations.manager_email')->label(__('Extra address for case manager emails'))->email()->maxLength(190),
                    ]),
                ]),
                Tab::make('Retention')->label(__('Retention & deletion'))->icon('heroicon-o-archive-box')->schema([
                    Section::make()->columns(2)->schema([
                        Text::make(__('How long a closed case is kept, and whether members can delete it, is set per service (Consultations › Services), because legal duties differ between educational reviews and clinical consultations. A legal hold on a case always prevents deletion. Ask your legal adviser which periods apply.'))->columnSpanFull(),
                        TextInput::make('consultations.grace_days')->label(__('Deleted cases can be restored for … days'))->numeric()->minValue(0)->maxValue(365),
                        TextInput::make('consultations.draft_days')->label(__('Remove unsent drafts after … days'))->numeric()->minValue(1)->maxValue(365),
                    ]),
                ]),
                Tab::make('Consent')->label(__('Consent & rights'))->icon('heroicon-o-document-check')->schema([
                    Section::make()->schema([
                        Text::make(fn () => __('Current version: :v. Changing either text creates a new version; each case keeps the version its author accepted.', ['v' => Settings::get('consultations.consent_version', 1)])),
                        Textarea::make('consultations.consent_text')->label(__('Declaration accepted before submitting'))->rows(8)->required()->maxLength(4000),
                        Textarea::make('consultations.rights_text')->label(__('Your rights'))->rows(4)->required()->maxLength(2000)
                            ->helperText(__('Tells members that they keep all rights to what they submit and that it is not at the site owner’s disposal.')),
                    ]),
                ]),
            ]),
        ];
    }
}

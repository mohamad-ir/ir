<?php

namespace App\Filament\Pages\Consultations;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Services\Consultations\ConsultationVault;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Consultations › Encryption keys (super administrators). Creates the separate keyring for case data,
 * restores it after a server move or backup restore, rotates it and hands out the recovery kit.
 */
class ConsultationKeys extends Page
{
    use TranslatesPageLabels;

    protected static ?string $slug = 'consultations/keys';

    protected static ?string $navigationLabel = 'Encryption keys';

    protected static ?string $title = 'Encryption keys';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|\UnitEnum|null $navigationGroup = 'Consultations';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.consultations.keys';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->isSuperAdmin() && $user->can('consultations.manage');
    }

    protected function getViewData(): array
    {
        $vault = app(ConsultationVault::class);

        return [
            'supported' => ConsultationVault::supported(),
            'status' => $vault->status(),
            'summary' => $vault->summary(),
            'keyPath' => $vault->keyPath(),
            'mode' => Settings::get('consultations.mode', 'off'),
        ];
    }

    protected function passphrase(string $label = 'Recovery passphrase'): TextInput
    {
        return TextInput::make('passphrase')->label(__($label))->password()->revealable()->required()->autocomplete('off');
    }

    protected function getHeaderActions(): array
    {
        $vault = app(ConsultationVault::class);
        $status = fn () => $vault->status();

        return [
            Action::make('setup')->label(__('Create keys'))->icon('heroicon-o-key')
                ->visible(fn () => ConsultationVault::supported() && $status() === 'missing')
                ->modalDescription(__('Choose a long passphrase (at least 12 characters) and store it in a password manager. Without it, case data cannot be recovered after a server move or backup restore — not even by the developer.'))
                ->schema([
                    $this->passphrase()->minLength(12),
                    TextInput::make('passphrase_confirmation')->label(__('Repeat the passphrase'))->password()->required()->same('passphrase'),
                ])
                ->action(fn (array $data) => $this->run(fn () => $vault->setup($data['passphrase']), 'Encryption keys created. Download the recovery kit and keep it with the passphrase.')),

            Action::make('unlock')->label(__('Restore keys'))->icon('heroicon-o-lock-open')
                ->visible(fn () => $status() === 'locked')
                ->modalDescription(__('The key file is missing on this server (for example after a move or a backup restore). Enter the recovery passphrase to restore it from the recovery copy in the database.'))
                ->schema([$this->passphrase()])
                ->action(fn (array $data) => $this->limited(fn () => $vault->unlock($data['passphrase']), 'Keys restored. Consultations are available again.')),

            Action::make('import')->label(__('Import recovery kit'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn () => ConsultationVault::supported() && $status() !== 'ready')
                ->schema([
                    FileUpload::make('kit')->label(__('Recovery kit (.json)'))->required()->storeFiles(false)->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(64),
                    $this->passphrase(),
                ])
                ->action(function (array $data) use ($vault) {
                    $file = $data['kit'];
                    $json = $file instanceof TemporaryUploadedFile ? $file->get() : '';
                    $this->limited(fn () => $vault->importRecoveryKit($json, $data['passphrase']), 'Recovery kit imported and keys restored.');
                }),

            Action::make('download')->label(__('Download recovery kit'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => $status() !== 'missing')
                ->action(fn () => response()->streamDownload(fn () => print ($vault->recoveryKit()), 'consultation-recovery-kit-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json'])),

            Action::make('rotate')->label(__('Rotate key'))->icon('heroicon-o-arrow-path')->color('warning')
                ->visible(fn () => $status() === 'ready')
                ->modalDescription(__('Creates a new master key for new data. Existing cases are moved to it in the background (every 15 minutes); files are not rewritten. Download a new recovery kit afterwards.'))
                ->schema([$this->passphrase()])
                ->action(fn (array $data) => $this->limited(fn () => $vault->rotate($data['passphrase']), 'New key created. Download the new recovery kit.')),

            Action::make('passphrase')->label(__('Change passphrase'))->icon('heroicon-o-pencil-square')->color('gray')
                ->visible(fn () => $status() === 'ready')
                ->schema([
                    TextInput::make('new')->label(__('New passphrase'))->password()->revealable()->required()->minLength(12),
                    TextInput::make('new_confirmation')->label(__('Repeat the new passphrase'))->password()->required()->same('new'),
                ])
                ->action(fn (array $data) => $this->run(fn () => $vault->changePassphrase($data['new']), 'Passphrase changed. Download the new recovery kit; older kits keep working with the old passphrase.')),

            Action::make('retire')->label(__('Remove old keys'))->icon('heroicon-o-trash')->color('gray')
                ->visible(fn () => $status() === 'ready' && count($vault->summary()['keys']) > 1)
                ->modalDescription(__('Removes master keys that no case uses any more. Older backups and recovery kits still contain them.'))
                ->schema([$this->passphrase()])
                ->action(function (array $data) use ($vault) {
                    $this->limited(function () use ($vault, $data) {
                        $n = $vault->removeRetiredKeys($data['passphrase']);
                        if ($n === 0) {
                            throw new \RuntimeException(__('No key can be removed yet: some cases still use it.'));
                        }
                    }, 'Old keys removed.');
                }),
        ];
    }

    /** Passphrase attempts are rate-limited: the sealed copy is in every backup and must resist guessing. */
    protected function limited(callable $fn, string $success): void
    {
        $key = 'consultation-keys:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            Notification::make()->danger()->title(__('Too many attempts. Try again in :minutes minutes.', ['minutes' => ceil(RateLimiter::availableIn($key) / 60)]))->send();

            return;
        }
        RateLimiter::hit($key, 900);
        if ($this->run($fn, $success)) {
            RateLimiter::clear($key);
        }
    }

    protected function run(callable $fn, string $success): bool
    {
        try {
            $fn();
            Notification::make()->success()->title(__($success))->persistent()->send();

            return true;
        } catch (Throwable $e) {
            Notification::make()->danger()->title(__($e instanceof \SodiumException ? 'The recovery passphrase is not correct.' : $e->getMessage()))->send();

            return false;
        }
    }
}

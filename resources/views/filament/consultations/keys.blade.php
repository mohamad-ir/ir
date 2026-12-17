<x-filament-panels::page>
    @if (! $supported)
        <div class="rounded-xl bg-danger-50 p-4 text-sm text-danger-800 dark:bg-danger-950/40 dark:text-danger-300">{{ __('The PHP sodium extension is required (DirectAdmin › PHP settings).') }}</div>
    @endif

    <x-filament::section>
        <div class="flex flex-wrap items-center gap-3">
            @php($badge = ['ready' => ['success', 'Ready'], 'locked' => ['danger', 'Locked — the key file is missing'], 'missing' => ['gray', 'Not set up']][$status])
            <x-filament::badge :color="$badge[0]">{{ __($badge[1]) }}</x-filament::badge>
            <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('Availability') }}: {{ __(['off' => 'Off', 'team' => 'Team only', 'on' => 'On'][$mode] ?? $mode) }}</span>
        </div>
        <div class="mt-4 space-y-2 text-sm text-gray-700 dark:text-gray-300">
            @if ($status === 'missing')
                <p>{{ __('Case data is encrypted with its own keys, separate from the site’s application key, so a copied database or backup cannot be read. Create the keys before switching consultations on.') }}</p>
            @elseif ($status === 'locked')
                <p class="font-medium text-danger-700 dark:text-danger-400">{{ __('Consultations are unavailable until the keys are restored. This is expected after moving the site or restoring a backup: use “Restore keys” with the recovery passphrase.') }}</p>
            @else
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div><dt class="text-gray-500">{{ __('Active key') }}</dt><dd class="font-mono">{{ $summary['active'] }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('Keys on this server') }}</dt><dd class="font-mono">{{ implode(', ', $summary['keys']) }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('Recovery copy updated') }}</dt><dd>{{ $summary['sealed_at'] ? \Illuminate\Support\Carbon::parse($summary['sealed_at'])->timezone(config('app.display_timezone', config('app.timezone')))->format('j M Y H:i') : '—' }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('Cases waiting to move to the active key') }}</dt><dd>{{ $summary['pending_rewrap'] }}</dd></div>
                </dl>
            @endif
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('How the keys are kept')" collapsible collapsed>
        <ul class="list-disc space-y-2 ps-5 text-sm text-gray-700 dark:text-gray-300">
            <li>{{ __('Key file on this server:') }} <code class="text-xs">{{ $keyPath }}</code> — {{ __('outside the public folder and not included in backups.') }}</li>
            <li>{{ __('A recovery copy, locked with your passphrase, is stored in the database and therefore travels with every backup. Without the passphrase it is useless.') }}</li>
            <li>{{ __('After a server move or a backup restore, open this page and choose “Restore keys”.') }}</li>
            <li>{{ __('Rotate the key once a year or when someone with server access leaves. Then download the new recovery kit.') }}</li>
            <li class="font-medium">{{ __('If both the key file and the passphrase are lost, the case data cannot be recovered by anyone.') }}</li>
        </ul>
    </x-filament::section>
</x-filament-panels::page>

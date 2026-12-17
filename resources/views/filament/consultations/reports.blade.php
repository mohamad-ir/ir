@php($card = 'rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10')
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-2">
        @foreach ([30 => '30 days', 90 => '90 days', 365 => '12 months'] as $d => $label)
            <x-filament::button size="sm" :color="$days === $d ? 'primary' : 'gray'" wire:click="$set('days', {{ $d }})">{{ __($label) }}</x-filament::button>
        @endforeach
    </div>

    <div class="grid gap-4 sm:grid-cols-3 xl:grid-cols-6">
        @foreach ([
            ['Submitted in period', $totals['submitted']],
            ['Open now', $totals['open']],
            ['Not assigned', $totals['unassigned']],
            ['Reply overdue', $totals['overdue']],
            ['Median first reply', $totals['median_hours'] === null ? '—' : trans_choice(':count hour|:count hours', $totals['median_hours'], ['count' => $totals['median_hours']])],
            ['First reply on time', $totals['on_time'] === null ? '—' : $totals['on_time'].'%'],
        ] as [$label, $value])
            <div class="{{ $card }}">
                <p class="text-sm text-gray-500">{{ __($label) }}</p>
                <p class="mt-1 text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        @foreach ([['By status', $byStatus->mapWithKeys(fn ($r) => [__($r['label']) => $r['count']])], ['By service', $byType], ['By topic', $byTopic]] as [$heading, $rows])
            <div class="{{ $card }}">
                <h3 class="mb-3 text-sm font-semibold">{{ __($heading) }}</h3>
                @php($max = max(1, $rows->max() ?? 1))
                <ul class="space-y-2 text-sm">
                    @forelse ($rows as $label => $count)
                        <li>
                            <div class="flex justify-between gap-2"><span class="truncate">{{ $label }}</span><span class="tabular-nums text-gray-500">{{ $count }}</span></div>
                            <div class="mt-1 h-1.5 rounded-full bg-gray-100 dark:bg-white/10"><div class="h-1.5 rounded-full bg-primary-500" style="width: {{ round($count / $max * 100) }}%"></div></div>
                        </li>
                    @empty
                        <li class="text-gray-500">{{ __('No cases in this period.') }}</li>
                    @endforelse
                </ul>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="{{ $card }}">
            <h3 class="mb-3 text-sm font-semibold">{{ __('Cases per month') }}</h3>
            @php($max = max(1, $trend->max()))
            <div class="flex h-40 items-end gap-2">
                @foreach ($trend as $month => $count)
                    <div class="flex flex-1 flex-col items-center gap-1">
                        <span class="text-xs tabular-nums text-gray-500">{{ $count }}</span>
                        <div class="w-full rounded-t bg-primary-500" style="height: {{ max(2, round($count / $max * 120)) }}px"></div>
                        <span class="text-[10px] text-gray-500">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->format('M') }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="{{ $card }}">
            <h3 class="mb-3 text-sm font-semibold">{{ __('Reviewer workload') }}</h3>
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-gray-500"><tr><th class="py-1">{{ __('Reviewer') }}</th><th class="py-1 text-right">{{ __('Open') }}</th><th class="py-1 text-right">{{ __('Answered in period') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($reviewers as $r)
                        <tr class="{{ $r['current'] ? '' : 'text-gray-400' }}">
                            <td class="py-2">{{ $r['name'] }}</td>
                            <td class="py-2 text-right tabular-nums {{ $r['open'] >= $r['max'] ? 'font-semibold text-warning-600' : '' }}">{{ $r['open'] }} / {{ $r['max'] }}</td>
                            <td class="py-2 text-right tabular-nums">{{ $r['answered'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-4 text-center text-gray-500">{{ __('No reviewers yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>

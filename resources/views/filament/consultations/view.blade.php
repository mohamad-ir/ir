<x-filament-panels::page>
    @php($tz = config('app.display_timezone', config('app.timezone')))
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-filament::section :heading="__('Case')">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Status') }}</dt><dd class="mt-1"><x-filament::badge :color="$case->statusColor()" class="inline-flex">{{ __($case->statusLabel()) }}</x-filament::badge></dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Service') }}</dt><dd class="mt-1 font-medium">{{ $case->type?->name ?? '—' }} <span class="text-gray-500">({{ __($case->kindLabel()) }})</span></dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Topic') }}</dt><dd class="mt-1">{{ $case->topic?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Reviewer') }}</dt><dd class="mt-1">{{ $case->assignee?->name ?? __('Not assigned') }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Submitted') }}</dt><dd class="mt-1">{{ $case->submitted_at?->timezone($tz)->format('j M Y H:i') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Reply due') }}</dt><dd class="mt-1 {{ $case->isOverdue() ? 'font-semibold text-danger-600' : '' }}">{{ $case->due_at?->timezone($tz)->format('j M Y H:i') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('First reply') }}</dt><dd class="mt-1">{{ $case->first_response_at?->timezone($tz)->format('j M Y H:i') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Closed') }}</dt><dd class="mt-1">{{ $case->closed_at?->timezone($tz)->format('j M Y H:i') ?? '—' }} @if ($case->close_reason)<span class="text-gray-500">({{ str($case->close_reason)->replace('_', ' ') }})</span>@endif</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Correspondence') }}</dt><dd class="mt-1">{{ trans_choice(':count message|:count messages', $messageCount, ['count' => $messageCount]) }} · {{ trans_choice(':count document|:count documents', $fileCount, ['count' => $fileCount]) }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">{{ __('Deletion') }}</dt><dd class="mt-1">
                        @if ($case->purged_at) {{ __('Permanently deleted on :date', ['date' => $case->purged_at->format('j M Y')]) }}
                        @elseif ($case->legal_hold) <span class="font-semibold text-warning-600">{{ __('Legal hold') }}</span> — {{ $case->legal_hold_reason }}
                        @elseif ($case->purge_after) {{ __('Scheduled for :date', ['date' => $case->purge_after->format('j M Y')]) }}
                        @else — @endif
                        @if ($case->deletion_requested_at)<br><span class="text-gray-500">{{ __('Member asked for deletion on :date', ['date' => $case->deletion_requested_at->format('j M Y')]) }}</span>@endif
                    </dd></div>
                </dl>
            </x-filament::section>

            @if ($clinical !== null)
                <x-filament::section :heading="__('Clinical content')" icon="heroicon-o-eye">
                    <p class="mb-2 font-semibold">{{ $case->title }}</p>
                    <dl class="space-y-4 text-sm">
                        @foreach (['summary' => 'Presentation and findings', 'history' => 'Relevant history', 'treatment' => 'Current diagnosis and plan', 'question' => 'Question'] as $field => $label)
                            @if (filled($clinical[$field]))
                                <div><dt class="font-medium text-gray-500 dark:text-gray-400">{{ __($label) }}</dt><dd class="mt-1 whitespace-pre-line">{{ $clinical[$field] }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                    <div class="mt-6 space-y-3">
                        @foreach ($messages as $message)
                            @php($content = $message->content())
                            <div class="rounded-lg p-4 text-sm ring-1 {{ $message->is_internal ? 'bg-warning-50 ring-warning-200 dark:bg-warning-950/30 dark:ring-warning-800' : 'ring-gray-200 dark:ring-white/10' }}">
                                <p class="font-semibold">{{ __($message->typeLabel()) }} <span class="font-normal text-gray-500">· {{ $message->user?->name ?? '—' }} · {{ $message->created_at->timezone($tz)->format('j M Y H:i') }}</span></p>
                                @foreach (($content['sections'] ?? []) as $key => $text)
                                    <p class="mt-2"><span class="font-medium">{{ __(\App\Models\ConsultationMessage::OPINION_SECTIONS[$key] ?? $key) }}:</span> <span class="whitespace-pre-line">{{ $text }}</span></p>
                                @endforeach
                                @if (filled($content['text'] ?? null))<p class="mt-2 whitespace-pre-line">{{ $content['text'] }}</p>@endif
                                @if (! empty($content['items']))<ul class="mt-2 list-disc ps-5">@foreach ($content['items'] as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
                            </div>
                        @endforeach
                    </div>
                    @if ($documents->isNotEmpty())
                        <ul class="mt-6 divide-y divide-gray-100 text-sm dark:divide-white/5">
                            @foreach ($documents as $file)
                                <li class="flex items-center justify-between gap-3 py-2">
                                    <span>{{ $file->displayName() }} <span class="text-gray-500">· {{ $file->humanSize() }}</span></span>
                                    <x-filament::link :href="route('account.consultations.files.show', [$case, $file]).'?download=1'" icon="heroicon-m-arrow-down-tray">{{ __('Download') }}</x-filament::link>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-filament::section>
            @endif
        </div>

        <div class="space-y-6">
            <x-filament::section :heading="__('History')">
                <ol class="space-y-3 text-sm">
                    @foreach ($case->events->sortByDesc('id') as $event)
                        <li>
                            <p class="font-medium">{{ __($event->label()) }}</p>
                            <p class="text-xs text-gray-500">{{ $event->created_at?->timezone($tz)->format('j M Y H:i') }} @if ($event->user) · {{ $event->user->name }} @endif
                                @if (! empty($event->data['to'])) → {{ $event->data['to'] }}@endif</p>
                        </li>
                    @endforeach
                </ol>
            </x-filament::section>
            @if ($accessLog !== null)
                <x-filament::section :heading="__('Access log')" collapsible>
                    <ol class="space-y-2 text-xs">
                        @forelse ($accessLog as $entry)
                            <li><span class="font-medium">{{ $entry->user?->name ?? __('System') }}</span> — {{ $entry->description }}<br><span class="text-gray-500">{{ $entry->created_at->timezone($tz)->format('j M Y H:i') }} · {{ $entry->ip_address }}</span></li>
                        @empty
                            <li class="text-gray-500">{{ __('No entries yet.') }}</li>
                        @endforelse
                    </ol>
                </x-filament::section>
            @endif
        </div>
    </div>
</x-filament-panels::page>

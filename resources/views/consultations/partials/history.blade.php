<ol class="space-y-3 border-s border-line ps-4" role="list">
    @foreach ($case->events->sortByDesc('id') as $event)
        <li class="relative text-sm">
            <span class="absolute -start-[1.3rem] top-1.5 size-2 rounded-full bg-line-strong"></span>
            <p class="font-medium text-ink">{{ $event->label() }}@if ($forReviewer && $event->user) <span class="font-normal text-muted">· {{ $event->user->name }}</span>@endif</p>
            <p class="text-xs text-muted">{{ $event->created_at?->timezone(setting('site.timezone', 'UTC'))->format('j M Y, H:i') }}</p>
        </li>
    @endforeach
</ol>

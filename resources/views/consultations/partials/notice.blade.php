@if (filled($notice = setting('consultations.notice')))
    <div class="flex items-start gap-3 rounded-ui bg-highlight/10 px-4 py-3 text-sm text-ink ring-1 ring-highlight/25" role="note">
        <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0 text-highlight" />
        <p>{{ $notice }}</p>
    </div>
@endif

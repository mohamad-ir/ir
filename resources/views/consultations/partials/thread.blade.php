{{-- Correspondence. $messages, $case, $filesByMessage, $imageIndex (file id => viewer index), $forReviewer --}}
<ol class="space-y-4" role="list">
    @forelse ($messages as $message)
        @php
            $content = $message->content();
            $mine = $message->user_id === auth()->id();
            $fromMember = $message->user_id !== null && $message->user_id === $case->user_id;
            $tone = match (true) {
                $message->is_internal => 'bg-highlight/5 ring-highlight/25',
                $message->type === 'opinion' || $message->type === 'addendum' => 'bg-accent/5 ring-accent/25',
                $message->type === 'info_request' => 'bg-primary/5 ring-primary/20',
                default => 'bg-surface ring-line',
            };
            $author = $fromMember ? ($forReviewer ? 'Member' : 'You') : ($mine ? 'You' : ($content['reviewer']['name'] ?? $message->user?->name ?? 'Reviewer'));
        @endphp
        <li id="m{{ $message->id }}" class="rounded-ui p-5 ring-1 {{ $tone }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-ink">
                    {{ $message->typeLabel() }}
                    @if ($message->is_internal)<span class="chip-highlight ml-1">Internal — not visible to the member</span>@endif
                </p>
                <p class="text-xs text-muted">{{ $author }} · <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->timezone(setting('site.timezone', 'UTC'))->format('j M Y, H:i') }}</time></p>
            </div>

            @if (! empty($content['sections']))
                <div class="mt-4 space-y-4">
                    @foreach (\App\Models\ConsultationMessage::OPINION_SECTIONS as $key => $label)
                        @if (filled($content['sections'][$key] ?? null))
                            <section>
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-accent-ink">{{ $label }}</h4>
                                <p class="mt-1 whitespace-pre-line text-[0.95rem] leading-relaxed text-ink">{{ $content['sections'][$key] }}</p>
                            </section>
                        @endif
                    @endforeach
                    @if (! empty($content['reviewer']['name']))
                        <p class="text-sm text-muted">— {{ $content['reviewer']['name'] }}@if (! empty($content['reviewer']['credentials'])), {{ $content['reviewer']['credentials'] }}@endif</p>
                    @endif
                    <p class="rounded-ui bg-subtle px-3 py-2 text-xs text-muted">{{ \App\Models\ConsultationType::KIND_NOTES[$content['kind'] ?? $case->kind] ?? '' }}</p>
                </div>
            @elseif (filled($content['text'] ?? null))
                <p class="mt-3 whitespace-pre-line text-[0.95rem] leading-relaxed text-ink">{{ $content['text'] }}</p>
            @endif

            @if (! empty($content['items']))
                <ul class="mt-3 list-disc space-y-1 ps-5 text-sm text-ink">
                    @foreach ($content['items'] as $item)<li>{{ $item }}</li>@endforeach
                </ul>
            @endif

            @if (($filesByMessage[$message->id] ?? collect())->isNotEmpty())
                <ul class="mt-4 flex flex-wrap gap-2" role="list">
                    @foreach ($filesByMessage[$message->id] as $file)
                        <li>
                            @if (isset($imageIndex[$file->id]))
                                <button type="button" x-on:click="show({{ $imageIndex[$file->id] }})" class="chip-outline hover:text-ink"><x-heroicon-m-photo class="size-3.5" /> {{ $file->displayName() }}</button>
                            @else
                                <a href="{{ route('account.consultations.files.show', [$case, $file]) }}?download=1" class="chip-outline hover:text-ink"><x-heroicon-m-document class="size-3.5" /> {{ $file->displayName() }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </li>
    @empty
        <li class="text-sm text-muted">No correspondence yet.</li>
    @endforelse
</ol>

{{-- Case documents: images open in the OCT viewer (zoom, contrast, invert); PDFs download. --}}
@if ($documents->isEmpty())
    <p class="text-sm text-muted">No documents.</p>
@else
    @php($images = $documents->filter->isImage()->values())
    @if ($images->isNotEmpty())
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3" role="list">
            @foreach ($images as $i => $file)
                <li>
                    <button type="button" x-on:click="show({{ $i }})" class="group block w-full overflow-hidden rounded-ui bg-black ring-1 ring-line focus-visible:ring-2 focus-visible:ring-accent" aria-label="Open {{ $file->displayName() }} in the viewer">
                        @if ($file->preview_path)
                            <img src="{{ route('account.consultations.files.preview', [$case, $file]) }}" alt="" loading="lazy" class="aspect-[4/3] w-full object-contain transition group-hover:opacity-90">
                        @else
                            <span class="grid aspect-[4/3] w-full place-items-center text-white/60"><x-heroicon-o-photo class="size-8" /></span>
                        @endif
                    </button>
                    <p class="mt-1.5 truncate text-xs text-muted" title="{{ $file->displayName() }}">{{ collect([$file->modality?->abbreviation ?: $file->modality?->name, $file->eye, $file->taken_on?->format('j M Y')])->filter()->implode(' · ') ?: $file->displayName() }}</p>
                </li>
            @endforeach
        </ul>
    @endif
    @php($others = $documents->reject->isImage())
    @if ($others->isNotEmpty())
        <ul class="mt-4 divide-y divide-line rounded-ui ring-1 ring-line" role="list">
            @foreach ($others as $file)
                <li class="flex items-center gap-3 px-3 py-2.5 text-sm">
                    <x-heroicon-o-document-text class="size-5 shrink-0 text-muted" />
                    <span class="min-w-0 flex-1 truncate text-ink">{{ $file->displayName() }}</span>
                    <span class="text-xs text-muted">{{ $file->humanSize() }}</span>
                    <a href="{{ route('account.consultations.files.show', [$case, $file]) }}?download=1" class="btn btn-ghost btn-sm" aria-label="Download {{ $file->displayName() }}"><x-heroicon-m-arrow-down-tray /></a>
                </li>
            @endforeach
        </ul>
    @endif
@endif

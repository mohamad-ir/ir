{{-- Chunked uploader. $case, $upload (accept, maxMb, maxFiles), $pending, $modalities --}}
@php
    $existing = $pending->map(fn ($f) => ['id' => $f->id, 'name' => $f->displayName(), 'size' => $f->humanSize(), 'image' => $f->isImage(),
        'url' => route('account.consultations.files.show', [$case, $f]), 'preview' => $f->preview_path ? route('account.consultations.files.preview', [$case, $f]) : null,
        'delete' => route('account.consultations.files.destroy', [$case, $f])])->values();
    $cfg = [
        'start' => route('account.consultations.uploads.start', $case),
        'chunk' => route('account.consultations.uploads.chunk', [$case, '__UPLOAD__']),
        'complete' => route('account.consultations.uploads.complete', [$case, '__UPLOAD__']),
        'csrf' => csrf_token(), 'accept' => $upload['accept'], 'maxBytes' => $upload['maxMb'] * 1048576,
        'maxFiles' => $upload['maxFiles'] - ($alreadyAttached ?? 0), 'existing' => $existing,
    ];
@endphp
<div x-data="consultationUploader(@js($cfg))" class="space-y-4">
    <div class="grid gap-3 sm:grid-cols-3">
        <div>
            <label class="field-label" for="up-modality-{{ $case->id }}">Imaging</label>
            <select id="up-modality-{{ $case->id }}" x-model="modality" class="input">
                <option value="">Not specified</option>
                @foreach ($modalities as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="up-eye-{{ $case->id }}">Eye</label>
            <select id="up-eye-{{ $case->id }}" x-model="eye" class="input">
                <option value="">Not specified</option>
                @foreach (\App\Models\Consultation::EYES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="up-date-{{ $case->id }}">Date taken</label>
            <input id="up-date-{{ $case->id }}" type="date" x-model="takenOn" max="{{ now()->toDateString() }}" class="input">
        </div>
    </div>
    <p class="field-hint -mt-2">These details are saved with the next files you add.</p>

    <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-ui border-2 border-dashed px-6 py-8 text-center transition"
           :class="dragging ? 'border-accent bg-accent/5' : 'border-line-strong hover:border-accent'"
           x-on:dragover.prevent="dragging = true" x-on:dragleave.prevent="dragging = false" x-on:drop.prevent="dragging = false; pick($event.dataTransfer.files)">
        <x-heroicon-o-arrow-up-tray class="size-7 text-accent" />
        <span class="text-sm font-semibold text-ink">Drop files here or choose files</span>
        <span class="text-xs text-muted">{{ strtoupper(str_replace(['.', ','], ['', ', '], $upload['accept'])) }} · up to {{ $upload['maxMb'] }} MB each</span>
        <input type="file" multiple accept="{{ $upload['accept'] }}" class="sr-only" x-on:change="pick($event.target.files); $event.target.value = ''">
    </label>
    <p class="field-error" x-show="error" x-text="error" role="alert"></p>

    <ul class="space-y-2" role="list" x-show="queue.length || done.length">
        <template x-for="item in queue" :key="item.name + item.file.size">
            <li class="rounded-ui px-3 py-2.5 text-sm ring-1 ring-line">
                <div class="flex items-center gap-3">
                    <span class="min-w-0 flex-1 truncate text-ink" x-text="item.name"></span>
                    <span class="text-xs tabular-nums text-muted" x-show="item.state !== 'error'" x-text="item.progress + '%'"></span>
                    <button type="button" class="link text-xs" x-show="item.state === 'error'" x-on:click="dismiss(item)">Dismiss</button>
                </div>
                <span class="mt-2 block h-1 overflow-hidden rounded-full bg-line" x-show="item.state !== 'error'"><span class="block h-full bg-accent transition-all" :style="`width:${item.progress}%`"></span></span>
                <p class="mt-1 text-xs" :class="item.state === 'error' ? 'text-red-700 dark:text-red-300' : 'text-muted'" x-text="item.message"></p>
            </li>
        </template>
        <template x-for="doc in done" :key="doc.id">
            <li class="flex items-center gap-3 rounded-ui px-3 py-2.5 text-sm ring-1 ring-line">
                <x-heroicon-m-check-circle class="size-5 shrink-0 text-accent" />
                <span class="min-w-0 flex-1 truncate text-ink" x-text="doc.name"></span>
                <span class="text-xs text-muted" x-text="doc.size"></span>
                <button type="button" class="btn btn-ghost btn-sm" x-on:click="remove(doc)" :aria-label="'Remove ' + doc.name"><x-heroicon-m-trash /></button>
            </li>
        </template>
    </ul>
    <input type="hidden" name="_uploads_busy" :value="busy ? 1 : 0">
</div>

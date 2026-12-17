@extends('account.layout')
@section('account')
    @php(extract(\App\Support\ConsultationViewer::data($case, $documents)))
    <div x-data="caseViewer(@js($viewerImages))">
        <a href="{{ route('account.consultations.index') }}" class="link-arrow"><x-heroicon-m-arrow-left /> My consultations</a>
        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <span class="font-mono font-semibold text-ink">{{ $case->reference }}</span><span>·</span><span>{{ $case->type?->name ?? $case->kindLabel() }}</span>
                    @if ($case->topic)<span>·</span><span>{{ $case->topic->name }}</span>@endif
                </p>
                <h2 class="mt-1 font-heading text-3xl font-medium text-ink">{{ $case->title }}</h2>
            </div>
            @include('consultations.partials.status', ['case' => $case])
        </div>
        <div class="mt-6">@include('consultations.partials.stepper')</div>
        <div class="mt-5">@include('consultations.partials.notice')</div>

        @if ($case->status === 'awaiting_info')
            <div class="mt-6 rounded-ui bg-primary/5 px-4 py-3 text-sm text-ink ring-1 ring-primary/20" role="status">
                <strong>The reviewer needs more information.</strong> Please answer below and add any documents requested.
            </div>
        @endif
        @if ($case->deletion_requested_at)
            <div class="mt-6 rounded-ui bg-subtle px-4 py-3 text-sm text-muted ring-1 ring-line">
                You asked for this case to be deleted on {{ $case->deletion_requested_at->format('j M Y') }}.
                {{ $case->purge_after ? 'It must be kept for legal reasons and will be deleted on '.$case->purge_after->format('j M Y').'.' : 'It must be kept for legal reasons.' }}
            </div>
        @endif

        <div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-8">
                <section>
                    <h3 class="font-heading text-xl font-semibold text-ink">Correspondence</h3>
                    <div class="mt-4">@include('consultations.partials.thread', ['forReviewer' => false])</div>
                </section>

                @php($canWrite = in_array($case->status, ['submitted', 'assigned', 'in_review', 'awaiting_info']) || ($case->status === 'answered' && $followUpsLeft > 0))
                @if ($canWrite)
                    <section class="card space-y-4 p-6">
                        <h3 class="font-heading text-lg font-semibold text-ink">
                            {{ match ($case->status) { 'awaiting_info' => 'Answer the reviewer', 'answered' => 'Ask a follow-up question', default => 'Add information' } }}
                        </h3>
                        @if ($case->status === 'answered')<p class="text-sm text-muted">{{ $followUpsLeft }} follow-up {{ \Illuminate\Support\Str::plural('question', $followUpsLeft) }} left for this case.</p>@endif
                        <form method="post" action="{{ route('account.consultations.message', $case) }}" class="space-y-4">
                            @csrf
                            <div>
                                <label for="text" class="sr-only">Message</label>
                                <textarea id="text" name="text" rows="5" class="input" maxlength="10000" placeholder="Write your message…">{{ old('text') }}</textarea>
                                @error('text')<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                            @include('consultations.partials.uploader', ['alreadyAttached' => $documents->count()])
                            <button class="btn btn-primary">Send</button>
                        </form>
                    </section>
                @endif
            </div>

            <aside class="space-y-6">
                <section class="card p-5">
                    <h3 class="font-semibold text-ink">Documents</h3>
                    <div class="mt-4">@include('consultations.partials.documents')</div>
                </section>
                <details class="card p-5" @if ($messages->count() <= 1) open @endif>
                    <summary class="cursor-pointer font-semibold text-ink">Case details</summary>
                    <dl class="mt-4 space-y-3 text-sm">
                        @foreach (['summary' => 'Presentation and findings', 'history' => 'Relevant history', 'treatment' => 'Current diagnosis and plan'] as $field => $label)
                            @if (filled($clinical[$field]))
                                <div><dt class="font-medium text-muted">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line text-ink">{{ $clinical[$field] }}</dd></div>
                            @endif
                        @endforeach
                        <div><dt class="font-medium text-muted">Patient</dt><dd class="mt-1 text-ink">{{ collect([$case->patient_age ? $case->patient_age.' years' : null, $case->patient_sex ? ucfirst($case->patient_sex) : null, $case->eye ? \App\Models\Consultation::EYES[$case->eye] : null])->filter()->implode(' · ') ?: '—' }}</dd></div>
                    </dl>
                </details>
                <section class="card p-5">
                    <h3 class="font-semibold text-ink">History</h3>
                    <div class="mt-4">@include('consultations.partials.history', ['forReviewer' => false])</div>
                </section>
                <section class="card space-y-3 p-5 text-sm">
                    @if ($case->status === 'answered')
                        <form method="post" action="{{ route('account.consultations.resolve', $case) }}">@csrf<button class="btn btn-secondary btn-sm w-full">My question is answered — close the case</button></form>
                    @endif
                    @if (in_array($case->status, ['submitted', 'assigned', 'in_review', 'awaiting_info']))
                        <form method="post" action="{{ route('account.consultations.withdraw', $case) }}" x-data x-on:submit="if (!confirm('Withdraw this consultation?')) $event.preventDefault()">@csrf<button class="btn btn-ghost btn-sm w-full">Withdraw the consultation</button></form>
                    @endif
                    @if ($canReopen)
                        <form method="post" action="{{ route('account.consultations.reopen', $case) }}">@csrf<button class="btn btn-secondary btn-sm w-full">Reopen the case</button></form>
                    @endif
                    @if ($case->isFinished() && ! $case->deletion_requested_at)
                        <form method="post" action="{{ route('account.consultations.destroy', $case) }}" x-data x-on:submit="if (!confirm('Delete this case and its documents? This cannot be undone.')) $event.preventDefault()">
                            @csrf @method('DELETE')<button class="w-full text-center text-sm font-medium text-red-700 hover:underline dark:text-red-300">Delete this case</button>
                        </form>
                    @endif
                    <p class="text-xs text-muted">{{ setting('consultations.rights_text') }}</p>
                </section>
            </aside>
        </div>
        @include('cases.partials.lightbox')
    </div>
@endsection

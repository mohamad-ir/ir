@extends('account.layout')
@section('account')
    @php(extract(\App\Support\ConsultationViewer::data($case, $documents)))
    <div x-data="caseViewer(@js($viewerImages))">
        <a href="{{ route('account.review.index') }}" class="link-arrow"><x-heroicon-m-arrow-left /> Cases for review</a>
        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <span class="font-mono font-semibold text-ink">{{ $case->reference }}</span><span>·</span><span>{{ $case->type?->name ?? $case->kindLabel() }}</span>
                    @if ($case->topic)<span>·</span><span>{{ $case->topic->name }}</span>@endif
                </p>
                <h2 class="mt-1 font-heading text-3xl font-medium text-ink">{{ $case->title }}</h2>
                <p class="mt-2 text-sm text-muted">
                    Submitted {{ $case->submitted_at?->timezone(setting('site.timezone', 'UTC'))->format('j M Y, H:i') }}
                    · {{ $case->submitter_role === 'self' ? 'About the submitter' : 'Submitted by a clinician' }}@if ($case->user?->careerStageLabel()) ({{ $case->user->careerStageLabel() }})@endif
                    @if ($case->due_at) · <span class="{{ $case->isOverdue() ? 'font-semibold text-red-700 dark:text-red-300' : '' }}">Due {{ $case->due_at->timezone(setting('site.timezone', 'UTC'))->format('j M, H:i') }}</span>@endif
                </p>
            </div>
            @include('consultations.partials.status', ['case' => $case])
        </div>

        @if ($canClaim)
            <form method="post" action="{{ route('account.review.claim', $case) }}" class="card mt-6 flex flex-wrap items-center justify-between gap-3 p-5">
                @csrf
                <p class="text-sm text-ink">This case is waiting for a reviewer in your area.</p>
                <button class="btn btn-primary">Take this case</button>
            </form>
        @endif

        <div class="mt-8 grid gap-8 xl:grid-cols-[18rem_minmax(0,1fr)_20rem]">
            <aside class="space-y-6 xl:order-1">
                <section class="card p-5">
                    <h3 class="font-semibold text-ink">Case details</h3>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div><dt class="font-medium text-muted">Patient</dt><dd class="mt-1 text-ink">{{ collect([$case->patient_age ? $case->patient_age.' years' : null, $case->patient_sex ? ucfirst($case->patient_sex) : null, $case->eye ? \App\Models\Consultation::EYES[$case->eye] : null])->filter()->implode(' · ') ?: '—' }}</dd></div>
                        @foreach (['summary' => 'Presentation and findings', 'history' => 'Relevant history', 'treatment' => 'Current diagnosis and plan', 'question' => 'Question'] as $field => $label)
                            @if (filled($clinical[$field]))
                                <div><dt class="font-medium text-muted">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line text-ink">{{ $clinical[$field] }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                </section>
                <section class="card p-5">
                    <h3 class="font-semibold text-ink">History</h3>
                    <div class="mt-4">@include('consultations.partials.history', ['forReviewer' => true])</div>
                </section>
            </aside>

            <div class="min-w-0 space-y-8 xl:order-2">
                <section>
                    <h3 class="font-heading text-xl font-semibold text-ink">Correspondence</h3>
                    <div class="mt-4">@include('consultations.partials.thread', ['forReviewer' => true])</div>
                </section>

                @if ($canRespond && $case->isOpen())
                    <section class="card p-6" x-data="{ panel: @js($case->status === 'answered' ? 'note' : 'answer') }">
                        <div class="flex flex-wrap gap-1 rounded-full bg-subtle p-1 ring-1 ring-line" role="tablist">
                            @foreach (['answer' => $case->status === 'answered' ? 'Add to the opinion' : 'Expert opinion', 'request' => 'Request information', 'note' => 'Internal note'] as $key => $label)
                                <button type="button" role="tab" x-on:click="panel = '{{ $key }}'" :aria-selected="panel === '{{ $key }}'" class="rounded-full px-4 py-1.5 text-sm font-medium" :class="panel === '{{ $key }}' ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink'">{{ $label }}</button>
                            @endforeach
                        </div>

                        <form x-show="panel === 'answer'" method="post" action="{{ route('account.review.answer', $case) }}" class="mt-5 space-y-4">
                            @csrf
                            @foreach (\App\Models\ConsultationMessage::OPINION_SECTIONS as $key => $label)
                                <div>
                                    <label for="op-{{ $key }}" class="field-label">{{ $label }}</label>
                                    <textarea id="op-{{ $key }}" name="{{ $key }}" rows="{{ $key === 'limitations' ? 2 : 4 }}" class="input" maxlength="20000">{{ old($key) }}</textarea>
                                    @if ($key === 'limitations')<p class="field-hint">For example: based on the images provided only; no examination.</p>@endif
                                </div>
                            @endforeach
                            @error('summary')<p class="field-error">{{ $message }}</p>@enderror
                            <p class="rounded-ui bg-subtle px-3 py-2 text-xs text-muted">Added under your answer: {{ \App\Models\ConsultationType::KIND_NOTES[$case->kind] ?? '' }}</p>
                            <details class="text-sm"><summary class="cursor-pointer font-medium text-ink">Attach files to the answer</summary><div class="mt-4">@include('consultations.partials.uploader', ['alreadyAttached' => $documents->count()])</div></details>
                            <button class="btn btn-primary">Send to the member</button>
                        </form>

                        <form x-show="panel === 'request'" x-cloak method="post" action="{{ route('account.review.request', $case) }}" class="mt-5 space-y-4">
                            @csrf
                            <div>
                                <label for="rq-text" class="field-label">Message to the member</label>
                                <textarea id="rq-text" name="text" rows="4" class="input" required maxlength="10000"></textarea>
                            </div>
                            <div>
                                <label for="rq-items" class="field-label">What is needed <span class="font-normal text-muted">one item per line</span></label>
                                <textarea id="rq-items" name="items" rows="3" class="input" placeholder="OCT of the fellow eye&#10;Visual acuity at the last visit"></textarea>
                            </div>
                            <button class="btn btn-primary">Send request</button>
                        </form>

                        <form x-show="panel === 'note'" x-cloak method="post" action="{{ route('account.review.note', $case) }}" class="mt-5 space-y-4">
                            @csrf
                            <div>
                                <label for="note-text" class="field-label">Internal note <span class="font-normal text-muted">never shown to the member</span></label>
                                <textarea id="note-text" name="text" rows="4" class="input" required maxlength="10000"></textarea>
                            </div>
                            <button class="btn btn-secondary">Save note</button>
                        </form>
                    </section>
                @endif
            </div>

            <aside class="space-y-6 xl:order-3">
                <section class="card p-5">
                    <h3 class="font-semibold text-ink">Documents</h3>
                    <div class="mt-4">@include('consultations.partials.documents')</div>
                </section>
                @if ($canRespond && $case->isOpen())
                    <section class="card space-y-4 p-5 text-sm">
                        <h3 class="font-semibold text-ink">Case actions</h3>
                        @if ($transferTo->isNotEmpty())
                            <form method="post" action="{{ route('account.review.transfer', $case) }}" class="space-y-2">
                                @csrf
                                <label for="tr-reviewer" class="field-label">Transfer to</label>
                                <select id="tr-reviewer" name="reviewer" class="input" required>
                                    @foreach ($transferTo as $r)<option value="{{ $r->user_id }}">{{ $r->user->name }}@if ($r->credentials), {{ $r->credentials }}@endif</option>@endforeach
                                </select>
                                <input name="reason" class="input" placeholder="Reason" required maxlength="500">
                                <button class="btn btn-secondary btn-sm">Transfer</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('account.review.close', $case) }}" x-data="{ decline: false }" class="space-y-2">
                            @csrf
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="decline" class="checkbox"> Decline (outside the service, urgent, or not answerable)</label>
                            <textarea x-show="decline" x-cloak name="text" rows="3" class="input" placeholder="Explain to the member why the case is declined and what to do instead."></textarea>
                            <input type="hidden" name="action" :value="decline ? 'decline' : 'close'">
                            <button class="btn btn-ghost btn-sm" x-text="decline ? 'Decline the case' : 'Close the case'" x-on:click="if (!confirm('Are you sure?')) $event.preventDefault()"></button>
                        </form>
                    </section>
                @endif
            </aside>
        </div>
        @include('cases.partials.lightbox')
    </div>
@endsection

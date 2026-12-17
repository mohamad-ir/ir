@extends('account.layout')
@section('account')
    <a href="{{ route('account.consultations.index') }}" class="link-arrow"><x-heroicon-m-arrow-left /> My consultations</a>
    <div class="mt-4 flex flex-wrap items-center gap-3">
        <h2 class="font-heading text-3xl font-medium text-ink">New consultation</h2>
        @include('consultations.partials.status', ['case' => $case])
        <span class="font-mono text-sm text-muted">{{ $case->reference }}</span>
    </div>
    <p class="mt-2 text-muted">{{ $case->type?->name }} — {{ $case->type?->kindNote() }}</p>
    <div class="mt-5">@include('consultations.partials.notice')</div>

    @if ($errors->any())
        <div class="mt-6 rounded-ui bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200 dark:bg-red-950 dark:text-red-200 dark:ring-red-900" role="alert">
            <ul class="list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="post" action="{{ route('account.consultations.update', $case) }}" class="mt-8 space-y-8" x-data="{ role: @js(old('submitter_role', $case->submitter_role)) }">
        @csrf @method('PUT')

        <section class="card space-y-5 p-6 sm:p-8">
            <h3 class="font-heading text-xl font-semibold text-ink"><span class="text-accent">1.</span> About the case</h3>
            <fieldset>
                <legend class="field-label">This case is about</legend>
                <div class="mt-2 flex flex-wrap gap-5">
                    <label class="flex items-center gap-2.5 text-sm"><input type="radio" name="submitter_role" value="clinician" x-model="role" class="checkbox rounded-full"> A patient I am treating or have seen</label>
                    <label class="flex items-center gap-2.5 text-sm"><input type="radio" name="submitter_role" value="self" x-model="role" class="checkbox rounded-full"> Myself</label>
                </div>
            </fieldset>
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="title" class="field-label">Short title</label>
                    <input id="title" name="title" value="{{ old('title', $case->title) }}" maxlength="160" class="input" placeholder="e.g. Subretinal fluid after anti-VEGF — persistent or recurrent?">
                    <p class="field-hint">Shown in lists. Do not include names or other identifying details.</p>
                </div>
                <div>
                    <label for="topic_id" class="field-label">Topic</label>
                    <select id="topic_id" name="topic_id" class="input">
                        <option value="">Choose…</option>
                        @foreach ($topics->whereNull('parent_id') as $topic)
                            <option value="{{ $topic->id }}" @selected(old('topic_id', $case->topic_id) == $topic->id)>{{ $topic->name }}</option>
                            @foreach ($topics->where('parent_id', $topic->id) as $child)
                                <option value="{{ $child->id }}" @selected(old('topic_id', $case->topic_id) == $child->id)>— {{ $child->name }}</option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="eye" class="field-label">Eye</label>
                    <select id="eye" name="eye" class="input">
                        <option value="">Not specified</option>
                        @foreach (\App\Models\Consultation::EYES as $k => $label)<option value="{{ $k }}" @selected(old('eye', $case->eye) === $k)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="patient_age" class="field-label">Age (years) <span class="font-normal text-muted">optional</span></label>
                    <input id="patient_age" type="number" min="0" max="120" name="patient_age" value="{{ old('patient_age', $case->patient_age) }}" class="input">
                </div>
                <div>
                    <label for="patient_sex" class="field-label">Sex <span class="font-normal text-muted">optional</span></label>
                    <select id="patient_sex" name="patient_sex" class="input">
                        <option value="">Not specified</option>
                        @foreach (['female' => 'Female', 'male' => 'Male', 'other' => 'Other'] as $k => $label)<option value="{{ $k }}" @selected(old('patient_sex', $case->patient_sex) === $k)>{{ $label }}</option>@endforeach
                    </select>
                </div>
            </div>
            <p class="field-hint">We never ask for names, dates of birth or record numbers. Please do not include them anywhere.</p>
        </section>

        <section class="card space-y-5 p-6 sm:p-8">
            <h3 class="font-heading text-xl font-semibold text-ink"><span class="text-accent">2.</span> Clinical details</h3>
            @foreach ([
                'summary' => ['Presentation and findings', 'Symptoms, visual acuity, examination and imaging findings.', 6],
                'history' => ['Relevant history', 'Ocular and systemic history, previous treatment, medication.', 4],
                'treatment' => ['Current diagnosis and plan', 'Especially for a second opinion: what has been diagnosed and proposed.', 3],
                'question' => ['Your question', 'What would you like the reviewer to answer?', 3],
            ] as $field => [$label, $hint, $rows])
                <div>
                    <label for="{{ $field }}" class="field-label">{{ $label }} @if (in_array($field, ['summary', 'question']))<span class="text-red-700">*</span>@endif</label>
                    <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}" class="input" maxlength="10000">{{ old($field, $clinical[$field]) }}</textarea>
                    <p class="field-hint">{{ $hint }}</p>
                </div>
            @endforeach
        </section>

        <section class="card space-y-5 p-6 sm:p-8">
            <h3 class="font-heading text-xl font-semibold text-ink"><span class="text-accent">3.</span> Images and documents</h3>
            <p class="text-sm text-muted">OCT, fundus photographs, angiography, visual fields or reports (PDF). Location and camera data are removed automatically; files are encrypted as soon as they arrive. <strong class="text-ink">Check that no name or date of birth is printed on the images</strong> — some devices write them into the picture itself.</p>
            @include('consultations.partials.uploader', ['alreadyAttached' => 0])
        </section>

        <section class="card space-y-5 p-6 sm:p-8">
            <h3 class="font-heading text-xl font-semibold text-ink"><span class="text-accent">4.</span> Confirm and submit</h3>
            <div class="whitespace-pre-line rounded-ui bg-subtle p-4 text-sm leading-relaxed text-ink">{{ setting('consultations.consent_text') }}</div>
            <div class="space-y-3 text-sm">
                @foreach ([
                    'not_emergency' => setting('consultations.notice') ?: 'This service is not for emergencies.',
                    'deidentified' => 'The information and images are de-identified, and I have permission to share this case.',
                    'service' => 'I understand the nature of this service: '.$case->type?->kindNote(),
                    'rights' => setting('consultations.rights_text'),
                ] as $key => $label)
                    <label class="flex items-start gap-3"><input type="checkbox" name="consent[]" value="{{ $key }}" class="checkbox mt-0.5" @checked(in_array($key, old('consent', [])))> <span>{{ $label }}</span></label>
                @endforeach
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <button name="action" value="submit" class="btn btn-primary btn-lg">Submit consultation</button>
            <button name="action" value="save" class="btn btn-secondary btn-lg">Save draft</button>
        </div>
    </form>
    <form method="post" action="{{ route('account.consultations.destroy', $case) }}" class="mt-6" x-data x-on:submit="if (!confirm('Delete this draft and its documents?')) $event.preventDefault()">
        @csrf @method('DELETE')
        <button class="text-sm font-medium text-red-700 hover:underline dark:text-red-300">Delete draft</button>
    </form>
@endsection

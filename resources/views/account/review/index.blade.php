@extends('account.layout')
@section('account')
    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="eyebrow">Consultation Workspace</p>
            <h2 class="mt-2 font-heading text-3xl font-medium text-ink">Cases for review</h2>
            <p class="mt-2 text-sm text-muted">{{ collect($reviewer->kinds)->map(fn ($k) => \App\Models\ConsultationType::KINDS[$k] ?? $k)->implode(' · ') }}@if ($reviewer->topics->isNotEmpty()) — {{ $reviewer->topics->pluck('name')->implode(', ') }}@endif</p>
        </div>
    </div>

    <nav class="mt-6 flex flex-wrap gap-1 border-b border-line" aria-label="Queues">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('account.review.index', ['tab' => $key]) }}" class="-mb-px border-b-2 px-3 py-2 text-sm font-medium {{ $tab === $key ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink' }}" @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} @if (($counts[$key] ?? 0) > 0)<span class="ml-1 rounded-full bg-subtle px-1.5 text-xs">{{ $counts[$key] }}</span>@endif
            </a>
        @endforeach
    </nav>

    <form method="get" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_12rem_10rem_10rem_auto]">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input name="q" value="{{ request('q') }}" class="input" placeholder="Reference (CN-…)" aria-label="Search by reference">
        <select name="type" class="input" aria-label="Service">
            <option value="">All services</option>
            @foreach ($types as $type)<option value="{{ $type->id }}" @selected(request('type') == $type->id)>{{ $type->name }}</option>@endforeach
        </select>
        <select name="topic" class="input" aria-label="Topic">
            <option value="">All topics</option>
            @foreach ($topics as $topic)<option value="{{ $topic->id }}" @selected(request('topic') == $topic->id)>{{ $topic->name }}</option>@endforeach
        </select>
        <input type="date" name="from" value="{{ request('from') }}" class="input" aria-label="Submitted from">
        <input type="date" name="to" value="{{ request('to') }}" class="input" aria-label="Submitted until">
        <button class="btn btn-secondary">Filter</button>
    </form>

    @if ($cases->isEmpty())
        <p class="mt-10 text-center text-muted">No cases here.</p>
    @else
        <ul class="mt-6 space-y-3" role="list">
            @foreach ($cases as $case)
                <li class="card card-interactive relative flex flex-col gap-3 p-5 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 text-xs text-muted">
                            <span class="font-mono font-semibold text-ink">{{ $case->reference }}</span><span>·</span><span>{{ $case->type?->name ?? $case->kindLabel() }}</span>
                            @if ($case->topic)<span>·</span><span>{{ $case->topic->name }}</span>@endif
                        </p>
                        <a href="{{ route('account.review.show', $case) }}" class="mt-1 block truncate font-heading text-lg font-semibold text-ink after:absolute after:inset-0 hover:text-accent-ink">{{ $case->title }}</a>
                        <p class="mt-1 text-xs text-muted">Submitted {{ $case->submitted_at?->diffForHumans() }}
                            @if ($case->due_at) · <span class="{{ $case->isOverdue() ? 'font-semibold text-red-700 dark:text-red-300' : '' }}">{{ $case->isOverdue() ? 'Overdue since' : 'Due' }} {{ $case->due_at->timezone(setting('site.timezone', 'UTC'))->format('j M, H:i') }}</span>@endif
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        @if ($case->unreadFor(auth()->user()))<span class="chip-accent">New activity</span>@endif
                        @include('consultations.partials.status', ['case' => $case])
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-6">{{ $cases->links() }}</div>
    @endif
@endsection

@extends('account.layout')
@section('account')
    <div class="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
        <div class="max-w-2xl">
            <p class="eyebrow">Case Consultation Center</p>
            <h2 class="mt-2 font-heading text-3xl font-medium text-ink">My consultations</h2>
            <p class="mt-3 text-muted">{{ setting('consultations.intro') }}</p>
        </div>
        @if (! $cannotStart)
            <a href="{{ route('account.consultations.create') }}" class="btn btn-primary shrink-0"><x-heroicon-m-plus /> New consultation</a>
        @endif
    </div>
    <div class="mt-6 space-y-3">
        @include('consultations.partials.notice')
        @if ($cannotStart && $cases->isNotEmpty())
            <p class="text-sm text-muted">{{ $cannotStart }}</p>
        @endif
    </div>

    @if ($cases->isEmpty())
        <div class="card mt-8 p-8 text-center">
            <x-heroicon-o-clipboard-document-list class="mx-auto size-10 text-accent" />
            <h3 class="mt-3 font-heading text-xl font-semibold text-ink">No consultations yet</h3>
            <p class="mx-auto mt-2 max-w-md text-sm text-muted">{{ $cannotStart ?? 'Start a consultation to send a de-identified case, images and your question to a verified reviewer.' }}</p>
            @if (! $cannotStart)
                <a href="{{ route('account.consultations.create') }}" class="btn btn-primary mt-5">Start a consultation</a>
            @endif
        </div>
    @else
        <ul class="mt-8 space-y-3" role="list">
            @foreach ($cases as $case)
                @php($unread = $case->status !== 'draft' && $case->unreadFor(auth()->user()))
                <li class="card card-interactive relative flex flex-col gap-3 p-5 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 text-xs text-muted">
                            <span class="font-mono font-semibold text-ink">{{ $case->reference }}</span>
                            <span>·</span><span>{{ $case->type?->name ?? $case->kindLabel() }}</span>
                            @if ($case->topic)<span>·</span><span>{{ $case->topic->name }}</span>@endif
                        </p>
                        <a href="{{ route('account.consultations.show', $case) }}" class="mt-1 block truncate font-heading text-lg font-semibold text-ink after:absolute after:inset-0 hover:text-accent-ink">
                            {{ $case->title ?: 'Untitled draft' }}
                        </a>
                        <p class="mt-1 text-xs text-muted">Updated {{ ($case->last_activity_at ?? $case->updated_at)->diffForHumans() }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        @if ($unread)<span class="chip-accent">New activity</span>@endif
                        @include('consultations.partials.status', ['case' => $case])
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection

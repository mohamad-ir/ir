@extends('account.layout')
@section('account')
    <a href="{{ route('account.consultations.index') }}" class="link-arrow"><x-heroicon-m-arrow-left /> My consultations</a>
    <h2 class="mt-4 font-heading text-3xl font-medium text-ink">Which service do you need?</h2>
    <p class="mt-2 max-w-2xl text-muted">Each service has its own rules. You can describe the case and add images in the next step; nothing is sent until you submit.</p>
    <div class="mt-5">@include('consultations.partials.notice')</div>

    @if ($cannotStart)
        <div class="card mt-8 p-6 text-sm text-ink">{{ $cannotStart }}</div>
    @elseif ($types->isEmpty())
        <div class="card mt-8 p-6 text-sm text-muted">No consultation services are available at the moment.</div>
    @else
        <form method="post" action="{{ route('account.consultations.store') }}" class="mt-8 grid gap-4 lg:grid-cols-3">
            @csrf
            @foreach ($types as $type)
                <div class="card flex flex-col p-6">
                    <p class="eyebrow">{{ $type->kindLabel() }}</p>
                    <h3 class="mt-2 font-heading text-xl font-semibold text-ink">{{ $type->name }}</h3>
                    @if ($type->description)<p class="mt-2 text-sm text-muted">{{ $type->description }}</p>@endif
                    <p class="mt-4 rounded-ui bg-subtle px-3 py-2 text-xs text-muted">{{ $type->kindNote() }}</p>
                    <p class="mt-4 text-xs text-muted">Usual reply time: {{ $type->response_hours >= 48 ? round($type->response_hours / 24).' days' : $type->response_hours.' hours' }}</p>
                    <button name="type" value="{{ $type->id }}" class="btn btn-primary mt-5 self-start">Choose <x-heroicon-m-arrow-right /></button>
                </div>
            @endforeach
            @error('type')<p class="field-error lg:col-span-3">{{ $message }}</p>@enderror
        </form>
    @endif
@endsection

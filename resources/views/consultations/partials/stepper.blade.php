@php
    $steps = ['submitted' => 'Submitted', 'review' => 'Under review', 'answered' => 'Answered', 'closed' => 'Closed'];
    $at = match ($case->status) {
        'submitted' => 0, 'assigned', 'in_review', 'awaiting_info' => 1, 'answered' => 2, default => 3,
    };
@endphp
<ol class="grid grid-cols-4 gap-2" aria-label="Progress">
    @foreach ($steps as $key => $label)
        <li class="flex flex-col gap-2" @if ($loop->index === $at) aria-current="step" @endif>
            <span class="h-1.5 rounded-full {{ $loop->index <= $at ? ($loop->index === $at && in_array($case->status, ['withdrawn', 'declined']) ? 'bg-line-strong' : 'bg-accent') : 'bg-line' }}"></span>
            <span class="text-xs font-medium {{ $loop->index === $at ? 'text-ink' : 'text-muted' }}">{{ $loop->last && in_array($case->status, ['withdrawn', 'declined']) ? $case->statusLabel() : $label }}</span>
        </li>
    @endforeach
</ol>

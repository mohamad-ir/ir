<?php

namespace App\Filament\Pages\Consultations;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Models\Consultation;
use App\Models\ConsultationReviewer;
use App\Models\ConsultationType;
use App\Models\Topic;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/** Consultations › Reports: workload and response times. Counts only — no case content or member names. */
class ConsultationReports extends Page
{
    use TranslatesPageLabels;

    protected static ?string $slug = 'consultations/reports';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Consultation reports';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-pie';

    protected static string|\UnitEnum|null $navigationGroup = 'Consultations';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.consultations.reports';

    #[Url]
    public int $days = 90;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Consultation::class) ?? false;
    }

    protected function getViewData(): array
    {
        $days = in_array($this->days, [30, 90, 365], true) ? $this->days : 90;
        $cases = Consultation::withTrashed()->whereNotNull('submitted_at')->where('submitted_at', '>=', now()->subDays($days))
            ->get(['id', 'status', 'consultation_type_id', 'topic_id', 'assigned_to', 'submitted_at', 'first_response_at', 'due_at']);

        $responded = $cases->whereNotNull('first_response_at');
        $hours = $responded->map(fn ($c) => $c->submitted_at->diffInMinutes($c->first_response_at) / 60)->sort()->values();
        $onTime = $responded->filter(fn ($c) => $c->due_at === null || $c->first_response_at->lte($c->due_at))->count();
        $types = ConsultationType::pluck('name', 'id');
        $topics = Topic::whereIn('id', $cases->pluck('topic_id')->filter()->unique())->pluck('name', 'id');

        $months = collect(range(min(11, intdiv($days, 30)), 0))->mapWithKeys(fn ($i) => [now()->startOfMonth()->subMonths($i)->format('Y-m') => 0]);
        $trend = $months->merge($cases->groupBy(fn ($c) => $c->submitted_at->format('Y-m'))->map->count())->only($months->keys());

        $open = Consultation::whereIn('status', Consultation::OPEN)->whereNotNull('assigned_to')->selectRaw('assigned_to, count(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        $answeredBy = $cases->whereNotNull('assigned_to')->whereIn('status', ['answered', 'closed'])->countBy('assigned_to');
        $reviewers = ConsultationReviewer::with('user:id,name')->get()->map(fn ($r) => [
            'name' => $r->user?->name ?? '—',
            'open' => (int) ($open[$r->user_id] ?? 0),
            'max' => $r->max_open,
            'answered' => (int) ($answeredBy[$r->user_id] ?? 0),
            'current' => $r->isCurrent(),
        ])->sortByDesc('open')->values();

        return [
            'days' => $days,
            'totals' => [
                'submitted' => $cases->count(),
                'open' => Consultation::whereIn('status', Consultation::OPEN)->count(),
                'unassigned' => Consultation::where('status', 'submitted')->whereNull('assigned_to')->count(),
                'overdue' => Consultation::whereIn('status', ['submitted', 'assigned', 'in_review'])->where('due_at', '<', now())->count(),
                'median_hours' => $hours->isEmpty() ? null : round($hours[intdiv($hours->count(), 2)], 1),
                'on_time' => $responded->isEmpty() ? null : (int) round($onTime / $responded->count() * 100),
            ],
            'byStatus' => collect(Consultation::STATUSES)->except('draft')->map(fn ($label, $key) => ['label' => $label, 'count' => $cases->where('status', $key)->count()])->filter(fn ($r) => $r['count'] > 0),
            'byType' => $cases->countBy('consultation_type_id')->mapWithKeys(fn ($n, $id) => [$types[$id] ?? '—' => $n])->sortDesc(),
            'byTopic' => $cases->countBy(fn ($c) => $c->topic_id ?? 0)->mapWithKeys(fn ($n, $id) => [$topics[$id] ?? __('No topic') => $n])->sortDesc()->take(10),
            'trend' => $trend,
            'reviewers' => $reviewers,
        ];
    }
}

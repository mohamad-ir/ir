<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Consultation;
use App\Models\ConsultationMessage;
use App\Models\ConsultationType;
use App\Models\Modality;
use App\Models\Topic;
use App\Models\User;
use App\Services\Consultations\ConsultationFiles;
use App\Services\Consultations\ConsultationWorkflow;
use App\Support\Settings;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

/**
 * Consultation Workspace: verified reviewers handle their cases from their account, without
 * needing the administration dashboard. Requires a recent password confirmation.
 */
class ConsultationReviewController extends Controller
{
    use AuthorizesRequests;

    public const TABS = ['mine' => 'Assigned to me', 'available' => 'Available', 'waiting' => 'Waiting for the member', 'answered' => 'Answered', 'closed' => 'Closed'];

    public function __construct(protected ConsultationWorkflow $workflow) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $reviewer = $this->workflow->reviewerFor($user) ?? abort(403, 'Your reviewer profile is not active. Please contact the site administrator.');
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'mine';
        $claim = Settings::get('consultations.assignment', 'manual') === 'claim';

        $query = Consultation::query()->notPurged()->with('type:id,name', 'topic:id,name');
        match ($tab) {
            'available' => $query->where('status', 'submitted')->whereNull('assigned_to')->whereIn('kind', $reviewer->kinds ?? [])->when(! $claim, fn ($q) => $q->whereRaw('1 = 0')),
            'waiting' => $query->where('assigned_to', $user->id)->where('status', 'awaiting_info'),
            'answered' => $query->where('assigned_to', $user->id)->where('status', 'answered'),
            'closed' => $query->where('assigned_to', $user->id)->whereIn('status', Consultation::FINISHED),
            default => $query->where('assigned_to', $user->id)->whereIn('status', ['assigned', 'in_review']),
        };
        $query->when($request->filled('q'), fn ($q) => $q->where('reference', 'like', '%'.strtoupper(trim((string) $request->query('q'))).'%'))
            ->when($request->filled('type'), fn ($q) => $q->where('consultation_type_id', (int) $request->query('type')))
            ->when($request->filled('topic'), fn ($q) => $q->where('topic_id', (int) $request->query('topic')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('submitted_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('submitted_at', '<=', $request->date('to')));
        $cases = $query->orderByRaw('due_at is null')->orderBy('due_at')->latest('last_activity_at')->paginate(20)->withQueryString();
        if ($tab === 'available') {
            $cases->setCollection($cases->getCollection()->filter(fn (Consultation $c) => $reviewer->handlesTopic($c->topic_id))->values());
        }

        $counts = [
            'mine' => Consultation::where('assigned_to', $user->id)->whereIn('status', ['assigned', 'in_review'])->count(),
            'waiting' => Consultation::where('assigned_to', $user->id)->where('status', 'awaiting_info')->count(),
            'answered' => Consultation::where('assigned_to', $user->id)->where('status', 'answered')->count(),
        ];

        return view('account.review.index', [
            'reviewer' => $reviewer, 'cases' => $cases, 'tab' => $tab, 'tabs' => $claim ? self::TABS : array_diff_key(self::TABS, ['available' => 1]),
            'counts' => $counts, 'types' => ConsultationType::orderBy('sort_order')->get(['id', 'name']),
            'topics' => Topic::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Consultation $consultation, ConsultationFiles $files)
    {
        $user = $request->user();
        $this->authorize('view', $consultation);
        abort_if($consultation->user_id === $user->id, 404);
        abort_unless($user->can('respond', $consultation) || $user->can('claim', $consultation) || $user->checkPermissionTo('consultations.view_all'), 403);

        if ($user->can('respond', $consultation)) {
            $this->workflow->startReview($consultation, $user);
        }
        $consultation->load('type', 'topic', 'files.modality', 'events.user:id,name', 'user:id,name,career_stage,country,institution');
        $consultation->markRead($user);
        ActivityLog::record('consultation.viewed', "Consultation {$consultation->reference} opened in the workspace", $consultation);

        $internal = $user->can('seeInternal', $consultation);

        return view('account.review.show', [
            'case' => $consultation,
            'clinical' => $consultation->clinical(),
            'messages' => $consultation->visibleMessages($internal),
            'documents' => $consultation->files->where('state', 'attached')->filter(fn ($f) => $internal || ! $f->message?->is_internal)->values(),
            'pending' => $consultation->files->where('state', 'pending')->where('user_id', $user->id)->values(),
            'canRespond' => $user->can('respond', $consultation),
            'canClaim' => $user->can('claim', $consultation),
            'transferTo' => Settings::get('consultations.allow_transfer', true) && $user->can('respond', $consultation)
                ? $this->workflow->eligibleReviewers($consultation)->reject(fn ($r) => $r->user_id === $user->id)->values() : collect(),
            'upload' => ['accept' => $files->acceptAttribute(), 'maxMb' => (int) round($files->maxBytes() / 1048576), 'maxFiles' => (int) Settings::get('consultations.max_files', 20)],
            'modalities' => Modality::orderBy('sort_order')->get(['id', 'name', 'abbreviation']),
        ]);
    }

    public function claim(Request $request, Consultation $consultation)
    {
        $this->authorize('claim', $consultation);
        $this->workflow->claim($consultation, $request->user());

        return redirect()->route('account.review.show', $consultation)->with('status', 'The case is now assigned to you.');
    }

    public function answer(Request $request, Consultation $consultation)
    {
        $this->authorize('respond', $consultation);
        $data = $request->validate(collect(ConsultationMessage::OPINION_SECTIONS)->keys()->mapWithKeys(fn ($k) => [$k => ['nullable', 'string', 'max:20000']])->all());
        $this->workflow->answer($consultation, $request->user(), $data);

        return back()->with('status', 'Your opinion has been sent to the member.');
    }

    public function requestInformation(Request $request, Consultation $consultation)
    {
        $this->authorize('respond', $consultation);
        $data = $request->validate(['text' => ['required', 'string', 'max:10000'], 'items' => ['nullable', 'string', 'max:3000']]);
        $this->workflow->requestInformation($consultation, $request->user(), $data['text'], preg_split('/\r?\n/', (string) ($data['items'] ?? '')));

        return back()->with('status', 'Your request has been sent to the member.');
    }

    public function note(Request $request, Consultation $consultation)
    {
        $this->authorize('respond', $consultation);
        $data = $request->validate(['text' => ['required', 'string', 'max:10000']]);
        $this->workflow->note($consultation, $request->user(), $data['text']);

        return back()->with('status', 'Internal note saved.');
    }

    public function transfer(Request $request, Consultation $consultation)
    {
        $this->authorize('respond', $consultation);
        abort_unless(Settings::get('consultations.allow_transfer', true), 403);
        $data = $request->validate(['reviewer' => ['required', 'integer', 'exists:users,id'], 'reason' => ['required', 'string', 'max:500']]);
        $this->workflow->assign($consultation, $request->user(), User::findOrFail($data['reviewer']), $data['reason']);

        return redirect()->route('account.review.index')->with('status', 'The case has been transferred.');
    }

    public function close(Request $request, Consultation $consultation)
    {
        $this->authorize('respond', $consultation);
        $data = $request->validate(['action' => ['required', 'in:close,decline'], 'text' => ['required_if:action,decline', 'nullable', 'string', 'max:5000']]);
        $data['action'] === 'decline'
            ? $this->workflow->decline($consultation, $request->user(), (string) $data['text'])
            : $this->workflow->close($consultation, $request->user());

        return redirect()->route('account.review.index')->with('status', $data['action'] === 'decline' ? 'The case has been declined.' : 'The case has been closed.');
    }
}

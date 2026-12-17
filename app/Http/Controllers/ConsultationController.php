<?php

namespace App\Http\Controllers;

use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Models\Modality;
use App\Models\Topic;
use App\Services\Consultations\ConsultationFiles;
use App\Services\Consultations\ConsultationRetention;
use App\Services\Consultations\ConsultationWorkflow;
use App\Support\Settings;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** My consultations: the member's side of the Case Consultation Center (account area). */
class ConsultationController extends Controller
{
    use AuthorizesRequests;

    public function __construct(protected ConsultationWorkflow $workflow) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $cases = Consultation::where('user_id', $user->id)->with('type:id,name', 'topic:id,name')->latest('last_activity_at')->get();

        return view('account.consultations.index', [
            'cases' => $cases,
            'cannotStart' => $this->workflow->cannotStart($user),
            'isReviewer' => (bool) $this->workflow->reviewerFor($user),
        ]);
    }

    public function create(Request $request)
    {
        return view('account.consultations.create', [
            'types' => ConsultationType::active()->get(),
            'cannotStart' => $this->workflow->cannotStart($request->user()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['type' => ['required', 'integer', Rule::exists('consultation_types', 'id')->where('is_active', true)]]);
        $case = $this->workflow->start($request->user(), ConsultationType::findOrFail($data['type']));

        return redirect()->route('account.consultations.show', $case);
    }

    public function show(Request $request, Consultation $consultation, ConsultationFiles $files)
    {
        $this->authorize('view', $consultation);
        $user = $request->user();
        abort_unless($consultation->user_id === $user->id, 404); // reviewers use the workspace
        $consultation->load('type', 'topic', 'files.modality', 'files.message', 'events');
        $consultation->markRead($user);

        $view = $consultation->status === 'draft' ? 'account.consultations.draft' : 'account.consultations.show';

        return view($view, [
            'case' => $consultation,
            'clinical' => $consultation->clinical(),
            'messages' => $consultation->visibleMessages(false),
            'documents' => $consultation->files->where('state', 'attached')->reject(fn ($f) => $f->message?->is_internal)->values(), // files of internal notes stay with the reviewers
            'pending' => $consultation->files->where('state', 'pending')->where('user_id', $user->id)->values(),
            'topics' => Topic::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'parent_id']),
            'modalities' => Modality::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'abbreviation']),
            'upload' => ['accept' => $files->acceptAttribute(), 'maxMb' => (int) round($files->maxBytes() / 1048576), 'maxFiles' => (int) Settings::get('consultations.max_files', 20)],
            'canReopen' => $this->workflow->canReopen($consultation),
            'followUpsLeft' => max(0, (int) Settings::get('consultations.max_follow_ups', 3) - $consultation->follow_up_count),
        ]);
    }

    public function update(Request $request, Consultation $consultation)
    {
        $this->authorize('update', $consultation);
        $data = $this->validateDraft($request);
        $this->workflow->saveDraft($consultation, $data);

        if ($request->input('action') === 'submit') {
            $this->workflow->submit($consultation->refresh(), $request->user(), (array) $request->input('consent', []));

            return redirect()->route('account.consultations.show', $consultation)->with('status', 'Your consultation has been submitted. Reference '.$consultation->reference.'.');
        }

        return back()->with('status', 'Draft saved.');
    }

    public function message(Request $request, Consultation $consultation)
    {
        $this->authorize('participate', $consultation);
        $data = $request->validate(['text' => ['nullable', 'string', 'max:10000']]);
        if (blank($data['text'] ?? null)) {
            $count = $this->workflow->addDocuments($consultation, $request->user());
            abort_if($count === 0, 422, 'Please write a message or add documents.');

            return back()->with('status', 'Documents added to the case.');
        }
        $this->workflow->memberMessage($consultation, $request->user(), $data['text']);

        return back()->with('status', 'Your message has been sent.');
    }

    public function withdraw(Request $request, Consultation $consultation)
    {
        $this->authorize('participate', $consultation);
        $this->workflow->withdraw($consultation, $request->user());

        return back()->with('status', 'The consultation has been withdrawn.');
    }

    public function resolve(Request $request, Consultation $consultation)
    {
        $this->authorize('participate', $consultation);
        $this->workflow->resolve($consultation, $request->user());

        return back()->with('status', 'Thank you — the case is now closed.');
    }

    public function reopen(Request $request, Consultation $consultation)
    {
        $this->authorize('participate', $consultation);
        $this->workflow->reopen($consultation, $request->user());

        return back()->with('status', 'The case has been reopened. You can now add your question.');
    }

    public function destroy(Request $request, Consultation $consultation, ConsultationRetention $retention)
    {
        $this->authorize('participate', $consultation);
        $message = $retention->requestDeletion($consultation, $request->user());

        return redirect()->route('account.consultations.index')->with('status', $message);
    }

    protected function validateDraft(Request $request): array
    {
        return $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'submitter_role' => ['required', Rule::in(['self', 'clinician'])],
            'eye' => ['nullable', Rule::in(array_keys(Consultation::EYES))],
            'patient_age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'patient_sex' => ['nullable', Rule::in(['female', 'male', 'other'])],
            'summary' => ['nullable', 'string', 'max:10000'],
            'history' => ['nullable', 'string', 'max:10000'],
            'treatment' => ['nullable', 'string', 'max:5000'],
            'question' => ['nullable', 'string', 'max:5000'],
            'consent' => ['nullable', 'array'],
        ]);
    }
}

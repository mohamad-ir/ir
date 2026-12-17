<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Services\Consultations\ConsultationFiles;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Chunked uploads and authorised delivery of case documents, for members and reviewers alike.
 * Every download is checked against ConsultationPolicy and recorded in the activity log.
 */
class ConsultationFileController extends Controller
{
    use AuthorizesRequests;

    public function __construct(protected ConsultationFiles $files) {}

    public function start(Request $request, Consultation $consultation)
    {
        $this->authorizeUpload($request, $consultation);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1']]);

        return response()->json($this->files->startUpload($consultation, $request->user()->id, $data['name'], (int) $data['size']));
    }

    public function chunk(Request $request, Consultation $consultation, string $upload)
    {
        $this->authorizeUpload($request, $consultation);
        $index = (int) $request->query('index', -1);
        $file = $request->file('chunk');
        abort_unless($file && $file->isValid() && $index >= 0, 422, 'The upload part was not received.');
        $received = $this->files->receiveChunk($consultation, $request->user()->id, $upload, $index, (string) file_get_contents($file->getRealPath()));

        return response()->json(['received' => $received]);
    }

    public function complete(Request $request, Consultation $consultation, string $upload)
    {
        $this->authorizeUpload($request, $consultation);
        $data = $request->validate([
            'modality_id' => ['nullable', 'integer', 'exists:modalities,id'],
            'eye' => ['nullable', Rule::in(array_keys(Consultation::EYES))],
            'taken_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $file = $this->files->completeUpload($consultation, $request->user()->id, $upload, $data);

        return response()->json([
            'id' => $file->id, 'name' => $file->displayName(), 'size' => $file->humanSize(), 'image' => $file->isImage(),
            'url' => route('account.consultations.files.show', [$consultation, $file]),
            'preview' => $file->preview_path ? route('account.consultations.files.preview', [$consultation, $file]) : null,
            'delete' => route('account.consultations.files.destroy', [$consultation, $file]),
        ]);
    }

    public function cancel(Request $request, Consultation $consultation, string $upload)
    {
        $this->authorizeUpload($request, $consultation);
        $this->files->cancelUpload($consultation, $request->user()->id, $upload);

        return response()->noContent();
    }

    public function show(Request $request, Consultation $consultation, ConsultationFile $file)
    {
        $this->resolve($request, $consultation, $file);
        if ($consultation->user_id !== $request->user()->id) {
            ActivityLog::record('consultation.file_viewed', "Document #{$file->id} of consultation {$consultation->reference} opened", $consultation);
        }

        return $this->files->respond($file, download: $request->boolean('download'));
    }

    public function preview(Request $request, Consultation $consultation, ConsultationFile $file)
    {
        $this->resolve($request, $consultation, $file);

        return $this->files->respond($file, preview: true);
    }

    /** Only documents not yet sent can be removed (everything sent stays part of the record). */
    public function destroy(Request $request, Consultation $consultation, ConsultationFile $file)
    {
        $this->resolve($request, $consultation, $file);
        abort_unless($file->state === 'pending' && $file->user_id === $request->user()->id, 403);
        $this->files->delete($file);

        return $request->expectsJson() ? response()->noContent() : back();
    }

    protected function resolve(Request $request, Consultation $consultation, ConsultationFile $file): void
    {
        abort_unless($file->consultation_id === $consultation->id, 404);
        $file->setRelation('consultation', $consultation);
        $this->authorize('viewFile', $file);
    }

    /** The member while the case is open (or a draft), or the reviewer handling it. */
    protected function authorizeUpload(Request $request, Consultation $consultation): void
    {
        $user = $request->user();
        $member = $consultation->user_id === $user->id && ! $consultation->trashed()
            && in_array($consultation->status, ['draft', 'submitted', 'assigned', 'in_review', 'awaiting_info', 'answered'], true);
        abort_unless($member || $user->can('respond', $consultation), 403);
    }
}

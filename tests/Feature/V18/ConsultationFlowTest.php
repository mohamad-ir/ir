<?php

use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\ConsultationType;
use App\Services\Consultations\ConsultationWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seedRoles();
    Mail::fake();
});

it('runs a whole case: draft, upload, submit, assign, request information, answer and close', function () {
    cnSetup();
    $member = cnMember();
    $reviewer = cnReviewer();
    $type = ConsultationType::where('kind', 'educational')->first();

    $this->actingAs($member)->get('/account/consultations')->assertOk()->assertSee('My consultations')->assertSee('This service is not for emergencies.');
    expect($this->get('/account/consultations')->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $this->post('/account/consultations', ['type' => $type->id])->assertRedirect();
    $case = Consultation::firstOrFail();
    $this->get("/account/consultations/{$case->reference}")->assertOk()->assertSee('Clinical details');

    // Chunked upload of a JPEG
    $jpeg = cnJpeg();
    $start = $this->postJson("/account/consultations/{$case->reference}/uploads", ['name' => 'oct-scan.jpg', 'size' => strlen($jpeg)])->assertOk()->json();
    $part = UploadedFile::fake()->createWithContent('part', $jpeg);
    $this->post("/account/consultations/{$case->reference}/uploads/{$start['upload']}?index=0", ['chunk' => $part], ['Accept' => 'application/json'])->assertOk();
    $done = $this->postJson("/account/consultations/{$case->reference}/uploads/{$start['upload']}/complete", ['eye' => 'OD'])->assertOk()->json();
    expect($done['name'])->toBe('oct-scan.jpg');
    $file = ConsultationFile::firstOrFail();
    expect($file->state)->toBe('pending');
    // stored encrypted
    $stored = file_get_contents(config('filesystems.disks.consultations.root').'/'.$file->path);
    expect($stored)->not->toContain(substr($jpeg, 100, 50));

    $this->put("/account/consultations/{$case->reference}", [
        'submitter_role' => 'clinician', 'title' => 'Persistent fluid', 'topic_id' => cnTopic()->id,
        'summary' => 'VA 6/12, SRF on OCT', 'question' => 'Continue anti-VEGF?', 'action' => 'submit',
        'consent' => ['not_emergency', 'deidentified', 'service', 'rights'],
    ])->assertRedirect();
    $case->refresh();
    expect($case->status)->toBe('submitted')->and($file->fresh()->state)->toBe('attached')
        ->and($case->clinical()['summary'])->toBe('VA 6/12, SRF on OCT')
        ->and($case->getRawOriginal('clinical'))->not->toContain('SRF');

    app(ConsultationWorkflow::class)->assign($case, $reviewer, $reviewer);
    $this->actingAs($reviewer)->withSession(['auth.password_confirmed_at' => time()])
        ->get("/account/review/{$case->reference}")->assertOk()->assertSee('VA 6/12, SRF on OCT');
    expect($case->fresh()->status)->toBe('in_review');

    $this->post("/account/review/{$case->reference}/request-information", ['text' => 'Please send the fellow eye', 'items' => "OCT OS\nVA"])->assertRedirect();
    expect($case->fresh()->status)->toBe('awaiting_info');

    $this->actingAs($member)->post("/account/consultations/{$case->reference}/messages", ['text' => 'Fellow eye is normal'])->assertRedirect();
    expect($case->fresh()->status)->toBe('in_review');

    $this->actingAs($reviewer)->withSession(['auth.password_confirmed_at' => time()])
        ->post("/account/review/{$case->reference}/answer", ['summary' => 'Persistent SRF', 'impression' => 'Treat and extend', 'recommendations' => 'Continue'])->assertRedirect();
    expect($case->fresh()->status)->toBe('answered');

    $this->actingAs($member)->get("/account/consultations/{$case->reference}")->assertOk()->assertSee('Treat and extend')->assertDontSee('Internal note');
    $this->get("/account/consultations/{$case->reference}/files/{$file->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->post("/account/consultations/{$case->reference}/resolve")->assertRedirect();
    expect($case->fresh()->status)->toBe('closed')->and($case->fresh()->purge_after)->not->toBeNull();
});

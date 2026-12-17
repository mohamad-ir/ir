<?php

use App\Mail\ConsultationUpdate;
use App\Models\ActivityLog;
use App\Models\ConsultationFile;
use App\Models\ConsultationReviewer;
use App\Models\ConsultationType;
use App\Services\Consultations\ConsultationVault;
use App\Services\Consultations\ConsultationWorkflow;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

beforeEach(function () {
    $this->seedRoles();
    Mail::fake();
    cnSetup();
});

function cnConfirmed(TestCase $test, $user)
{
    return $test->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

/* ---------------- Who can see a case ---------------- */

it('keeps a case away from other members, guests and unassigned reviewers', function () {
    $owner = cnMember();
    $case = cnSubmitted($owner);
    $ref = $case->reference;

    $this->get("/account/consultations/{$ref}")->assertRedirect('/login');
    $this->actingAs(cnMember())->get("/account/consultations/{$ref}")->assertForbidden();
    $this->actingAs(cnMember())->postJson("/account/consultations/{$ref}/uploads", ['name' => 'a.jpg', 'size' => 10])->assertForbidden();
    $this->actingAs(cnMember())->post("/account/consultations/{$ref}/messages", ['text' => 'x'])->assertForbidden();

    $assigned = cnReviewer();
    app(ConsultationWorkflow::class)->assign($case, $assigned, $assigned);
    cnConfirmed($this, cnReviewer())->get("/account/review/{$ref}")->assertForbidden();
    cnConfirmed($this, $assigned)->get("/account/review/{$ref}")->assertOk();
});

it('does not let a super administrator read or answer a case without being a verified reviewer', function () {
    $case = cnSubmitted(cnMember());
    $admin = $this->staff();
    $file = (new ConsultationFile)->forceFill(['name' => 'x', 'consultation_id' => $case->id, 'user_id' => $case->user_id, 'state' => 'attached', 'path' => 'x', 'mime' => 'image/jpeg', 'extension' => 'jpg', 'size' => 1, 'sha256' => 'x']);
    $file->save();

    cnConfirmed($this, $admin)->get("/account/review/{$case->reference}")->assertForbidden();
    $this->post("/account/review/{$case->reference}/answer", ['summary' => 'x', 'impression' => 'y'])->assertForbidden();
    $this->get("/account/consultations/{$case->reference}/files/{$file->id}")->assertForbidden();
    $this->get("/account/consultations/{$case->reference}")->assertForbidden();
    expect($admin->can('respond', $case))->toBeFalse()->and($admin->can('view', $case))->toBeFalse();
});

it('requires both a verified profile and the respond permission to answer', function () {
    $case = cnSubmitted(cnMember());
    $reviewer = cnReviewer();
    app(ConsultationWorkflow::class)->assign($case, $reviewer, $reviewer);

    $reviewer->revokePermissionTo('consultations.respond');
    expect($reviewer->fresh()->can('respond', $case))->toBeFalse();

    $reviewer->givePermissionTo('consultations.respond');
    ConsultationReviewer::where('user_id', $reviewer->id)->update(['expires_at' => now()->subDay()]);
    expect($reviewer->fresh()->can('respond', $case))->toBeFalse();
});

it('asks reviewers to confirm their password before the workspace opens', function () {
    $this->actingAs(cnReviewer())->get('/account/review')->assertRedirect(route('password.confirm'));
});

it('hides internal notes from the member', function () {
    $member = cnMember();
    $case = cnSubmitted($member);
    $reviewer = cnReviewer();
    $workflow = app(ConsultationWorkflow::class);
    $workflow->assign($case, $reviewer, $reviewer);
    $workflow->note($case, $reviewer, 'Private colleague remark');

    $this->actingAs($member)->get("/account/consultations/{$case->reference}")->assertOk()->assertDontSee('Private colleague remark');
    cnConfirmed($this, $reviewer)->get("/account/review/{$case->reference}")->assertSee('Private colleague remark');
});

it('switches the whole centre off, or limits it to the team', function () {
    $member = cnMember();
    Settings::set('consultations.mode', 'off');
    $this->actingAs($member)->get('/account/consultations')->assertNotFound();

    Settings::set('consultations.mode', 'team');
    $this->actingAs($member)->get('/account/consultations')->assertNotFound();
    $this->actingAs(cnReviewer())->get('/account/consultations')->assertOk();
});

it('sends no case details by email and stores none in the activity log', function () {
    $member = cnMember();
    $case = cnSubmitted($member);
    $reviewer = cnReviewer();
    app(ConsultationWorkflow::class)->assign($case, $reviewer, $reviewer);

    Mail::assertQueued(ConsultationUpdate::class, function (ConsultationUpdate $mail) {
        $html = $mail->render();

        return ! str_contains($html, 'Persistent fluid') && ! str_contains($html, 'SRF') && ! str_contains($html, 'anti-VEGF');
    });
    expect(ActivityLog::all()->pluck('description')->implode(' '))->not->toContain('SRF')->not->toContain('Persistent fluid');
});

/* ---------------- Uploads ---------------- */

it('refuses disguised, dangerous and oversized files', function () {
    $member = cnMember();
    $case = app(ConsultationWorkflow::class)->start($member, ConsultationType::where('kind', 'educational')->first());
    $this->actingAs($member);

    cnUpload($this, $case, 'scan.jpg', "<?php system(\$_GET['c']); ?>".str_repeat('A', 200))->assertStatus(422)->assertJsonPath('errors.file.0', fn ($m) => str_contains($m, 'does not match'));
    cnUpload($this, $case, 'shell.php', 'x')->assertStatus(422);
    cnUpload($this, $case, 'image.svg', '<svg onload="alert(1)"/>')->assertStatus(422);
    cnUpload($this, $case, 'report.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF")->assertStatus(422);
    cnUpload($this, $case, 'report.pdf', "%PDF-1.4\n1 0 obj << /S /#4A#61vaScript >> endobj\n%%EOF")->assertStatus(422);
    // a JPEG with a PHP tail is re-encoded, so nothing of the tail survives
    Settings::set('consultations.max_file_mb', 1);
    $this->postJson("/account/consultations/{$case->reference}/uploads", ['name' => 'big.jpg', 'size' => 2 * 1048576])->assertStatus(422);
    expect(ConsultationFile::count())->toBe(0);
});

it('rejects out-of-order parts, oversize parts and someone else’s upload', function () {
    $member = cnMember();
    $case = app(ConsultationWorkflow::class)->start($member, ConsultationType::where('kind', 'educational')->first());
    $jpeg = cnJpeg();
    $start = $this->actingAs($member)->postJson("/account/consultations/{$case->reference}/uploads", ['name' => 'a.jpg', 'size' => strlen($jpeg)])->json();
    $part = fn ($bytes) => ['chunk' => UploadedFile::fake()->createWithContent('part', $bytes)];

    $this->post("/account/consultations/{$case->reference}/uploads/{$start['upload']}?index=1", $part($jpeg), ['Accept' => 'application/json'])->assertStatus(422);
    $this->post("/account/consultations/{$case->reference}/uploads/{$start['upload']}?index=0", $part($jpeg.'extra'), ['Accept' => 'application/json'])->assertStatus(422);

    $other = cnMember();
    $otherCase = app(ConsultationWorkflow::class)->start($other, ConsultationType::where('kind', 'educational')->first());
    $this->actingAs($other)->post("/account/consultations/{$otherCase->reference}/uploads/{$start['upload']}?index=0", $part($jpeg), ['Accept' => 'application/json'])->assertStatus(404);
    $this->actingAs($other)->postJson("/account/consultations/{$otherCase->reference}/uploads/../../{$start['upload']}/complete")->assertStatus(404);
});

it('strips image metadata, stores files encrypted and serves them with strict headers', function () {
    $member = cnMember();
    $case = app(ConsultationWorkflow::class)->start($member, ConsultationType::where('kind', 'educational')->first());
    $this->actingAs($member);

    $source = cnJpegWithExif('SECRET-GPS-51.5N');
    expect($source)->toContain('SECRET-GPS-51.5N');
    cnUpload($this, $case, 'fundus.jpg', $source, 200)->assertOk();
    $file = ConsultationFile::firstOrFail();

    $raw = file_get_contents(config('filesystems.disks.consultations.root').'/'.$file->path);
    expect($raw)->not->toContain('JFIF')->not->toContain('SECRET');

    $response = $this->get("/account/consultations/{$case->reference}/files/{$file->id}")->assertOk();
    $body = $response->streamedContent();
    expect($body)->not->toContain('SECRET-GPS')->and(substr($body, 0, 2))->toBe("\xFF\xD8")
        ->and((int) $response->headers->get('Content-Length'))->toBe(strlen($body))->and($file->size)->toBe(strlen($body))
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
    expect($file->displayName())->toBe('fundus.jpg')->and($file->getRawOriginal('name'))->not->toContain('fundus');
});

it('handles a 25 MB document in 1 MB parts with a small memory footprint', function () {
    $member = cnMember();
    $case = app(ConsultationWorkflow::class)->start($member, ConsultationType::where('kind', 'educational')->first());
    $this->actingAs($member);
    $pdf = "%PDF-1.4\n%".str_repeat("0 0 0 RG 1 0 0 1 0 0 cm\n", 1090000)."\n%%EOF\n";
    expect(strlen($pdf))->toBeGreaterThan(25 * 1000 * 1000)->toBeLessThan(26214400);

    $before = memory_get_usage();
    cnUpload($this, $case, 'angiography.pdf', $pdf)->assertOk();
    $file = ConsultationFile::firstOrFail();
    expect($file->size)->toBe(strlen($pdf));

    $out = tempnam(sys_get_temp_dir(), 'cn');
    app(ConsultationVault::class)->decryptToFile($case, config('filesystems.disks.consultations.root').'/'.$file->path, $out);
    expect(hash_file('sha256', $out))->toBe(hash('sha256', $pdf));
    @unlink($out);
    unset($pdf);
    expect(memory_get_usage() - $before)->toBeLessThan(40 * 1048576);
});

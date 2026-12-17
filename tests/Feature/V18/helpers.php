<?php

use App\Models\Consultation;
use App\Models\ConsultationReviewer;
use App\Models\ConsultationType;
use App\Models\Topic;
use App\Models\User;
use App\Services\Consultations\ConsultationVault;
use App\Services\Consultations\ConsultationWorkflow;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

const CN_PASSPHRASE = 'correct horse battery staple';

/** Fresh keyring in a temporary file, consultations switched on. */
function cnSetup(string $mode = 'on'): ConsultationVault
{
    $dir = storage_path('framework/testing/cn-'.bin2hex(random_bytes(4)));
    config(['consultations.key_path' => $dir.'/keys/consultations.key', 'filesystems.disks.consultations.root' => $dir.'/files']);
    app()->forgetInstance(ConsultationVault::class);
    $vault = app(ConsultationVault::class);
    $vault->setup(CN_PASSPHRASE);
    Settings::set('consultations.mode', $mode);
    ConsultationType::ensureDefaults();
    register_shutdown_function(fn () => File::deleteDirectory($dir));

    return $vault;
}

function cnMember(array $attributes = []): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), ...$attributes]);
    $user->assignRole('member');

    return $user;
}

/** A verified reviewer: profile + the respond permission given directly. */
function cnReviewer(array $kinds = ['educational', 'second_opinion'], array $topics = []): User
{
    $user = cnMember();
    $user->givePermissionTo('consultations.respond');
    $profile = ConsultationReviewer::create(['user_id' => $user->id, 'credentials' => 'FRCOphth', 'kinds' => $kinds, 'is_active' => true, 'verified_at' => now()]);
    $profile->topics()->sync($topics);

    return $user->fresh();
}

function cnTopic(): Topic
{
    return Topic::firstOrCreate(['slug' => 'medical-retina'], ['name' => 'Medical retina']);
}

/** A submitted case of the given kind. */
function cnSubmitted(User $member, string $kind = 'educational'): Consultation
{
    $type = ConsultationType::where('kind', $kind)->first();
    $type->update(['is_active' => true]);
    $workflow = app(ConsultationWorkflow::class);
    $case = $workflow->start($member, $type);
    $workflow->saveDraft($case, ['title' => 'Persistent fluid', 'topic_id' => cnTopic()->id, 'submitter_role' => 'clinician', 'summary' => 'VA 6/12, SRF on OCT', 'question' => 'Continue anti-VEGF?']);
    $workflow->submit($case->refresh(), $member, ['not_emergency', 'deidentified', 'service', 'rights']);

    return $case->refresh();
}

function cnJpeg(int $w = 64, int $h = 48): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocate($img, 30, 120, 160));
    ob_start();
    imagejpeg($img, null, 90);

    return (string) ob_get_clean();
}

/** Uploads $bytes through the chunked endpoints as the acting user; returns the complete() response. */
function cnUpload(TestCase $test, Consultation $case, string $name, string $bytes, int $chunk = 1048576): TestResponse
{
    $start = $test->postJson("/account/consultations/{$case->reference}/uploads", ['name' => $name, 'size' => strlen($bytes)]);
    if ($start->status() !== 200) {
        return $start;
    }
    $id = $start->json('upload');
    foreach (str_split($bytes, $chunk) as $i => $piece) {
        $part = UploadedFile::fake()->createWithContent('part', $piece);
        $r = $test->post("/account/consultations/{$case->reference}/uploads/{$id}?index={$i}", ['chunk' => $part], ['Accept' => 'application/json']);
        if ($r->status() !== 200) {
            return $r;
        }
    }

    return $test->postJson("/account/consultations/{$case->reference}/uploads/{$id}/complete", []);
}

/** A JPEG with an EXIF block carrying a recognisable marker (as GPS data or a camera serial would). */
function cnJpegWithExif(string $marker = 'SECRET-GPS-51.5N'): string
{
    $jpeg = cnJpeg(80, 60);
    $payload = "Exif\0\0".'MM'."\0*\0\0\0\x08\0\0".$marker;
    $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

    return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
}

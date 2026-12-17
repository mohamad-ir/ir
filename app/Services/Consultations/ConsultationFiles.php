<?php

namespace App\Services\Consultations;

use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Services\Media\ImageMetadata;
use App\Services\Media\MediaService;
use App\Support\Images;
use App\Support\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Documents of a case: chunked uploads (1 MB requests, so DirectAdmin's default 2 MB upload
 * limit is never a problem), validation, metadata removal, streamed encryption and streamed,
 * authorised delivery. Plain bytes only exist in the private temporary folder while an upload is
 * being checked, and abandoned uploads are removed by the scheduler.
 */
class ConsultationFiles
{
    public const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf',
    ];

    public const TYPE_LABELS = ['jpg' => 'JPEG images', 'png' => 'PNG images', 'webp' => 'WebP images', 'pdf' => 'PDF documents'];

    public function __construct(protected ConsultationVault $vault) {}

    public function root(): string
    {
        $root = config('filesystems.disks.consultations.root');
        if (! is_dir($root)) {
            File::ensureDirectoryExists($root, 0750);
        }
        if (! is_file($root.'/.htaccess')) {
            @file_put_contents($root.'/.htaccess', "Require all denied\n");
        }

        return $root;
    }

    public function maxBytes(): int
    {
        return (int) min(config('consultations.max_file_bytes'), max(1, (int) Settings::get('consultations.max_file_mb', 25)) * 1048576);
    }

    /** Request size the browser should use: 1 MB, or less if this server accepts less. */
    public function chunkBytes(): int
    {
        $limit = min(self::iniBytes('upload_max_filesize'), self::iniBytes('post_max_size'));

        return (int) max(65536, min(config('consultations.chunk_bytes'), $limit - 65536));
    }

    /** @return array<string, string> allowed extension => mime */
    public function allowedTypes(): array
    {
        $chosen = (array) Settings::get('consultations.file_types', ['jpg', 'png', 'webp', 'pdf']);

        return array_filter(self::TYPES, fn ($mime, $ext) => in_array($ext === 'jpeg' ? 'jpg' : $ext, $chosen, true), ARRAY_FILTER_USE_BOTH);
    }

    public function acceptAttribute(): string
    {
        return implode(',', array_map(fn ($e) => '.'.$e, array_keys($this->allowedTypes())));
    }

    /* ---------------- Chunked upload ---------------- */

    public function startUpload(Consultation $c, int $userId, string $name, int $size): array
    {
        $name = $this->cleanName($name);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! isset($this->allowedTypes()[$ext])) {
            $this->fail('This file type is not accepted. Allowed: '.implode(', ', array_unique(array_map(fn ($e) => strtoupper($e === 'jpeg' ? 'jpg' : $e), array_keys($this->allowedTypes())))).'.');
        }
        if ($size < 1 || $size > $this->maxBytes()) {
            $this->fail('Files can be up to '.round($this->maxBytes() / 1048576).' MB.');
        }
        $max = (int) Settings::get('consultations.max_files', 20);
        if ($c->files()->count() >= $max) {
            $this->fail("A case can have up to {$max} documents.");
        }

        $id = bin2hex(random_bytes(16));
        $dir = $this->tmpDir($id);
        File::ensureDirectoryExists($dir, 0700);
        file_put_contents($dir.'/meta.json', json_encode(['user' => $userId, 'case' => $c->id, 'name' => $name, 'size' => $size, 'received' => 0, 'next' => 0, 'at' => time()]));
        touch($dir.'/data');

        return ['upload' => $id, 'chunk' => $this->chunkBytes()];
    }

    public function receiveChunk(Consultation $c, int $userId, string $upload, int $index, string $bytes): int
    {
        [$dir, $meta] = $this->openUpload($c, $userId, $upload);
        if ($index !== $meta['next']) {
            $this->fail('Upload parts arrived out of order. Please try again.');
        }
        if (strlen($bytes) === 0 || strlen($bytes) > $this->chunkBytes() + 1024 || $meta['size'] < $meta['received'] + strlen($bytes)) {
            $this->fail('The upload is larger than announced.');
        }
        file_put_contents($dir.'/data', $bytes, FILE_APPEND | LOCK_EX);
        $meta['received'] += strlen($bytes);
        $meta['next']++;
        file_put_contents($dir.'/meta.json', json_encode($meta));

        return $meta['received'];
    }

    /** Validates the assembled file, removes metadata, encrypts it and records it as pending. */
    public function completeUpload(Consultation $c, int $userId, string $upload, array $details = []): ConsultationFile
    {
        [$dir, $meta] = $this->openUpload($c, $userId, $upload);
        $path = $dir.'/data';
        try {
            if ($meta['received'] !== $meta['size'] || filesize($path) !== $meta['size']) {
                $this->fail('The upload is incomplete. Please try again.');
            }
            $max = (int) Settings::get('consultations.max_files', 20);
            if ($c->files()->count() >= $max) { // checked again: several uploads may have started together
                $this->fail("A case can have up to {$max} documents.");
            }
            $info = $this->inspect($path, $meta['name']);
            clearstatcache(true, $path); // metadata removal rewrote the file: its size changed

            $file = new ConsultationFile([
                'consultation_id' => $c->id, 'user_id' => $userId, 'state' => 'pending',
                'mime' => $info['mime'], 'extension' => $info['ext'], 'size' => filesize($path), 'sha256' => hash_file('sha256', $path),
                'width' => $info['width'], 'height' => $info['height'],
                'modality_id' => $details['modality_id'] ?? null, 'eye' => $details['eye'] ?? null, 'taken_on' => $details['taken_on'] ?? null,
            ]);
            $file->setRelation('consultation', $c);
            $file->setDisplayName($meta['name']);
            $file->path = $c->id.'/'.Str::uuid().'.bin';
            $this->vault->encryptFile($c, $path, $this->root().'/'.$file->path);
            $file->save();

            if ($file->isImage()) {
                $this->makePreview($file, $path);
            }
        } finally {
            File::deleteDirectory($dir);
        }

        return $file;
    }

    public function cancelUpload(Consultation $c, int $userId, string $upload): void
    {
        [$dir] = $this->openUpload($c, $userId, $upload);
        File::deleteDirectory($dir);
    }

    /** Removes uploads abandoned for more than two hours. */
    public function pruneTemporary(): int
    {
        $removed = 0;
        foreach (glob($this->root().'/tmp/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (! is_file($dir.'/meta.json') || filemtime($dir.'/meta.json') < time() - 7200) {
                File::deleteDirectory($dir);
                $removed++;
            }
        }

        return $removed;
    }

    /* ---------------- Validation ---------------- */

    /** @return array{mime: string, ext: string, width: ?int, height: ?int} */
    public function inspect(string $path, string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $allowed = $this->allowedTypes();
        if (! isset($allowed[$ext]) || $allowed[$ext] !== $mime) {
            $this->fail('The file content does not match its type ('.strtoupper($ext).'). Please export it again as '.strtoupper($ext).'.');
        }

        $width = $height = null;
        if (str_starts_with($mime, 'image/')) {
            $size = @getimagesize($path);
            $expected = ['image/jpeg' => IMAGETYPE_JPEG, 'image/png' => IMAGETYPE_PNG, 'image/webp' => IMAGETYPE_WEBP][$mime];
            if (! $size || $size[2] !== $expected || $size[0] < 1 || $size[1] < 1) {
                $this->fail('This image could not be read.');
            }
            if ($size[0] * $size[1] > MediaService::MAX_IMAGE_PIXELS) {
                $this->fail('This image is too large ('.$size[0].'×'.$size[1].'). Please use one below 40 megapixels.');
            }
            [$width, $height] = $size;
            $this->removeImageMetadata($path, $mime);
        } else {
            $this->checkPdf($path);
        }
        $this->scanForMalware($path);

        return ['mime' => $mime, 'ext' => $ext, 'width' => $width, 'height' => $height];
    }

    /** EXIF/GPS/XMP/comments are removed without touching the pixels; a rotated phone photo is re-encoded upright. */
    protected function removeImageMetadata(string $path, string $mime): void
    {
        $this->raiseMemoryLimit();
        try {
            if ($mime === 'image/jpeg' && ImageMetadata::jpegOrientation((string) file_get_contents($path, false, null, 0, 131072)) !== 1) {
                file_put_contents($path, (string) Images::manager(false)->read($path)->toJpeg(95));
            }
            if (! ImageMetadata::stripFile($path, $mime)) {
                $this->fail('This image could not be checked for hidden personal data. Please export it again as JPEG or PNG.');
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('Consultation image could not be processed', ['error' => $e->getMessage()]);
            $this->fail('This image could not be processed. Please export it again as JPEG or PNG.');
        }
    }

    /** Only plain documents: no scripts, launch actions, embedded files, forms with scripts or encryption. */
    public function checkPdf(string $path): void
    {
        $in = fopen($path, 'rb');
        $head = fread($in, 1024);
        if (! str_contains($head, '%PDF-')) {
            fclose($in);
            $this->fail('This is not a valid PDF document.');
        }
        fseek($in, 0);
        $carry = '';
        $danger = '#/(JavaScript|JS|Launch|EmbeddedFile|EmbeddedFiles|RichMedia|XFA|Encrypt|SubmitForm|ImportData|GoToE)(?![A-Za-z])#';
        while (! feof($in)) {
            $block = $carry.fread($in, ConsultationVault::CHUNK);
            if (preg_match($danger, $block) || $this->hasEscapedDangerousName($block)) {
                fclose($in);
                $this->fail('This PDF contains scripts, attachments or encryption and cannot be accepted. Please print it to a new PDF and try again.');
            }
            $carry = substr($block, -64);
        }
        fclose($in);
    }

    /** Names written with #xx escapes (/J#61vaScript) are decoded and checked too. */
    protected function hasEscapedDangerousName(string $block): bool
    {
        if (! preg_match_all('#/([A-Za-z0-9]*\#[0-9A-Fa-f]{2}[A-Za-z0-9\#]*)#', $block, $m)) {
            return false;
        }
        foreach ($m[1] as $name) {
            $decoded = preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn ($h) => chr(hexdec($h[1])), $name);
            if (preg_match('#^(JavaScript|JS|Launch|EmbeddedFiles?|RichMedia|XFA|Encrypt|SubmitForm|ImportData|GoToE)$#', $decoded)) {
                return true;
            }
        }

        return false;
    }

    /** ClamAV when the server has it (rare on shared hosting); otherwise the structural checks above apply. */
    protected function scanForMalware(string $path): void
    {
        $binary = self::clamavBinary();
        if (! $binary || ! Settings::get('consultations.clamav', true)) {
            return;
        }
        $process = @proc_open([$binary, '--no-summary', '--stdout', $path], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return;
        }
        stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) === 1) {
            Log::warning('Consultation upload rejected by the virus scanner');
            $this->fail('This file was rejected by the virus scanner.');
        }
    }

    public static function clamavBinary(): ?string
    {
        if (! function_exists('proc_open') || in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
            return null;
        }
        foreach (['/usr/bin/clamdscan', '/usr/local/bin/clamdscan', '/usr/bin/clamscan', '/usr/local/bin/clamscan'] as $candidate) {
            if (@is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /* ---------------- Previews and delivery ---------------- */

    /** A small encrypted WebP for document grids. Failure is harmless: the grid shows an icon. */
    public function makePreview(ConsultationFile $file, ?string $plainPath = null): void
    {
        $c = $file->consultation;
        $tmp = $thumb = null;
        try {
            $this->raiseMemoryLimit();
            if (! $plainPath) {
                $tmp = $plainPath = tempnam(sys_get_temp_dir(), 'cnp');
                $this->vault->decryptToFile($c, $this->root().'/'.$file->path, $plainPath);
            }
            $thumb = tempnam(sys_get_temp_dir(), 'cnt');
            file_put_contents($thumb, (string) Images::manager(false)->read($plainPath)->scaleDown(480, 480)->toWebp(80));
            $target = preg_replace('/\.bin$/', '.thumb', $file->path);
            $this->vault->encryptFile($c, $thumb, $this->root().'/'.$target);
            $file->forceFill(['preview_path' => $target])->saveQuietly();
        } catch (Throwable $e) {
            Log::info('Consultation preview not created', ['file' => $file->id, 'error' => $e->getMessage()]);
        } finally {
            foreach (array_filter([$tmp, $thumb]) as $plain) {
                @unlink($plain); // never leave decrypted images in the temp folder
            }
        }
    }

    /** Streams the decrypted file. Never cached, never sniffed, PDFs open sandboxed or download. */
    public function respond(ConsultationFile $file, bool $preview = false, bool $download = false): StreamedResponse
    {
        $c = $file->consultation;
        $stored = $preview && $file->preview_path ? $file->preview_path : $file->path;
        $absolute = $this->root().'/'.$stored;
        abort_unless(is_file($absolute), 404);
        $isPreview = $stored !== $file->path;
        $mime = $isPreview ? 'image/webp' : $file->mime;
        $name = $isPreview ? 'preview.webp' : Str::ascii($file->displayName());
        $inline = ! $download && ($file->isImage() || $isPreview);

        @set_time_limit(0);
        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.str_replace(['"', '\\', "\r", "\n"], '', $name ?: 'document').'"',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ];
        if (! $isPreview) {
            $headers['Content-Length'] = (string) $file->size;
        }

        return new StreamedResponse(function () use ($c, $absolute) {
            // Drop output buffers so a large file streams in 1 MB pieces instead of piling up in memory
            // (not in tests, where the runner captures the output in its own buffers).
            while (! app()->runningUnitTests() && ob_get_level() > 0) {
                ob_end_clean();
            }
            $this->vault->decryptFile($c, $absolute, function (string $plain) {
                echo $plain;
                flush();
            });
        }, 200, $headers);
    }

    public function delete(ConsultationFile $file): void
    {
        foreach (array_filter([$file->path, $file->preview_path]) as $p) {
            @unlink($this->root().'/'.$p);
        }
        $file->delete();
    }

    /** Removes every stored file of a case (purge). */
    public function deleteAllFor(Consultation $c): void
    {
        File::deleteDirectory($this->root().'/'.$c->id);
        $c->files()->delete();
    }

    /* ---------------- Helpers ---------------- */

    protected function tmpDir(string $id): string
    {
        return $this->root().'/tmp/'.$id;
    }

    protected function openUpload(Consultation $c, int $userId, string $upload): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $upload)) {
            abort(404);
        }
        $dir = $this->tmpDir($upload);
        $meta = is_file($dir.'/meta.json') ? json_decode(file_get_contents($dir.'/meta.json'), true) : null;
        if (! $meta || $meta['user'] !== $userId || $meta['case'] !== $c->id) {
            abort(404);
        }

        return [$dir, $meta];
    }

    protected function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', basename(str_replace('\\', '/', $name))));

        return mb_substr($name !== '' ? $name : 'document', -120);
    }

    protected function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    protected function raiseMemoryLimit(): void
    {
        if (self::iniBytes('memory_limit') < 512 * 1048576 && ini_get('memory_limit') !== '-1') {
            @ini_set('memory_limit', '512M');
        }
    }

    public static function iniBytes(string $key): int
    {
        $value = trim((string) ini_get($key));
        if ($value === '' || $value === '-1' || $value === '0') {
            return PHP_INT_MAX;
        }

        return (int) $value * match (strtoupper(substr($value, -1))) {
            'G' => 1024 ** 3, 'M' => 1024 ** 2, 'K' => 1024, default => 1,
        };
    }
}

<?php

namespace App\Services\Consultations;

use App\Models\ActivityLog;
use App\Models\Consultation;
use App\Support\Settings;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Encryption of medical case data with its own keyring, separate from APP_KEY.
 *
 * - Every case has a random 256-bit data key. Clinical text, messages, file names and files are
 *   encrypted with it (XChaCha20-Poly1305); the data key is stored "wrapped" by the active master key.
 * - Master keys live in a key file outside the web root (never in the database or in backups).
 * - A recovery copy of the keyring, sealed with a passphrase only the super administrator knows
 *   (Argon2id), is kept in the settings — and therefore in every backup — and can be downloaded.
 *   A stolen backup reveals nothing without the passphrase; a restored backup opens with it.
 * - Rotation adds a new master key and re-wraps the small data keys in the background; files are
 *   never rewritten, so it is fast on shared hosting.
 * - Files are encrypted and decrypted as a stream in 1 MB chunks, so memory use stays constant
 *   (about 6 MB) whatever the file size.
 */
class ConsultationVault
{
    public const CHUNK = 1048576;

    protected const SEALED = 'consultations.sealed_keyring';

    protected ?array $keyring = null;

    /** @var array<string, string> data keys by case reference (this request only) */
    protected array $dataKeys = [];

    public static function supported(): bool
    {
        return function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push') && function_exists('sodium_crypto_pwhash');
    }

    public function keyPath(): string
    {
        return config('consultations.key_path') ?: storage_path('app/keys/consultations.key');
    }

    /** "ready" (key file present), "locked" (recovery copy exists, key file missing) or "missing" (not set up). */
    public function status(): string
    {
        if ($this->loadKeyring() !== null) {
            return 'ready';
        }

        return Settings::get(self::SEALED) ? 'locked' : 'missing';
    }

    public function isReady(): bool
    {
        return self::supported() && $this->status() === 'ready';
    }

    /** Ids of the master keys in the key file and which one encrypts new data. */
    public function summary(): array
    {
        $ring = $this->loadKeyring();
        $sealed = Settings::get(self::SEALED);

        return [
            'active' => $ring['active'] ?? null,
            'keys' => array_keys($ring['keys'] ?? []),
            'sealed_at' => $sealed['sealed_at'] ?? null,
            'sealed_keys' => $sealed['key_ids'] ?? [],
            'pending_rewrap' => $ring ? Consultation::withTrashed()->whereNotNull('wrapped_key')->where('wrapped_key', 'not like', $ring['active'].':%')->count() : 0,
        ];
    }

    public function setup(string $passphrase): void
    {
        $this->assertSupported();
        if ($this->status() !== 'missing') {
            throw new RuntimeException('The consultation keyring already exists.');
        }
        $this->assertPassphrase($passphrase);
        $ring = ['active' => 'k1', 'keys' => ['k1' => sodium_crypto_secretbox_keygen()]];
        $this->writeKeyFile($ring);
        $this->seal($ring, $passphrase);
        ActivityLog::record('consultation.keys', 'Consultation encryption keys created');
    }

    /** Restores the key file from the sealed recovery copy (after moving server or restoring a backup). */
    public function unlock(string $passphrase): void
    {
        $this->assertSupported();
        $ring = $this->merge($this->unseal($passphrase), $this->loadKeyring());
        $this->writeKeyFile($ring);
        $this->seal($ring, $passphrase); // the recovery copy never lags behind the key file
        ActivityLog::record('consultation.keys', 'Consultation keys restored from the recovery copy');
    }

    /**
     * Imports a downloaded recovery kit. Keys are only ever added: a kit made before a rotation must not
     * replace a newer recovery copy, or cases using the newer key could never be opened again.
     */
    public function importRecoveryKit(string $json, string $passphrase): void
    {
        $this->assertSupported();
        $sealed = json_decode($json, true);
        if (! is_array($sealed) || ($sealed['format'] ?? null) !== 'oct-consultation-keyring') {
            throw new RuntimeException('This file is not an OCT Academy recovery kit.');
        }
        $ring = $this->unsealWith($sealed, $passphrase);

        if ($existing = Settings::get(self::SEALED)) {
            try {
                $ring = $this->merge($ring, $this->unsealWith($existing, $passphrase));
            } catch (RuntimeException) {
                $missing = array_diff((array) ($existing['key_ids'] ?? []), array_keys($ring['keys']));
                if ($missing) {
                    throw new RuntimeException('This recovery kit is older than the recovery copy on this site. Use “Restore keys” with the current passphrase, or import the latest recovery kit.');
                }
            }
        }
        $ring = $this->merge($ring, $this->loadKeyring());
        $this->writeKeyFile($ring);
        $this->seal($ring, $passphrase);
        ActivityLog::record('consultation.keys', 'Consultation keys restored from a recovery kit');
    }

    /** Union of keyrings; the newest key (highest number) encrypts new data. */
    protected function merge(array $ring, ?array ...$others): array
    {
        foreach (array_filter($others) as $other) {
            $ring['keys'] = $ring['keys'] + $other['keys'];
        }
        $ids = array_keys($ring['keys']);
        usort($ids, fn ($a, $b) => (int) substr($b, 1) <=> (int) substr($a, 1));
        $ring['active'] = $ids[0];

        return $ring;
    }

    /** Adds a new master key for new data; existing data keys are re-wrapped by the scheduler. */
    public function rotate(string $passphrase): string
    {
        $ring = $this->requireKeyring();
        $this->unseal($passphrase); // proves the passphrase before anything changes
        $id = 'k'.(max(array_map(fn ($k) => (int) substr($k, 1), array_keys($ring['keys']))) + 1);
        $ring['keys'][$id] = sodium_crypto_secretbox_keygen();
        $ring['active'] = $id;
        $this->writeKeyFile($ring);
        $this->seal($ring, $passphrase);
        ActivityLog::record('consultation.keys', "Consultation master key rotated (new key {$id})");

        return $id;
    }

    /** Re-seals the recovery copy with a new passphrase (needs the key file). */
    public function changePassphrase(string $newPassphrase): void
    {
        $this->assertPassphrase($newPassphrase);
        $this->seal($this->requireKeyring(), $newPassphrase);
        ActivityLog::record('consultation.keys', 'Consultation recovery passphrase changed');
    }

    /** Removes old master keys no case uses any more. */
    public function removeRetiredKeys(string $passphrase): int
    {
        $ring = $this->requireKeyring();
        $this->unseal($passphrase);
        $removed = 0;
        foreach (array_keys($ring['keys']) as $id) {
            if ($id !== $ring['active'] && ! Consultation::withTrashed()->where('wrapped_key', 'like', $id.':%')->exists()) {
                unset($ring['keys'][$id]);
                $removed++;
            }
        }
        if ($removed) {
            $this->writeKeyFile($ring);
            $this->seal($ring, $passphrase);
            ActivityLog::record('consultation.keys', "Retired consultation keys removed ({$removed})");
        }

        return $removed;
    }

    public function recoveryKit(): string
    {
        $sealed = Settings::get(self::SEALED) ?: throw new RuntimeException('No recovery copy exists yet.');

        return json_encode($sealed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /** Re-wraps data keys made with an older master key. Returns how many were done. */
    public function rewrapBatch(int $limit = 200): int
    {
        $ring = $this->loadKeyring();
        if (! $ring) {
            return 0;
        }
        $done = 0;
        Consultation::withTrashed()->whereNotNull('wrapped_key')->where('wrapped_key', 'not like', $ring['active'].':%')
            ->limit($limit)->get(['id', 'reference', 'wrapped_key'])
            ->each(function (Consultation $c) use (&$done) {
                $dek = $this->unwrap($c->reference, $c->wrapped_key);
                Consultation::withTrashed()->whereKey($c->id)->update(['wrapped_key' => $this->wrap($c->reference, $dek)]);
                $done++;
            });

        return $done;
    }

    /* ---------------- Data keys ---------------- */

    /** The case's data key; creates it (unsaved) the first time. */
    public function dataKey(Consultation $c): string
    {
        $ref = $c->reference ?: throw new RuntimeException('The case has no reference yet.');
        if (isset($this->dataKeys[$ref])) {
            return $this->dataKeys[$ref];
        }
        if ($c->wrapped_key) {
            return $this->dataKeys[$ref] = $this->unwrap($ref, $c->wrapped_key);
        }
        $dek = sodium_crypto_aead_xchacha20poly1305_ietf_keygen();
        $wrapped = $this->wrap($ref, $dek);
        if ($c->exists) {
            // Only the first request may set the key; a parallel request that lost the race uses the stored one.
            if (Consultation::withTrashed()->whereKey($c->id)->whereNull('wrapped_key')->update(['wrapped_key' => $wrapped]) === 0) {
                $stored = Consultation::withTrashed()->whereKey($c->id)->value('wrapped_key')
                    ?: throw new RuntimeException('The case key is no longer available.');
                $c->wrapped_key = $stored;

                return $this->dataKeys[$ref] = $this->unwrap($ref, $stored);
            }
        }
        $c->wrapped_key = $wrapped;

        return $this->dataKeys[$ref] = $dek;
    }

    /** Crypto-shredding: once the wrapped key is gone the case data cannot be decrypted any more. */
    public function forget(Consultation $c): void
    {
        unset($this->dataKeys[$c->reference]);
    }

    public function encryptText(Consultation $c, string $plain, string $context): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return 'v1:'.base64_encode($nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $c->reference.'|'.$context, $nonce, $this->dataKey($c)));
    }

    public function decryptText(Consultation $c, string $stored, string $context): string
    {
        if (! str_starts_with($stored, 'v1:')) {
            throw new RuntimeException('Unknown ciphertext format.');
        }
        $raw = base64_decode(substr($stored, 3), true);
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $plain = $raw === false ? false : sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $n), $c->reference.'|'.$context, substr($raw, 0, $n), $this->dataKey($c));
        if ($plain === false) {
            throw new RuntimeException('The case data could not be decrypted.');
        }

        return $plain;
    }

    /* ---------------- Files (streamed) ---------------- */

    /** Encrypts a plain file into the private disk. Returns the stored size in bytes. */
    public function encryptFile(Consultation $c, string $source, string $absoluteTarget): int
    {
        File::ensureDirectoryExists(dirname($absoluteTarget), 0750);
        $in = fopen($source, 'rb');
        $tmp = $absoluteTarget.'.part';
        $out = fopen($tmp, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('The file could not be stored.');
        }
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->streamKey($c));
        fwrite($out, $header);
        $size = filesize($source);
        $read = 0;
        do {
            $chunk = fread($in, self::CHUNK);
            $read += strlen($chunk);
            $tag = $read >= $size ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag));
        } while ($read < $size);
        fclose($in);
        fclose($out);
        rename($tmp, $absoluteTarget);
        @chmod($absoluteTarget, 0640);

        return filesize($absoluteTarget);
    }

    /**
     * Decrypts a stored file chunk by chunk into $write (for example echo + flush for a download).
     * Throws when the file was altered or truncated.
     */
    public function decryptFile(Consultation $c, string $absolutePath, callable $write): void
    {
        $in = fopen($absolutePath, 'rb') ?: throw new RuntimeException('The file is missing.');
        $header = fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $this->streamKey($c));
        $final = false;
        while (! $final && ! feof($in)) {
            $block = fread($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
            if ($block === '' || $block === false) {
                break;
            }
            $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $block);
            if ($result === false) {
                fclose($in);
                throw new RuntimeException('The stored file failed its integrity check.');
            }
            [$plain, $tag] = $result;
            $write($plain);
            $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }
        fclose($in);
        if (! $final) {
            throw new RuntimeException('The stored file is incomplete.');
        }
    }

    public function decryptToFile(Consultation $c, string $absolutePath, string $target): void
    {
        $out = fopen($target, 'wb');
        try {
            $this->decryptFile($c, $absolutePath, fn ($plain) => fwrite($out, $plain));
        } finally {
            fclose($out);
        }
    }

    /** Separate key for file streams, derived from the data key. */
    protected function streamKey(Consultation $c): string
    {
        return sodium_crypto_generichash('file-stream|'.$c->reference, $this->dataKey($c), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
    }

    /* ---------------- Master keys ---------------- */

    protected function wrap(string $reference, string $dek): string
    {
        $ring = $this->requireKeyring();
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return $ring['active'].':'.base64_encode($nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($dek, 'dek|'.$reference, $nonce, $ring['keys'][$ring['active']]));
    }

    protected function unwrap(string $reference, string $wrapped): string
    {
        $ring = $this->requireKeyring();
        [$id, $payload] = array_pad(explode(':', $wrapped, 2), 2, '');
        $key = $ring['keys'][$id] ?? throw new RuntimeException("Master key {$id} is not available. Unlock the keyring with the recovery passphrase.");
        $raw = base64_decode($payload, true);
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $dek = $raw === false ? false : sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, $n), 'dek|'.$reference, substr($raw, 0, $n), $key);

        return $dek === false ? throw new RuntimeException('The case key could not be unwrapped.') : $dek;
    }

    protected function requireKeyring(): array
    {
        return $this->loadKeyring() ?? throw new RuntimeException('Medical case encryption is not available: the key file is missing. A super administrator can unlock it under Consultations › Encryption keys.');
    }

    protected function loadKeyring(): ?array
    {
        if ($this->keyring !== null) {
            return $this->keyring;
        }
        $path = $this->keyPath();
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($path), true);
        if (! is_array($data) || ! isset($data['active'], $data['keys'][$data['active']])) {
            return null;
        }

        return $this->keyring = ['active' => $data['active'], 'keys' => array_map(fn ($k) => base64_decode($k, true), $data['keys'])];
    }

    protected function writeKeyFile(array $ring): void
    {
        $path = $this->keyPath();
        File::ensureDirectoryExists(dirname($path), 0700);
        if (! is_file(dirname($path).'/.htaccess')) {
            @file_put_contents(dirname($path).'/.htaccess', "Require all denied\n");
        }
        $json = json_encode(['format' => 'oct-consultation-keys', 'active' => $ring['active'], 'keys' => array_map('base64_encode', $ring['keys'])], JSON_PRETTY_PRINT);
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new RuntimeException('The key file could not be written. Check that storage/app is writable.');
        }
        @chmod($tmp, 0600);
        rename($tmp, $path);
        $this->keyring = $ring;
        $this->dataKeys = [];
    }

    protected function seal(array $ring, string $passphrase): void
    {
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $ops = SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE;
        $mem = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE; // 64 MB: fits shared hosting
        $key = sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $passphrase, $salt, $ops, $mem, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = json_encode(['active' => $ring['active'], 'keys' => array_map('base64_encode', $ring['keys'])]);
        Settings::set(self::SEALED, [
            'format' => 'oct-consultation-keyring', 'version' => 1, 'site' => config('app.url'),
            'ops' => $ops, 'mem' => $mem, 'salt' => base64_encode($salt), 'nonce' => base64_encode($nonce),
            'box' => base64_encode(sodium_crypto_secretbox($plain, $nonce, $key)),
            'key_ids' => array_keys($ring['keys']), 'sealed_at' => now()->toIso8601String(),
        ]);
    }

    protected function unseal(string $passphrase): array
    {
        $sealed = Settings::get(self::SEALED) ?: throw new RuntimeException('No recovery copy of the keys exists.');

        return $this->unsealWith($sealed, $passphrase);
    }

    protected function unsealWith(array $sealed, string $passphrase): array
    {
        $key = sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $passphrase, base64_decode($sealed['salt']), (int) $sealed['ops'], (int) $sealed['mem'], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        $plain = sodium_crypto_secretbox_open(base64_decode($sealed['box']), base64_decode($sealed['nonce']), $key);
        $data = $plain === false ? null : json_decode($plain, true);
        if (! is_array($data) || ! isset($data['active'], $data['keys'])) {
            throw new RuntimeException('The recovery passphrase is not correct.');
        }

        return ['active' => $data['active'], 'keys' => array_map(fn ($k) => base64_decode($k, true), $data['keys'])];
    }

    protected function assertPassphrase(string $passphrase): void
    {
        if (mb_strlen($passphrase) < 12) {
            throw new RuntimeException('Use a recovery passphrase of at least 12 characters.');
        }
    }

    protected function assertSupported(): void
    {
        if (! self::supported()) {
            throw new RuntimeException('The PHP sodium extension is required (DirectAdmin › PHP settings).');
        }
    }

    /** For tests: forget what this instance has loaded. */
    public function reset(): void
    {
        $this->keyring = null;
        $this->dataKeys = [];
    }
}

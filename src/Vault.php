<?php

declare(strict_types=1);

namespace Laravel\Vault;

use Laravel\Vault\Keys\Keyring;
use RuntimeException;

final class Vault
{
    private const int FORMAT_VERSION = 1;

    private readonly string $path;

    private ?string $key = null;

    public function __construct(
        string $path,
        private readonly Keyring $keys,
    ) {
        $this->path = rtrim($path, '/');

        $this->ensureDirectory();
    }

    /**
     * @return list<Secret>
     */
    public function all(): array
    {
        $secrets = $this->load();

        usort($secrets, static fn (Secret $a, Secret $b): int => strcmp($a->name, $b->name));

        return $secrets;
    }

    public function get(string $name): ?Secret
    {
        foreach ($this->load() as $secret) {
            if ($secret->name === $name) {
                return $secret;
            }
        }

        return null;
    }

    public function has(string $name): bool
    {
        return $this->get($name) instanceof Secret;
    }

    /**
     * @param  list<string>  $allowedHosts
     */
    public function put(string $name, string $value, array $allowedHosts): Secret
    {
        if ($name === '') {
            throw new RuntimeException('The secret name cannot be empty.');
        }

        if ($value === '') {
            throw new RuntimeException(sprintf('The secret value for %s cannot be empty.', $name));
        }

        if ($allowedHosts === []) {
            throw new RuntimeException('At least one allowed host is required.');
        }

        $existing = $this->load();
        $now = $this->now();
        $createdAt = $now;

        foreach ($existing as $secret) {
            if ($secret->name === $name) {
                $createdAt = $secret->createdAt;

                break;
            }
        }

        $secret = new Secret(
            name: $name,
            ciphertext: $this->encrypt($value),
            allowedHosts: $allowedHosts,
            fingerprint: 'sha256:'.hash('sha256', $value),
            createdAt: $createdAt,
            updatedAt: $now,
        );

        $this->save([
            ...array_values(array_filter($existing, static fn (Secret $s): bool => $s->name !== $name)),
            $secret,
        ]);

        return $secret;
    }

    public function forget(string $name): bool
    {
        $existing = $this->load();
        $remaining = array_values(array_filter($existing, static fn (Secret $s): bool => $s->name !== $name));

        if (count($remaining) === count($existing)) {
            return false;
        }

        $this->save($remaining);

        return true;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return list<Secret>
     */
    private function load(): array
    {
        $file = $this->storagePath();

        if (! is_file($file)) {
            return [];
        }

        $raw = file_get_contents($file);

        if ($raw === false || $raw === '') {
            return [];
        }

        $envelope = json_decode($raw, true);

        if (! is_array($envelope) || ! isset($envelope['nonce'], $envelope['ciphertext'])
            || ! is_string($envelope['nonce']) || ! is_string($envelope['ciphertext'])) {
            throw new RuntimeException('The vault file is malformed.');
        }

        $nonce = base64_decode($envelope['nonce'], true);
        $ciphertext = base64_decode($envelope['ciphertext'], true);

        if ($nonce === false || $ciphertext === false) {
            throw new RuntimeException('The vault file contains invalid base64 data.');
        }

        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->key());

        if ($plaintext === false) {
            throw new RuntimeException('Unable to decrypt the vault file.');
        }

        $data = json_decode($plaintext, true);

        if (! is_array($data) || ! isset($data['secrets']) || ! is_array($data['secrets'])) {
            throw new RuntimeException('The vault payload is malformed.');
        }

        $secrets = [];

        foreach ($data['secrets'] as $raw) {
            if (is_array($raw)) {
                /** @var array<string, mixed> $raw */
                $secrets[] = Secret::fromArray($raw);
            }
        }

        return $secrets;
    }

    /**
     * @param  list<Secret>  $secrets
     */
    private function save(array $secrets): void
    {
        $payload = json_encode([
            'version' => self::FORMAT_VERSION,
            'secrets' => array_map(static fn (Secret $s): array => $s->toArray(), $secrets),
        ], JSON_THROW_ON_ERROR);

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $envelope = json_encode([
            'version' => self::FORMAT_VERSION,
            'nonce' => base64_encode($nonce),
            'ciphertext' => base64_encode(sodium_crypto_secretbox($payload, $nonce, $this->key())),
        ], JSON_THROW_ON_ERROR);

        $this->atomicallyWrite($this->storagePath(), $envelope);
    }

    private function atomicallyWrite(string $path, string $contents): void
    {
        $tmp = $path.'.tmp';

        if (file_put_contents($tmp, $contents) === false) {
            throw new RuntimeException(sprintf('Unable to write vault file at %s.', $tmp));
        }

        chmod($tmp, 0600);

        if (! rename($tmp, $path)) {
            @unlink($tmp);

            throw new RuntimeException(sprintf('Unable to replace vault file at %s.', $path));
        }

        chmod($path, 0600);
    }

    private function encrypt(string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($value, $nonce, $this->key());

        return base64_encode($nonce).':'.base64_encode($ciphertext);
    }

    private function key(): string
    {
        if ($this->key !== null) {
            return $this->key;
        }

        if (! function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('libsodium is required to use the vault.');
        }

        $encoded = $this->keys->read() ?? $this->generateKey();
        $decoded = base64_decode(trim($encoded), true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('The vault key format is invalid.');
        }

        return $this->key = $decoded;
    }

    private function generateKey(): string
    {
        $key = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));

        $this->keys->write($key);

        return $key;
    }

    private function storagePath(): string
    {
        return $this->path.'/secrets.vault';
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->path)) {
            return;
        }

        if (! mkdir($this->path, 0700, true) && ! is_dir($this->path)) {
            throw new RuntimeException(sprintf('Unable to create the vault directory at %s.', $this->path));
        }
    }

    private function now(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }
}

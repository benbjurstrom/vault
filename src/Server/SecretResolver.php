<?php

declare(strict_types=1);

namespace Laravel\Vault\Server;

use Laravel\Vault\Keys\Keyring;
use Laravel\Vault\Secret;
use Laravel\Vault\Support\Host;
use Laravel\Vault\Vault;
use RuntimeException;

/**
 * @internal
 */
final class SecretResolver
{
    private ?string $key = null;

    public function __construct(
        private readonly Vault $vault,
        private readonly Keyring $keys,
    ) {}

    public function resolve(string $name, string $host): string
    {
        $secret = $this->vault->get($name);

        if (! $secret instanceof Secret) {
            throw new RuntimeException(sprintf(
                'The request contained vault:%s, but no secret exists for that name.',
                $name,
            ));
        }

        if (! Host::allowed($host, $secret->allowedHosts)) {
            throw new RuntimeException(sprintf(
                'The request contained vault:%s, but %s is not an allowed host for that secret.',
                $name,
                $host,
            ));
        }

        return $this->decrypt($secret);
    }

    private function decrypt(Secret $secret): string
    {
        [$nonce, $ciphertext] = $this->decode($secret->ciphertext, $secret->name);

        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->key());

        if ($plaintext === false) {
            throw new RuntimeException(sprintf('Unable to decrypt the vault entry for %s.', $secret->name));
        }

        return $plaintext;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function decode(string $ciphertext, string $name): array
    {
        $parts = explode(':', $ciphertext, 2);

        if (count($parts) !== 2) {
            throw new RuntimeException(sprintf('The stored ciphertext for %s is malformed.', $name));
        }

        $nonce = base64_decode($parts[0], true);
        $value = base64_decode($parts[1], true);

        if ($nonce === false || $value === false) {
            throw new RuntimeException(sprintf('The stored ciphertext for %s is malformed.', $name));
        }

        return [$nonce, $value];
    }

    private function key(): string
    {
        if ($this->key !== null) {
            return $this->key;
        }

        if (! function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('libsodium is required to use the vault.');
        }

        $encoded = $this->keys->read();

        if ($encoded === null) {
            throw new RuntimeException('No vault key is available to decrypt secrets.');
        }

        $decoded = base64_decode(trim($encoded), true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('The vault key format is invalid.');
        }

        return $this->key = $decoded;
    }
}

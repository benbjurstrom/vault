<?php

declare(strict_types=1);

namespace Laravel\Vault\Keys;

use RuntimeException;
use Throwable;

final readonly class Keyring
{
    /**
     * @param  list<Store>  $stores
     */
    public function __construct(private array $stores) {}

    /**
     * Build the default keyring: macOS Keychain, then environment, then file.
     */
    public static function default(string $path, string $keyPath, string $keychainService): self
    {
        $stores = [];

        if (PHP_OS_FAMILY === 'Darwin') {
            $stores[] = new KeychainStore($keychainService, self::account($path));
        }

        $stores[] = new EnvironmentStore;
        $stores[] = new FileStore($keyPath);

        return new self($stores);
    }

    public function read(): ?string
    {
        foreach ($this->stores as $store) {
            $key = $store->read();

            if ($key !== null) {
                return $key;
            }
        }

        return null;
    }

    public function write(string $key): string
    {
        $lastException = null;

        foreach ($this->stores as $store) {
            try {
                if ($store->write($key)) {
                    return $store->name();
                }
            } catch (Throwable $e) {
                $lastException = $e;
            }
        }

        throw new RuntimeException('No writable vault key store is available.', previous: $lastException);
    }

    public function forget(): void
    {
        foreach ($this->stores as $store) {
            $store->forget();
        }
    }

    /**
     * @return list<Store>
     */
    public function stores(): array
    {
        return $this->stores;
    }

    private static function account(string $path): string
    {
        $resolved = realpath($path);

        return $resolved !== false ? $resolved : $path;
    }
}

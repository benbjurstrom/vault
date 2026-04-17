<?php

declare(strict_types=1);

use Laravel\Vault\Keys\EnvironmentStore;
use Laravel\Vault\Keys\FileStore;
use Laravel\Vault\Keys\Keyring;
use Laravel\Vault\Keys\Store;

it('reads from the first store that has a key', function (): void {
    $keyring = new Keyring([
        new class implements Store
        {
            public function name(): string
            {
                return 'first';
            }

            public function read(): ?string
            {
                return null;
            }

            public function write(string $key): bool
            {
                return false;
            }

            public function forget(): void {}
        },
        new class implements Store
        {
            public function name(): string
            {
                return 'second';
            }

            public function read(): string
            {
                return 'abc';
            }

            public function write(string $key): bool
            {
                return false;
            }

            public function forget(): void {}
        },
    ]);

    expect($keyring->read())->toBe('abc');
});

it('writes to the first store that accepts the key', function (): void {
    $state = (object) ['written' => null];

    $keyring = new Keyring([
        new class implements Store
        {
            public function name(): string
            {
                return 'readonly';
            }

            public function read(): ?string
            {
                return null;
            }

            public function write(string $key): bool
            {
                return false;
            }

            public function forget(): void {}
        },
        new readonly class($state) implements Store
        {
            public function __construct(private object $state) {}

            public function name(): string
            {
                return 'writer';
            }

            public function read(): ?string
            {
                return null;
            }

            public function write(string $key): bool
            {
                $this->state->written = $key;

                return true;
            }

            public function forget(): void {}
        },
    ]);

    expect($keyring->write('encoded-key'))->toBe('writer')
        ->and($state->written)->toBe('encoded-key');
});

it('continues to the next store when a store fails while writing', function (): void {
    $state = (object) ['written' => null];

    $keyring = new Keyring([
        new class implements Store
        {
            public function name(): string
            {
                return 'failing';
            }

            public function read(): ?string
            {
                return null;
            }

            public function write(string $key): bool
            {
                throw new RuntimeException('Unable to write here.');
            }

            public function forget(): void {}
        },
        new readonly class($state) implements Store
        {
            public function __construct(private object $state) {}

            public function name(): string
            {
                return 'fallback';
            }

            public function read(): ?string
            {
                return null;
            }

            public function write(string $key): bool
            {
                $this->state->written = $key;

                return true;
            }

            public function forget(): void {}
        },
    ]);

    expect($keyring->write('encoded-key'))->toBe('fallback')
        ->and($state->written)->toBe('encoded-key');
});

it('throws when no store will accept the key', function (): void {
    $keyring = new Keyring([new EnvironmentStore]);

    $keyring->write('encoded-key');
})->throws(RuntimeException::class, 'writable vault key store');

it('reads a file-backed key and rejects open permissions', function (): void {
    $path = sys_get_temp_dir().'/vault-key-'.bin2hex(random_bytes(8));
    $store = new FileStore($path);

    try {
        $store->write('encoded-key');
        expect($store->read())->toBe('encoded-key');

        chmod($path, 0644);
        expect(fn (): ?string => $store->read())->toThrow(RuntimeException::class, 'permissions are too open');

        chmod($path, 0600);
        $store->forget();
        expect(is_file($path))->toBeFalse();
    } finally {
        if (is_file($path)) {
            chmod($path, 0600);
            unlink($path);
        }
    }
});

it('reads a key from an environment variable', function (): void {
    putenv('VAULT_KEY_TEST=from-env');
    $_SERVER['VAULT_KEY_TEST'] = 'from-env';

    try {
        expect(new EnvironmentStore('VAULT_KEY_TEST')->read())->toBe('from-env');
    } finally {
        putenv('VAULT_KEY_TEST');
        unset($_SERVER['VAULT_KEY_TEST']);
    }
});

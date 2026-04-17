<?php

declare(strict_types=1);

namespace Laravel\Vault\Keys;

use RuntimeException;

final readonly class FileStore implements Store
{
    public function __construct(private string $path) {}

    public function name(): string
    {
        return 'file';
    }

    public function read(): ?string
    {
        if (! is_file($this->path)) {
            return null;
        }

        $this->assertStrictPermissions();

        $raw = file_get_contents($this->path);

        if ($raw === false || $raw === '') {
            throw new RuntimeException(sprintf('Vault key file at %s is empty or unreadable.', $this->path));
        }

        return trim($raw);
    }

    public function write(string $key): bool
    {
        $directory = dirname($this->path);

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException(sprintf('Unable to create vault key directory at %s.', $directory));
        }

        if (file_put_contents($this->path, $key.PHP_EOL) === false) {
            throw new RuntimeException(sprintf('Unable to write vault key file at %s.', $this->path));
        }

        chmod($this->path, 0600);

        return true;
    }

    public function forget(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    private function assertStrictPermissions(): void
    {
        $perms = fileperms($this->path);

        if ($perms === false) {
            return;
        }

        if (($perms & 0o077) !== 0) {
            throw new RuntimeException(sprintf('Refusing to use %s because permissions are too open.', $this->path));
        }
    }
}

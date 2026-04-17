<?php

declare(strict_types=1);

namespace Laravel\Vault\Keys;

use Symfony\Component\Process\Process;
use Throwable;

final readonly class KeychainStore implements Store
{
    public function __construct(
        private string $service,
        private string $account,
    ) {}

    public function name(): string
    {
        return 'keychain';
    }

    public function read(): ?string
    {
        $process = new Process([
            'security', 'find-generic-password', '-w',
            '-s', $this->service,
            '-a', $this->account,
        ]);

        $process->run();

        return $process->isSuccessful()
            ? rtrim($process->getOutput(), "\r\n")
            : null;
    }

    public function write(string $key): bool
    {
        $this->forget();

        try {
            new Process([
                'security', 'add-generic-password', '-U',
                '-s', $this->service,
                '-a', $this->account,
                '-w', $key,
            ])->mustRun();
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    public function forget(): void
    {
        new Process([
            'security', 'delete-generic-password',
            '-s', $this->service,
            '-a', $this->account,
        ])->run();
    }
}

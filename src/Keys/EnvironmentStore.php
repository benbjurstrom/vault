<?php

declare(strict_types=1);

namespace Laravel\Vault\Keys;

final readonly class EnvironmentStore implements Store
{
    public function __construct(private string $variable = 'VAULT_KEY') {}

    public function name(): string
    {
        return sprintf('environment [%s]', $this->variable);
    }

    public function read(): ?string
    {
        $key = $_SERVER[$this->variable]
            ?? $_ENV[$this->variable]
            ?? getenv($this->variable);

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function write(string $key): bool
    {
        return false;
    }

    public function forget(): void
    {
        //
    }
}

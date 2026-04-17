<?php

declare(strict_types=1);

namespace Laravel\Vault\Keys;

interface Store
{
    public function name(): string;

    public function read(): ?string;

    public function write(string $key): bool;

    public function forget(): void;
}

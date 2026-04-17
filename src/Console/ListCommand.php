<?php

declare(strict_types=1);

namespace Laravel\Vault\Console;

use Illuminate\Console\Command;
use Laravel\Vault\Secret;
use Laravel\Vault\Vault;

final class ListCommand extends Command
{
    protected $signature = 'vault:list';

    protected $description = 'List the secrets stored in the vault.';

    public function handle(Vault $vault): int
    {
        $secrets = $vault->all();

        if ($secrets === []) {
            $this->components->info('The vault is empty.');

            return self::SUCCESS;
        }

        $this->table(
            ['Name', 'Allowed Hosts', 'Fingerprint', 'Created', 'Updated'],
            array_map(static fn (Secret $secret): array => [
                $secret->name,
                implode(', ', $secret->allowedHosts),
                $secret->shortFingerprint(),
                $secret->createdAt,
                $secret->updatedAt,
            ], $secrets),
        );

        return self::SUCCESS;
    }
}

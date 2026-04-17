<?php

declare(strict_types=1);

namespace Laravel\Vault\Facades;

use Illuminate\Support\Facades\Facade;
use Laravel\Vault\Secret;
use Laravel\Vault\Vault as VaultManager;

/**
 * @method static list<Secret> all()
 * @method static Secret|null get(string $name)
 * @method static bool has(string $name)
 * @method static Secret put(string $name, string $value, list<string> $allowedHosts)
 * @method static bool forget(string $name)
 * @method static string path()
 *
 * @see VaultManager
 */
final class Vault extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return VaultManager::class;
    }
}

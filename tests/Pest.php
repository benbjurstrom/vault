<?php

declare(strict_types=1);

use Laravel\Vault\Keys\Keyring;
use Laravel\Vault\Server\SecretResolver;
use Laravel\Vault\Vault;
use Tests\Commands\CommandTestCase;

pest()->extend(CommandTestCase::class)->in('Commands');

beforeEach(function (): void {
    $key = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));

    putenv('VAULT_KEY='.$key);
    $_ENV['VAULT_KEY'] = $key;
    $_SERVER['VAULT_KEY'] = $key;
});

afterEach(function (): void {
    putenv('VAULT_KEY');
    unset($_ENV['VAULT_KEY'], $_SERVER['VAULT_KEY']);
});

/**
 * Create a fresh vault rooted in a throwaway directory.
 */
function testVault(): Vault
{
    $path = sys_get_temp_dir().'/vault-'.bin2hex(random_bytes(8));

    if (! mkdir($path, 0700, true) && ! is_dir($path)) {
        throw new RuntimeException(sprintf('Unable to create temp directory %s', $path));
    }

    register_shutdown_function(static function () use ($path): void {
        testCleanup($path);
    });

    return new Vault($path, Keyring::default($path, $path.'/key', 'laravel-vault-test'));
}

function testResolver(Vault $vault): SecretResolver
{
    return new SecretResolver(
        $vault,
        Keyring::default($vault->path(), $vault->path().'/key', 'laravel-vault-test'),
    );
}

function testCleanup(string $path): void
{
    if (! is_dir($path)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());

            continue;
        }

        unlink($item->getPathname());
    }

    rmdir($path);
}

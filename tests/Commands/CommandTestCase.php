<?php

declare(strict_types=1);

namespace Tests\Commands;

use Illuminate\Foundation\Application;
use Laravel\Vault\VaultServiceProvider;
use Orchestra\Testbench\TestCase;
use RuntimeException;

abstract class CommandTestCase extends TestCase
{
    protected string $vaultPath;

    protected string $envPath;

    protected function setUp(): void
    {
        $this->vaultPath = sys_get_temp_dir().'/vault-cmd-'.bin2hex(random_bytes(8));
        $this->envPath = $this->vaultPath.'/.env';

        if (! mkdir($this->vaultPath, 0700, true) && ! is_dir($this->vaultPath)) {
            throw new RuntimeException('Unable to create temp vault directory.');
        }

        $key = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        putenv('VAULT_KEY='.$key);
        $_ENV['VAULT_KEY'] = $key;
        $_SERVER['VAULT_KEY'] = $key;

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        putenv('VAULT_KEY');
        unset($_ENV['VAULT_KEY'], $_SERVER['VAULT_KEY']);

        $this->deleteDirectory($this->vaultPath);
    }

    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [VaultServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        assert($app instanceof Application);
        $app['config']->set('vault.path', $this->vaultPath);
        $app['config']->set('vault.key.path', $this->vaultPath.'/key');
        $app['config']->set('vault.key.keychain', 'laravel-vault-test');
        $app['config']->set('vault.enabled', true);
        $app->useEnvironmentPath($this->vaultPath);
    }

    protected function writeEnv(string $contents): void
    {
        file_put_contents($this->envPath, $contents);
    }

    protected function readEnv(): string
    {
        return is_file($this->envPath) ? (string) file_get_contents($this->envPath) : '';
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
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
}

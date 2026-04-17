<?php

declare(strict_types=1);

namespace Laravel\Vault;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Laravel\Vault\Console\ForgetCommand;
use Laravel\Vault\Console\ListCommand;
use Laravel\Vault\Console\PutCommand;
use Laravel\Vault\Console\ServeCommand;
use Laravel\Vault\Http\VaultFactory;
use Laravel\Vault\Http\VaultHandler;
use Laravel\Vault\Keys\Keyring;

final class VaultServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/vault.php', 'vault');

        $this->app->singleton(Keyring::class, function (): Keyring {
            $path = $this->path();

            return Keyring::default(
                path: $path,
                keyPath: $this->keyPath($path),
                keychainService: $this->string('vault.key.keychain'),
            );
        });

        $this->app->singleton(Vault::class, fn (): Vault => new Vault(
            $this->path(),
            $this->app->make(Keyring::class),
        ));

        $this->app->singleton(VaultHandler::class, fn (): VaultHandler => new VaultHandler(
            enabled: (bool) $this->config()->get('vault.enabled'),
            host: $this->string('vault.host'),
            port: $this->int('vault.port'),
        ));

        // VaultFactory is installed unconditionally — even when the vault is
        // disabled — so that a stray `vault:` placeholder raises a clear error
        // instead of silently leaking the placeholder string upstream.
        $this->app->singleton(HttpFactory::class, fn (): VaultFactory => new VaultFactory(
            $this->app->bound(Dispatcher::class) ? $this->app->make(Dispatcher::class) : null,
            $this->app->make(VaultHandler::class),
        ));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/vault.php' => $this->app->configPath('vault.php'),
        ], 'vault-config');

        if ($this->app->runningInConsole()) {
            $this->commands([
                PutCommand::class,
                ForgetCommand::class,
                ListCommand::class,
                ServeCommand::class,
            ]);
        }
    }

    private function config(): Config
    {
        return $this->app->make(Config::class);
    }

    private function string(string $key): string
    {
        $value = $this->config()->get($key);

        return is_string($value) ? $value : '';
    }

    private function int(string $key): int
    {
        $value = $this->config()->get($key);

        return is_int($value) ? $value : (int) (is_string($value) && ctype_digit($value) ? $value : '0');
    }

    private function path(): string
    {
        return $this->string('vault.path');
    }

    private function keyPath(string $path): string
    {
        $value = $this->config()->get('vault.key.path');

        return is_string($value) && $value !== '' ? $value : $path.'/key';
    }
}

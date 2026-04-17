<?php

declare(strict_types=1);

namespace Laravel\Vault\Console;

use Illuminate\Console\Command;
use Laravel\Vault\Server\Placeholder;
use Laravel\Vault\Support\EnvFile;
use Laravel\Vault\Support\Host;
use Laravel\Vault\Vault;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

final class PutCommand extends Command
{
    protected $signature = 'vault:put {name? : The secret name (e.g. OPENAI_API_KEY)}';

    protected $description = 'Store a secret in the vault and replace its .env value with a placeholder.';

    public function handle(Vault $vault): int
    {
        $name = $this->resolveName();

        if ($name === '') {
            $this->components->error('The secret name is required.');

            return self::FAILURE;
        }

        $env = new EnvFile($this->environmentPath());
        $existing = $env->get($name);

        $value = $this->resolveValue($name, $existing);

        if ($value === '') {
            $this->components->error(sprintf('No value was provided for %s.', $name));

            return self::FAILURE;
        }

        $allowedHosts = Host::parse(text(
            label: 'Allowed hosts (comma-separated)',
            placeholder: 'api.openai.com',
            required: true,
        ));

        if ($allowedHosts === []) {
            $this->components->error('At least one valid host is required.');

            return self::FAILURE;
        }

        $secret = $vault->put($name, $value, $allowedHosts);

        if (function_exists('sodium_memzero')) {
            sodium_memzero($value);
        }

        $placeholder = 'vault:'.$name;
        $env->set($name, $placeholder);

        $this->components->info(sprintf('Secret [%s] vaulted.', $name));
        $this->components->twoColumnDetail('Allowed hosts', implode(', ', $secret->allowedHosts));
        $this->components->twoColumnDetail('Fingerprint', $secret->shortFingerprint());
        $this->components->twoColumnDetail('.env', sprintf('%s=%s', $name, $placeholder));

        return self::SUCCESS;
    }

    private function resolveName(): string
    {
        $argument = $this->argument('name');

        if (is_string($argument) && trim($argument) !== '') {
            return strtoupper(trim($argument));
        }

        return strtoupper(trim(text(
            label: 'What is the secret name?',
            placeholder: 'OPENAI_API_KEY',
            required: true,
        )));
    }

    private function resolveValue(string $name, ?string $existing): string
    {
        if ($existing !== null && $existing !== '' && ! Placeholder::is($existing)
            && confirm(sprintf('Vault the existing %s value from .env?', $name), true)) {
            return $existing;
        }

        return password(label: sprintf('Enter the value for %s', $name));
    }

    private function environmentPath(): string
    {
        if (is_callable([$this->laravel, 'environmentFilePath'])) {
            $path = call_user_func([$this->laravel, 'environmentFilePath']);

            if (is_string($path) && $path !== '') {
                return $path;
            }
        }

        $path = $this->laravel->basePath('.env');

        return $path !== '' ? $path : '.env';
    }
}

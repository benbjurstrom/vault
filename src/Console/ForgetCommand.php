<?php

declare(strict_types=1);

namespace Laravel\Vault\Console;

use Illuminate\Console\Command;
use Laravel\Vault\Support\EnvFile;
use Laravel\Vault\Vault;

use function Laravel\Prompts\text;

final class ForgetCommand extends Command
{
    protected $signature = 'vault:forget {name? : The secret name to remove}';

    protected $description = 'Remove a secret from the vault and clear its .env value.';

    public function handle(Vault $vault): int
    {
        $argument = $this->argument('name');

        $name = strtoupper(trim(is_string($argument) && $argument !== '' ? $argument : text(
            label: 'Which secret do you want to forget?',
            required: true,
        )));

        if ($name === '') {
            $this->components->error('The secret name is required.');

            return self::FAILURE;
        }

        $forgotten = $vault->forget($name);

        new EnvFile($this->environmentPath())->forget($name);

        if (! $forgotten) {
            $this->components->warn(sprintf('No secret existed for [%s]. Cleared the .env value.', $name));

            return self::SUCCESS;
        }

        $this->components->info(sprintf('Secret [%s] forgotten.', $name));

        return self::SUCCESS;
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

<?php

declare(strict_types=1);

namespace Laravel\Vault\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Laravel\Vault\Keys\Keyring;
use Laravel\Vault\Server\CurlClient;
use Laravel\Vault\Server\Rewriter;
use Laravel\Vault\Server\SecretResolver;
use Laravel\Vault\Server\Server;
use Laravel\Vault\Vault;
use RuntimeException;

final class ServeCommand extends Command
{
    protected $signature = 'vault:serve
                            {--host= : The host to bind to (loopback only)}
                            {--port= : The port to bind to}
                            {--max-requests= : Stop after handling this many requests}';

    protected $description = 'Start the local vault server.';

    public function handle(Vault $vault, Keyring $keyring, Config $config): int
    {
        $host = $this->resolveHost($config);

        if ($host === null) {
            return self::FAILURE;
        }

        $port = $this->resolvePort($config);

        if ($port === null) {
            return self::FAILURE;
        }

        $max = $this->resolveMaxRequests();

        if ($max === false) {
            return self::FAILURE;
        }

        $server = new Server(
            host: $host,
            port: $port,
            rewriter: new Rewriter(new SecretResolver($vault, $keyring)),
            client: new CurlClient,
            logger: fn (string $message) => $this->line($message),
        );

        try {
            $server->run($max);
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function resolveHost(Config $config): ?string
    {
        $option = $this->option('host');
        $configured = $config->get('vault.host');
        $host = is_string($option) && $option !== ''
            ? $option
            : (is_string($configured) ? $configured : '');

        if ($host === 'localhost') {
            $host = '127.0.0.1';
        }

        if ($host !== '127.0.0.1') {
            $this->components->error('The vault server must bind to loopback (127.0.0.1).');

            return null;
        }

        return $host;
    }

    private function resolvePort(Config $config): ?int
    {
        $option = $this->option('port');

        if (is_string($option) && $option !== '') {
            $value = $option;
        } else {
            $configured = $config->get('vault.port');
            $value = is_int($configured) ? (string) $configured : (is_string($configured) ? $configured : '');
        }

        if (! ctype_digit($value)) {
            $this->components->error('The port must be a positive integer.');

            return null;
        }

        $port = (int) $value;

        if ($port < 1 || $port > 65535) {
            $this->components->error('The port must be between 1 and 65535.');

            return null;
        }

        return $port;
    }

    private function resolveMaxRequests(): int|null|false
    {
        $option = $this->option('max-requests');

        if (! is_string($option) || $option === '') {
            return null;
        }

        if (! ctype_digit($option) || (int) $option < 1) {
            $this->components->error('--max-requests must be a positive integer.');

            return false;
        }

        return (int) $option;
    }
}

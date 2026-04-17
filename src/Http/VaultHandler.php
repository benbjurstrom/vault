<?php

declare(strict_types=1);

namespace Laravel\Vault\Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use GuzzleHttp\Psr7\Utils as Psr7;
use GuzzleHttp\Utils;
use Laravel\Vault\Server\Placeholder;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

final readonly class VaultHandler
{
    /**
     * @param  callable(RequestInterface, array<string, mixed>): PromiseInterface|null  $handler
     */
    public function __construct(
        private bool $enabled,
        private string $host,
        private int $port,
        private mixed $handler = null,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        if (! $this->has($request)) {
            return $this->send($request, $options);
        }

        if (! $this->enabled) {
            throw new RuntimeException(
                'A vault placeholder was detected in an outbound request while the vault is disabled. Set VAULT_ENABLED=true and run `php artisan vault:serve`.',
            );
        }

        return $this->send($this->wrap($request, $options), $this->options($options))->then(
            fn (ResponseInterface $response): ResponseInterface => $this->unwrap($response),
            fn (mixed $reason): never => throw $this->failed($reason),
        );
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function wrap(RequestInterface $request, array $options): RequestInterface
    {
        $payload = json_encode([
            'method' => $request->getMethod(),
            'url' => (string) $request->getUri(),
            'headers' => $request->getHeaders(),
            'body_base64' => base64_encode($this->body($request)),
            'timeout_ms' => $this->timeout($options),
        ], JSON_THROW_ON_ERROR);

        return new Psr7Request(
            'POST',
            sprintf('http://%s:%d/', $this->host, $this->port),
            [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Laravel-Vault' => '1',
            ],
            Psr7::streamFor($payload),
        );
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function options(array $options): array
    {
        $timeout = $this->timeout($options) / 1000.0;

        return [
            'connect_timeout' => 1.0,
            'http_errors' => false,
            'timeout' => max(1.0, $timeout + 1.0),
        ];
    }

    private function unwrap(ResponseInterface $response): ResponseInterface
    {
        if ($response->getStatusCode() !== 200) {
            /** @var mixed $payload */
            $payload = json_decode((string) $response->getBody(), true);

            $message = is_array($payload) && isset($payload['message']) && is_string($payload['message'])
                ? $payload['message']
                : sprintf('The vault server responded with HTTP %d.', $response->getStatusCode());

            throw new RuntimeException($message);
        }

        /** @var mixed $payload */
        $payload = json_decode((string) $response->getBody(), true);

        if (! is_array($payload) || ! isset($payload['status']) || ! is_int($payload['status'])) {
            throw new RuntimeException('The vault server response is missing an upstream status code.');
        }

        $body = $payload['body_base64'] ?? null;

        if (! is_string($body) || ($decoded = base64_decode($body, true)) === false) {
            throw new RuntimeException('The vault server response contained an invalid body payload.');
        }

        return new Psr7Response($payload['status'], $this->headers($payload['headers'] ?? []), $decoded);
    }

    /**
     * @return array<string, list<string>>
     */
    private function headers(mixed $headers): array
    {
        if (! is_array($headers)) {
            return [];
        }

        $normalized = [];

        foreach ($headers as $name => $values) {
            if (! is_string($name)) {
                continue;
            }
            if ($name === '') {
                continue;
            }
            if (! is_array($values)) {
                continue;
            }

            $values = array_values(array_filter($values, is_string(...)));

            if ($values !== []) {
                $normalized[$name] = $values;
            }
        }

        return $normalized;
    }

    private function has(RequestInterface $request): bool
    {
        foreach ($request->getHeaders() as $values) {
            foreach ($values as $value) {
                if (Placeholder::present($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function timeout(array $options): int
    {
        $timeout = $options['timeout'] ?? 30;

        if (! is_int($timeout) && ! is_float($timeout)) {
            return 30000;
        }

        return (int) max(1, round($timeout * 1000));
    }

    private function body(RequestInterface $request): string
    {
        $stream = $request->getBody();

        if (! $stream->isSeekable()) {
            return (string) $stream;
        }

        $position = $stream->tell();
        $body = (string) $stream;
        $stream->seek($position);

        return $body;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function send(RequestInterface $request, array $options): PromiseInterface
    {
        return ($this->handler())($request, $options);
    }

    /**
     * @return callable(RequestInterface, array<string, mixed>): PromiseInterface
     */
    private function handler(): callable
    {
        return is_callable($this->handler) ? $this->handler : Utils::chooseHandler();
    }

    private function failed(mixed $reason): Throwable
    {
        if ($reason instanceof ConnectException) {
            return new RuntimeException(
                'The vault server is unavailable. Start it with `php artisan vault:serve` before sending requests that use vault placeholders.',
                previous: $reason,
            );
        }

        return $reason instanceof Throwable
            ? $reason
            : new RuntimeException('The vault server request failed for an unknown reason.');
    }
}

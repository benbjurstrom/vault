<?php

declare(strict_types=1);

namespace Laravel\Vault\Server;

use RuntimeException;

final readonly class ForwardedRequest
{
    /**
     * @param  array<string, list<string>>  $headers
     */
    public function __construct(
        public string $method,
        public string $url,
        public array $headers,
        public string $body,
        public int $timeout,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $method = $payload['method'] ?? null;
        $url = $payload['url'] ?? null;

        if (! is_string($method) || trim($method) === '') {
            throw new RuntimeException('The request method is required.');
        }

        if (! is_string($url) || trim($url) === '') {
            throw new RuntimeException('The request URL is required.');
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new RuntimeException('The request URL is invalid.');
        }

        $bodyBase64 = $payload['body_base64'] ?? '';

        if (! is_string($bodyBase64)) {
            throw new RuntimeException('The request body must be a base64-encoded string.');
        }

        $body = base64_decode($bodyBase64, true);

        if ($body === false) {
            throw new RuntimeException('The request body contains invalid base64 data.');
        }

        $timeout = $payload['timeout_ms'] ?? 30000;

        if (! is_int($timeout) || $timeout <= 0) {
            throw new RuntimeException('The request timeout must be a positive integer.');
        }

        return new self(
            method: strtoupper(trim($method)),
            url: $url,
            headers: self::normalizeHeaders($payload['headers'] ?? []),
            body: $body,
            timeout: $timeout,
        );
    }

    public function host(): string
    {
        $host = parse_url($this->url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            throw new RuntimeException('The request URL host is invalid.');
        }

        return $host;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $values) {
            if (strcasecmp($key, $name) === 0 && $values !== []) {
                return $values[0];
            }
        }

        return null;
    }

    /**
     * @param  array<string, list<string>>  $headers
     */
    public function with(string $url, string $body, array $headers): self
    {
        return new self(
            method: $this->method,
            url: $url,
            headers: $headers,
            body: $body,
            timeout: $this->timeout,
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private static function normalizeHeaders(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $headers = [];

        foreach ($raw as $name => $value) {
            if (! is_string($name)) {
                continue;
            }
            if (trim($name) === '') {
                continue;
            }
            $values = [];

            if (is_string($value)) {
                $values[] = $value;
            } elseif (is_array($value)) {
                foreach ($value as $item) {
                    if (is_string($item)) {
                        $values[] = $item;
                    }
                }
            }

            if ($values === []) {
                continue;
            }

            $headers[self::canonical($name)] = $values;
        }

        return $headers;
    }

    private static function canonical(string $name): string
    {
        return implode('-', array_map(
            ucfirst(...),
            explode('-', strtolower(trim($name))),
        ));
    }
}

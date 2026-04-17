<?php

declare(strict_types=1);

namespace Laravel\Vault\Server;

use Closure;
use JsonException;
use RuntimeException;

final readonly class Server
{
    /**
     * @param  Closure(string): void|null  $logger
     */
    public function __construct(
        private string $host,
        private int $port,
        private Rewriter $rewriter,
        private CurlClient $client,
        private ?Closure $logger = null,
    ) {}

    public function run(?int $maxRequests = null): void
    {
        $address = sprintf('tcp://%s:%d', $this->host, $this->port);
        $socket = @stream_socket_server($address, $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN);

        if ($socket === false) {
            throw new RuntimeException(sprintf('Unable to start the vault server on %s (%s).', $address, $error !== '' ? $error : (string) $errno));
        }

        $this->log(sprintf('Vault server listening on http://%s:%d', $this->host, $this->port));

        $handled = 0;

        while ($maxRequests === null || $handled < $maxRequests) {
            $client = @stream_socket_accept($socket, 1);

            if ($client === false) {
                continue;
            }

            $this->serve($client);
            fclose($client);
            $handled++;
        }

        fclose($socket);
    }

    /**
     * @param  resource  $client
     */
    private function serve($client): void
    {
        try {
            $request = $this->readRequest($client);

            if ($request === null) {
                $this->write($client, 400, ['error' => 'bad_request']);

                return;
            }

            if ($request['method'] !== 'POST') {
                $this->write($client, 405, ['error' => 'method_not_allowed'], ['Allow' => 'POST']);

                return;
            }

            $this->dispatch($client, $request['body']);
        } catch (RuntimeException $e) {
            $this->log(sprintf('Request error: %s', $e->getMessage()));
            $this->write($client, 500, ['error' => 'internal_error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * @param  resource  $client
     */
    private function dispatch($client, string $body): void
    {
        /** @var mixed $payload */
        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            $this->write($client, 422, ['error' => 'invalid_json']);

            return;
        }

        try {
            /** @var array<string, mixed> $payload */
            $request = ForwardedRequest::fromPayload($payload);
        } catch (RuntimeException $e) {
            $this->write($client, 422, ['error' => 'invalid_request', 'message' => $e->getMessage()]);

            return;
        }

        try {
            $request = $this->rewriter->rewrite($request);
        } catch (RuntimeException $e) {
            $this->write($client, 422, ['error' => 'placeholder_resolution_failed', 'message' => $e->getMessage()]);

            return;
        }

        try {
            $response = $this->client->send($request);
        } catch (RuntimeException $e) {
            $this->write($client, 502, ['error' => 'upstream_failed', 'message' => $e->getMessage()]);

            return;
        }

        $this->write($client, 200, [
            'status' => $response['status'],
            'headers' => $response['headers'],
            'body_base64' => base64_encode($response['body']),
        ]);
    }

    /**
     * @param  resource  $client
     * @return array{method: string, body: string}|null
     */
    private function readRequest($client): ?array
    {
        $line = fgets($client);

        if (! is_string($line)) {
            return null;
        }

        $parts = explode(' ', rtrim($line, "\r\n"), 3);

        if (count($parts) !== 3 || $parts[0] === '') {
            return null;
        }

        $method = $parts[0];
        $length = 0;

        while (true) {
            $header = fgets($client);

            if (! is_string($header)) {
                break;
            }

            $trimmed = rtrim($header, "\r\n");

            if ($trimmed === '') {
                break;
            }

            $split = explode(':', $trimmed, 2);

            if (count($split) === 2 && strcasecmp(trim($split[0]), 'Content-Length') === 0) {
                $value = trim($split[1]);

                if (is_numeric($value)) {
                    $length = max(0, (int) $value);
                }
            }
        }

        $body = '';

        while (strlen($body) < $length) {
            $chunk = fread($client, max(1, $length - strlen($body)));

            if (! is_string($chunk) || $chunk === '') {
                break;
            }

            $body .= $chunk;
        }

        return ['method' => $method, 'body' => $body];
    }

    /**
     * @param  resource  $client
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function write($client, int $status, array $payload, array $headers = []): void
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            $body = '{"error":"encoding_failure"}';
            $status = 500;
        }

        fwrite($client, sprintf("HTTP/1.1 %d %s\r\n", $status, $this->reason($status)));
        fwrite($client, "Content-Type: application/json\r\n");
        fwrite($client, "Connection: close\r\n");
        fwrite($client, sprintf("Content-Length: %d\r\n", strlen($body)));

        foreach ($headers as $name => $value) {
            fwrite($client, sprintf("%s: %s\r\n", $name, $value));
        }

        fwrite($client, "\r\n".$body);
    }

    private function log(string $message): void
    {
        if ($this->logger instanceof Closure) {
            ($this->logger)($message);
        }
    }

    private function reason(int $status): string
    {
        return match ($status) {
            200 => 'OK',
            400 => 'Bad Request',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            422 => 'Unprocessable Entity',
            500 => 'Internal Server Error',
            502 => 'Bad Gateway',
            default => 'OK',
        };
    }
}

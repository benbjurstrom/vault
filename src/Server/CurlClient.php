<?php

declare(strict_types=1);

namespace Laravel\Vault\Server;

use RuntimeException;

final class CurlClient
{
    /**
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function send(ForwardedRequest $request): array
    {
        if (! function_exists('curl_init')) {
            throw new RuntimeException('The cURL extension is required to send upstream requests.');
        }

        $curl = curl_init($request->url);

        if ($curl === false) {
            throw new RuntimeException('Unable to initialize cURL for the upstream request.');
        }

        /** @var array<string, list<string>> $headers */
        $headers = [];

        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => $request->timeout,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $trimmed = trim($line);

                if ($trimmed === '' || str_contains($trimmed, 'HTTP/')) {
                    return strlen($line);
                }

                $parts = explode(':', $trimmed, 2);

                if (count($parts) !== 2) {
                    return strlen($line);
                }

                [$name, $value] = [trim($parts[0]), trim($parts[1])];

                if ($name !== '' && $value !== '') {
                    $headers[$name][] = $value;
                }

                return strlen($line);
            },
        ]);

        $outgoing = [];

        foreach ($request->headers as $name => $values) {
            foreach ($values as $value) {
                $outgoing[] = sprintf('%s: %s', $name, $value);
            }
        }

        if ($outgoing !== []) {
            curl_setopt($curl, CURLOPT_HTTPHEADER, $outgoing);
        }

        if ($request->body !== '') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $request->body);
        }

        $body = curl_exec($curl);

        if ($body === false) {
            $error = curl_error($curl);
            curl_close($curl);

            throw new RuntimeException(sprintf('The upstream request failed: %s', $error));
        }

        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        return [
            'status' => $status,
            'headers' => $headers,
            'body' => is_string($body) ? $body : '',
        ];
    }
}

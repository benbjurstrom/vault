<?php

declare(strict_types=1);

namespace Laravel\Vault\Server;

final readonly class Rewriter
{
    public function __construct(private SecretResolver $secrets) {}

    public function rewrite(ForwardedRequest $request): ForwardedRequest
    {
        $host = $request->host();
        /** @var array<string, string> $resolved */
        $resolved = [];

        $resolver = function (string $name) use ($host, &$resolved): string {
            if ($name === '') {
                return '';
            }

            if (array_key_exists($name, $resolved)) {
                return $resolved[$name];
            }

            return $resolved[$name] = $this->secrets->resolve($name, $host);
        };

        $rewritten = $request->with(
            url: $request->url,
            body: $request->body,
            headers: $this->rewriteHeaders($request->headers, $resolver),
        );

        $this->wipe($resolved);

        return $rewritten;
    }

    /**
     * @param  array<string, list<string>>  $headers
     * @param  callable(string): string  $resolver
     * @return array<string, list<string>>
     */
    private function rewriteHeaders(array $headers, callable $resolver): array
    {
        $rewritten = [];

        foreach ($headers as $name => $values) {
            $rewritten[$name] = array_map(
                static fn (string $value): string => Placeholder::replace($value, $resolver),
                $values,
            );
        }

        return $rewritten;
    }

    /**
     * @param  array<string, string>  $secrets
     */
    private function wipe(array $secrets): void
    {
        if (! function_exists('sodium_memzero')) {
            return;
        }

        foreach ($secrets as $secret) {
            sodium_memzero($secret);
        }
    }
}

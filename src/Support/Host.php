<?php

declare(strict_types=1);

namespace Laravel\Vault\Support;

final class Host
{
    /**
     * @return list<string>
     */
    public static function parse(string $input): array
    {
        $hosts = [];

        foreach (explode(',', $input) as $host) {
            $normalized = self::normalize($host);

            if ($normalized !== '' && preg_match('/^[a-z0-9.-]+$/', $normalized) === 1) {
                $hosts[$normalized] = true;
            }
        }

        return array_keys($hosts);
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function allowed(string $host, array $allowed): bool
    {
        $normalized = self::normalize($host);

        if ($normalized === '') {
            return false;
        }

        return array_any($allowed, fn (string $candidate): bool => self::normalize($candidate) === $normalized);
    }

    private static function normalize(string $host): string
    {
        return strtolower(trim($host, " \t\n\r\0\x0B."));
    }
}

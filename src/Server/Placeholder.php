<?php

declare(strict_types=1);

namespace Laravel\Vault\Server;

final class Placeholder
{
    public const string PATTERN = '/vault:([A-Z0-9_]+)/';

    private const string ANCHORED_PATTERN = '/^vault:[A-Z0-9_]+$/';

    public static function present(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    public static function is(string $value): bool
    {
        return preg_match(self::ANCHORED_PATTERN, $value) === 1;
    }

    /**
     * @param  callable(string): string  $resolver
     */
    public static function replace(string $value, callable $resolver): string
    {
        $result = preg_replace_callback(
            self::PATTERN,
            static fn (array $match): string => $resolver($match[1]),
            $value,
        );

        return is_string($result) ? $result : $value;
    }
}

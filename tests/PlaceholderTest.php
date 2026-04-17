<?php

declare(strict_types=1);

use Laravel\Vault\Server\Placeholder;

it('detects placeholders', function (): void {
    expect(Placeholder::present('Bearer vault:OPENAI_API_KEY'))->toBeTrue()
        ->and(Placeholder::present('just a string'))->toBeFalse();
});

it('matches exact placeholder strings with is()', function (): void {
    expect(Placeholder::is('vault:OPENAI_API_KEY'))->toBeTrue()
        ->and(Placeholder::is('Bearer vault:OPENAI_API_KEY'))->toBeFalse()
        ->and(Placeholder::is('vault:lowercase'))->toBeFalse()
        ->and(Placeholder::is(''))->toBeFalse();
});

it('replaces placeholders using the resolver', function (): void {
    $result = Placeholder::replace('Bearer vault:FOO and vault:BAR', static fn (string $name): string => strtolower($name));

    expect($result)->toBe('Bearer foo and bar');
});

it('leaves lowercase names untouched', function (): void {
    expect(Placeholder::replace('vault:lowercase', static fn (): string => 'X'))->toBe('vault:lowercase');
});

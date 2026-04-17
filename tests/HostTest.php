<?php

declare(strict_types=1);

use Laravel\Vault\Support\Host;

it('parses comma-separated hosts and dedupes them', function (): void {
    expect(Host::parse('api.openai.com, API.OPENAI.COM, example.com'))
        ->toBe(['api.openai.com', 'example.com']);
});

it('rejects invalid host characters', function (): void {
    expect(Host::parse('good.com, bad$host, also-good.com'))
        ->toBe(['good.com', 'also-good.com']);
});

it('matches hosts case-insensitively', function (): void {
    expect(Host::allowed('Api.OpenAI.com', ['api.openai.com']))->toBeTrue()
        ->and(Host::allowed('evil.com', ['api.openai.com']))->toBeFalse();
});

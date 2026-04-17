<?php

declare(strict_types=1);

use Laravel\Vault\Secret;

it('round-trips to and from an array', function (): void {
    $secret = new Secret(
        name: 'OPENAI_API_KEY',
        ciphertext: 'nonce:cipher',
        allowedHosts: ['api.openai.com'],
        fingerprint: 'sha256:'.hash('sha256', 'value'),
        createdAt: '2026-01-01T00:00:00Z',
        updatedAt: '2026-01-01T00:00:00Z',
    );

    expect(Secret::fromArray($secret->toArray()))->toEqual($secret);
});

it('shortens the fingerprint for display', function (): void {
    $secret = new Secret(
        name: 'X',
        ciphertext: 'c',
        allowedHosts: [],
        fingerprint: 'sha256:'.str_repeat('a', 64),
        createdAt: '2026-01-01T00:00:00Z',
        updatedAt: '2026-01-01T00:00:00Z',
    );

    expect($secret->shortFingerprint())->toBe('sha256:'.str_repeat('a', 12));
});

it('rejects malformed metadata', function (): void {
    Secret::fromArray(['name' => 'X']);
})->throws(RuntimeException::class, 'malformed');

<?php

declare(strict_types=1);
use Laravel\Vault\Secret;

it('stores and lists secrets without leaking plaintext', function (): void {
    $vault = testVault();

    $secret = $vault->put('OPENAI_API_KEY', 'sk-test-secret', ['api.openai.com']);

    expect($secret->name)->toBe('OPENAI_API_KEY')
        ->and($secret->allowedHosts)->toBe(['api.openai.com'])
        ->and($secret->fingerprint)->toStartWith('sha256:')
        ->and($secret->ciphertext)->not->toBe('sk-test-secret')
        ->and($vault->get('OPENAI_API_KEY'))->not->toBeNull()
        ->and($vault->has('OPENAI_API_KEY'))->toBeTrue();

    $raw = file_get_contents($vault->path().'/secrets.vault');

    expect($raw)->toBeString()->not->toContain('sk-test-secret');
});

it('does not expose a plaintext reveal method', function (): void {
    $vault = testVault();

    $vault->put('OPENAI_API_KEY', 'sk-test-secret', ['api.openai.com']);

    expect(method_exists($vault, 'reveal'))->toBeFalse();
});

it('preserves the created timestamp when a secret is updated', function (): void {
    $vault = testVault();

    $first = $vault->put('OPENAI_API_KEY', 'first', ['api.openai.com']);
    $second = $vault->put('OPENAI_API_KEY', 'second', ['api.openai.com', 'example.com']);

    expect($second->createdAt)->toBe($first->createdAt)
        ->and($second->allowedHosts)->toBe(['api.openai.com', 'example.com']);
});

it('forgets secrets', function (): void {
    $vault = testVault();

    $vault->put('OPENAI_API_KEY', 'secret', ['api.openai.com']);

    expect($vault->forget('OPENAI_API_KEY'))->toBeTrue()
        ->and($vault->get('OPENAI_API_KEY'))->toBeNull()
        ->and($vault->forget('OPENAI_API_KEY'))->toBeFalse();
});

it('rejects empty names and values', function (): void {
    $vault = testVault();

    expect(fn (): Secret => $vault->put('', 'secret', ['api.openai.com']))
        ->toThrow(RuntimeException::class, 'name cannot be empty')
        ->and(fn (): Secret => $vault->put('NAME', '', ['api.openai.com']))
        ->toThrow(RuntimeException::class, 'value for NAME cannot be empty')
        ->and(fn (): Secret => $vault->put('NAME', 'value', []))
        ->toThrow(RuntimeException::class, 'allowed host is required');
});

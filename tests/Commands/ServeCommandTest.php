<?php

declare(strict_types=1);

it('rejects a non-loopback host', function (): void {
    $this->artisan('vault:serve', ['--host' => '0.0.0.0'])
        ->expectsOutputToContain('loopback')
        ->assertFailed();
});

it('rejects an invalid port', function (): void {
    $this->artisan('vault:serve', ['--port' => '0'])
        ->expectsOutputToContain('port must be between')
        ->assertFailed();
});

it('rejects an invalid max-requests value', function (): void {
    $this->artisan('vault:serve', ['--max-requests' => 'nope'])
        ->expectsOutputToContain('max-requests must be a positive integer')
        ->assertFailed();
});

it('returns when given a zero request budget', function (): void {
    $port = 39000 + random_int(0, 999);

    $this->artisan('vault:serve', [
        '--port' => (string) $port,
        '--max-requests' => '0',
    ])->assertSuccessful();
})->skip(! getenv('VAULT_TEST_ALLOW_BIND'), 'Requires permission to bind a loopback socket.');

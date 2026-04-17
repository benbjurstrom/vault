<?php

declare(strict_types=1);

use Laravel\Vault\Vault;

it('reports an empty vault', function (): void {
    $this->artisan('vault:list')
        ->expectsOutputToContain('The vault is empty.')
        ->assertSuccessful();
});

it('lists stored secrets without leaking plaintext', function (): void {
    $vault = $this->app->make(Vault::class);
    $vault->put('OPENAI_API_KEY', 'sk-test-secret', ['api.openai.com']);

    $this->artisan('vault:list')
        ->expectsOutputToContain('OPENAI_API_KEY')
        ->doesntExpectOutputToContain('sk-test-secret')
        ->assertSuccessful();
});

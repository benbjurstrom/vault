<?php

declare(strict_types=1);

use Laravel\Vault\Vault;

it('vaults a new secret and rewrites the .env value', function (): void {
    $this->writeEnv("APP_NAME=example\n");

    $this->artisan('vault:put', ['name' => 'OPENAI_API_KEY'])
        ->expectsQuestion('Enter the value for OPENAI_API_KEY', 'sk-test-secret')
        ->expectsQuestion('Allowed hosts (comma-separated)', 'api.openai.com')
        ->expectsOutputToContain('vaulted')
        ->assertSuccessful();

    $vault = $this->app->make(Vault::class);
    $secret = $vault->get('OPENAI_API_KEY');

    expect($secret?->allowedHosts)->toBe(['api.openai.com']);

    expect($this->readEnv())->toContain('OPENAI_API_KEY=vault:OPENAI_API_KEY');
});

it('offers to vault an existing plaintext .env value', function (): void {
    $this->writeEnv("OPENAI_API_KEY=sk-existing\n");

    $this->artisan('vault:put', ['name' => 'OPENAI_API_KEY'])
        ->expectsConfirmation('Vault the existing OPENAI_API_KEY value from .env?', 'yes')
        ->expectsQuestion('Allowed hosts (comma-separated)', 'api.openai.com')
        ->assertSuccessful();

    $vault = $this->app->make(Vault::class);
    expect($vault->has('OPENAI_API_KEY'))->toBeTrue();

    expect($this->readEnv())->toContain('OPENAI_API_KEY=vault:OPENAI_API_KEY');
});

it('fails when no allowed hosts are provided', function (): void {
    $this->writeEnv('');

    $this->artisan('vault:put', ['name' => 'OPENAI_API_KEY'])
        ->expectsQuestion('Enter the value for OPENAI_API_KEY', 'sk-test')
        ->expectsQuestion('Allowed hosts (comma-separated)', ',,,')
        ->expectsOutputToContain('At least one valid host')
        ->assertFailed();
});

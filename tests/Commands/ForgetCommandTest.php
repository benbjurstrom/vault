<?php

declare(strict_types=1);

use Laravel\Vault\Vault;

it('forgets a stored secret and clears the .env value', function (): void {
    $this->writeEnv("OPENAI_API_KEY=vault:OPENAI_API_KEY\n");

    $vault = $this->app->make(Vault::class);
    $vault->put('OPENAI_API_KEY', 'sk-test-secret', ['api.openai.com']);

    $this->artisan('vault:forget', ['name' => 'OPENAI_API_KEY'])
        ->expectsOutputToContain('forgotten')
        ->assertSuccessful();

    expect($vault->get('OPENAI_API_KEY'))->toBeNull();
    expect($this->readEnv())->not->toContain('vault:OPENAI_API_KEY');
});

it('warns when forgetting a secret that does not exist', function (): void {
    $this->writeEnv("OPENAI_API_KEY=vault:OPENAI_API_KEY\n");

    $this->artisan('vault:forget', ['name' => 'OPENAI_API_KEY'])
        ->expectsOutputToContain('No secret existed')
        ->assertSuccessful();
});

<?php

declare(strict_types=1);

use Laravel\Vault\Support\EnvFile;

it('reads and writes env keys', function (): void {
    $path = sys_get_temp_dir().'/vault-env-'.bin2hex(random_bytes(8)).'.env';

    try {
        $env = new EnvFile($path);

        $env->set('OPENAI_API_KEY', 'vault:OPENAI_API_KEY');
        expect($env->get('OPENAI_API_KEY'))->toBe('vault:OPENAI_API_KEY');

        $env->set('OPENAI_API_KEY', 'vault:UPDATED');
        expect($env->get('OPENAI_API_KEY'))->toBe('vault:UPDATED');
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

it('forgets env keys', function (): void {
    $path = sys_get_temp_dir().'/vault-env-'.bin2hex(random_bytes(8)).'.env';

    try {
        file_put_contents($path, "OPENAI_API_KEY=secret\n");

        $env = new EnvFile($path);
        $env->forget('OPENAI_API_KEY');

        expect($env->get('OPENAI_API_KEY'))->toBe('');
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

it('unquotes quoted values', function (): void {
    $path = sys_get_temp_dir().'/vault-env-'.bin2hex(random_bytes(8)).'.env';

    try {
        file_put_contents($path, "OPENAI_API_KEY=\"quoted-secret\"\n");

        expect(new EnvFile($path)->get('OPENAI_API_KEY'))->toBe('quoted-secret');
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

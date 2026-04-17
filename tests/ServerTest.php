<?php

declare(strict_types=1);

use Laravel\Vault\Server\CurlClient;
use Laravel\Vault\Server\Rewriter;
use Laravel\Vault\Server\Server;

it('starts and stops after handling the configured number of requests', function (): void {
    $vault = testVault();
    $port = 39000 + random_int(0, 999);

    $server = new Server('127.0.0.1', $port, new Rewriter(testResolver($vault)), new CurlClient);

    $server->run(0);
})->throwsNoExceptions();

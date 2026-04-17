<?php

declare(strict_types=1);

namespace Laravel\Vault\Http;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;

final class VaultFactory extends Factory
{
    public function __construct(
        ?Dispatcher $dispatcher,
        private readonly VaultHandler $handler,
    ) {
        parent::__construct($dispatcher);
    }

    protected function newPendingRequest(): PendingRequest
    {
        $options = value($this->globalOptions);

        return new PendingRequest($this, $this->globalMiddleware)
            ->setHandler($this->handler)
            ->withOptions(is_array($options) ? $options : []);
    }
}

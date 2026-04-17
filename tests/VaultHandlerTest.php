<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Laravel\Vault\Http\VaultFactory;
use Laravel\Vault\Http\VaultHandler;

function vaultHttp(MockHandler $mock, bool $enabled = true): VaultFactory
{
    return new VaultFactory(null, new VaultHandler(enabled: $enabled, host: '127.0.0.1', port: 3859, handler: $mock));
}

it('sends placeholder requests through the terminal vault handler', function (): void {
    $mock = new MockHandler([
        new Psr7Response(200, ['Content-Type' => 'application/json'], json_encode([
            'status' => 201,
            'headers' => ['X-Upstream' => ['ok']],
            'body_base64' => base64_encode('upstream-body'),
        ], JSON_THROW_ON_ERROR)),
    ]);

    $seen = null;

    $response = vaultHttp($mock)
        ->beforeSending(function ($request) use (&$seen): void {
            $seen = $request->url();
        })
        ->withToken('vault:OPENAI_API_KEY')
        ->timeout(2.5)
        ->post('https://api.openai.com/v1/responses?x=1', ['a' => 'b']);

    expect($response->status())->toBe(201)
        ->and($response->header('X-Upstream'))->toBe('ok')
        ->and($response->body())->toBe('upstream-body')
        ->and($seen)->toBe('https://api.openai.com/v1/responses?x=1');

    $sent = $mock->getLastRequest();

    expect($sent?->getMethod())->toBe('POST')
        ->and((string) $sent?->getUri())->toBe('http://127.0.0.1:3859/')
        ->and($sent?->getHeaderLine('X-Laravel-Vault'))->toBe('1');

    /** @var array<string, mixed> $payload */
    $payload = json_decode((string) $sent?->getBody(), true);

    expect($payload['method'] ?? null)->toBe('POST')
        ->and($payload['url'] ?? null)->toBe('https://api.openai.com/v1/responses?x=1')
        ->and($payload['timeout_ms'] ?? null)->toBe(2500)
        ->and(base64_decode((string) ($payload['body_base64'] ?? ''), true))->toBe('{"a":"b"}');
});

it('lets fakes intercept placeholder requests before the vault handler', function (): void {
    $mock = new MockHandler;
    $http = vaultHttp($mock);

    $http->fake([
        'https://api.openai.com/*' => $http->response('fake-response', 202),
    ]);

    $response = $http->withToken('vault:OPENAI_API_KEY')->post('https://api.openai.com/v1/responses');

    expect($response->status())->toBe(202)
        ->and($response->body())->toBe('fake-response')
        ->and($mock->getLastRequest())->toBeNull();

    $http->assertSent(fn ($request): bool => $request->url() === 'https://api.openai.com/v1/responses'
        && $request->hasHeader('Authorization', 'Bearer vault:OPENAI_API_KEY'));
});

it('passes plain requests through when the vault is enabled', function (): void {
    $mock = new MockHandler([new Psr7Response(204)]);

    $response = vaultHttp($mock)->get('https://example.com/ping?x=1');

    expect($response->status())->toBe(204)
        ->and((string) $mock->getLastRequest()?->getUri())->toBe('https://example.com/ping?x=1');
});

it('only routes requests with header placeholders through the vault handler', function (): void {
    $mock = new MockHandler([new Psr7Response(204)]);

    $response = vaultHttp($mock)
        ->withBody('vault:OPENAI_API_KEY', 'text/plain')
        ->post('https://example.com/ping?api_key=vault:OPENAI_API_KEY');

    expect($response->status())->toBe(204)
        ->and((string) $mock->getLastRequest()?->getUri())->toBe('https://example.com/ping?api_key=vault:OPENAI_API_KEY')
        ->and((string) $mock->getLastRequest()?->getBody())->toBe('vault:OPENAI_API_KEY');
});

it('fails clearly when placeholders are used while the vault is disabled', function (): void {
    vaultHttp(new MockHandler, enabled: false)
        ->withHeaders(['Authorization' => 'Bearer vault:OPENAI_API_KEY'])
        ->get('https://example.com');
})->throws(RuntimeException::class, 'vault is disabled');

it('surfaces vault server validation errors', function (): void {
    $mock = new MockHandler([
        new Psr7Response(422, ['Content-Type' => 'application/json'], json_encode([
            'message' => 'The request contained vault:OPENAI_API_KEY, but no secret exists for that name.',
        ], JSON_THROW_ON_ERROR)),
    ]);

    vaultHttp($mock)->withToken('vault:OPENAI_API_KEY')->get('https://example.com');
})->throws(RuntimeException::class, 'no secret exists');

it('surfaces vault server connectivity failures', function (): void {
    $mock = new MockHandler([
        new ConnectException('Connection refused', new Psr7Request('POST', 'http://127.0.0.1:3859/')),
    ]);

    vaultHttp($mock)->withToken('vault:OPENAI_API_KEY')->get('https://example.com');
})->throws(RuntimeException::class, 'vault server is unavailable');

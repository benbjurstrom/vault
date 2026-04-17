<?php

declare(strict_types=1);

use Laravel\Vault\Server\ForwardedRequest;

it('builds a request from a payload', function (): void {
    $request = ForwardedRequest::fromPayload([
        'method' => 'post',
        'url' => 'https://example.com/v1/test',
        'headers' => [
            'authorization' => 'Bearer token',
            'x-test' => ['a', 'b'],
        ],
        'body_base64' => base64_encode('payload'),
        'timeout_ms' => 1500,
    ]);

    expect($request->method)->toBe('POST')
        ->and($request->headers['Authorization'][0])->toBe('Bearer token')
        ->and($request->headers['X-Test'])->toBe(['a', 'b'])
        ->and($request->body)->toBe('payload')
        ->and($request->timeout)->toBe(1500)
        ->and($request->host())->toBe('example.com');
});

it('rejects an invalid body encoding', function (): void {
    ForwardedRequest::fromPayload([
        'method' => 'GET',
        'url' => 'https://example.com',
        'body_base64' => 'not-base64',
    ]);
})->throws(RuntimeException::class, 'invalid base64');

it('rejects non-http schemes', function (): void {
    ForwardedRequest::fromPayload([
        'method' => 'GET',
        'url' => 'file:///etc/passwd',
        'body_base64' => '',
    ]);
})->throws(RuntimeException::class, 'URL is invalid');

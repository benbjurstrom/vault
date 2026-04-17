<?php

declare(strict_types=1);

use Laravel\Vault\Server\ForwardedRequest;
use Laravel\Vault\Server\Rewriter;

it('rewrites headers and leaves the URL and body unchanged', function (): void {
    $vault = testVault();
    $vault->put('OPENAI_API_KEY', 'sk-test-secret', ['api.openai.com']);

    $rewriter = new Rewriter(testResolver($vault));

    $request = new ForwardedRequest(
        method: 'POST',
        url: 'https://api.openai.com/v1/responses?api_key=vault:OPENAI_API_KEY',
        headers: [
            'Authorization' => ['Bearer vault:OPENAI_API_KEY'],
            'Content-Type' => ['application/json'],
        ],
        body: json_encode(['token' => 'vault:OPENAI_API_KEY'], JSON_THROW_ON_ERROR),
        timeout: 1000,
    );

    $rewritten = $rewriter->rewrite($request);

    expect($rewritten->headers['Authorization'][0])->toBe('Bearer sk-test-secret');
    expect($rewritten->url)->toBe('https://api.openai.com/v1/responses?api_key=vault:OPENAI_API_KEY');
    expect($rewritten->body)->toBe(json_encode(['token' => 'vault:OPENAI_API_KEY'], JSON_THROW_ON_ERROR));
});

it('fails when a placeholder is used against an unallowed host', function (): void {
    $vault = testVault();
    $vault->put('OPENAI_API_KEY', 'sk-test-secret', ['api.openai.com']);

    $rewriter = new Rewriter(testResolver($vault));

    $rewriter->rewrite(new ForwardedRequest(
        method: 'GET',
        url: 'https://evil.com',
        headers: ['Authorization' => ['Bearer vault:OPENAI_API_KEY']],
        body: '',
        timeout: 1000,
    ));
})->throws(RuntimeException::class, 'not an allowed host');

it('fails when a placeholder references an unknown secret', function (): void {
    $vault = testVault();

    $rewriter = new Rewriter(testResolver($vault));

    $rewriter->rewrite(new ForwardedRequest(
        method: 'GET',
        url: 'https://api.openai.com',
        headers: ['Authorization' => ['Bearer vault:MISSING']],
        body: '',
        timeout: 1000,
    ));
})->throws(RuntimeException::class, 'no secret exists');

it('does not rewrite body placeholders', function (): void {
    $vault = testVault();
    $vault->put('OPENAI_API_KEY', 'sk-test-secret', ['api.openai.com']);

    $rewriter = new Rewriter(testResolver($vault));
    $body = json_encode(['token' => 'vault:OPENAI_API_KEY'], JSON_THROW_ON_ERROR);

    $rewritten = $rewriter->rewrite(new ForwardedRequest(
        method: 'POST',
        url: 'https://api.openai.com/upload',
        headers: ['Authorization' => ['Bearer vault:OPENAI_API_KEY']],
        body: $body,
        timeout: 1000,
    ));

    expect($rewritten->headers['Authorization'][0])->toBe('Bearer sk-test-secret')
        ->and($rewritten->body)->toBe($body);
});

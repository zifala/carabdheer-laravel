<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Zifala\Carabdheer\Security\Rules;

$signature = ['code' => 'sqli-custom', 'category' => 'sqli', 'severity' => 'high', 'target' => 'input', 'match' => 'regex', 'pattern' => 'drop\s+database'];

test('rules come from the rules api next to the ingest url and keep the etag', function () use ($signature) {
    Http::fake(['carabdheer.test/api/v1/rules' => Http::response(['version' => '20261113.1', 'signatures' => [$signature, ['code' => 'bad', 'pattern' => '(']]], 200, ['ETag' => '"v1"'])]);

    expect(app(Rules::class)->signatures())->toBe([$signature])
        ->and(Cache::get(Rules::CACHE_KEY)['etag'])->toBe('"v1"');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://carabdheer.test/api/v1/rules'
        && $request->hasHeader('Authorization', 'Bearer crb_testkey0000000000000000000000000000000'));
});

test('an expired set is revalidated with If-None-Match and kept on 304', function () use ($signature) {
    Cache::forever(Rules::CACHE_KEY, ['etag' => '"v1"', 'signatures' => [$signature], 'expires_at' => time() - 1]);
    Http::fake(['carabdheer.test/api/v1/rules' => Http::response(null, 304)]);

    expect(app(Rules::class)->signatures())->toBe([$signature])
        ->and(Cache::get(Rules::CACHE_KEY)['expires_at'])->toBeGreaterThan(time() + 21000);
    Http::assertSent(fn (Request $request) => $request->hasHeader('If-None-Match', '"v1"'));
});

test('a fresh cached set is used without a request', function () use ($signature) {
    Cache::forever(Rules::CACHE_KEY, ['etag' => '"v1"', 'signatures' => [$signature], 'expires_at' => time() + 600]);
    Http::fake();

    expect(app(Rules::class)->signatures())->toBe([$signature]);
    Http::assertNothingSent();
});

test('the last good set survives a failed fetch', function () use ($signature) {
    Cache::forever(Rules::CACHE_KEY, ['etag' => '"v1"', 'signatures' => [$signature], 'expires_at' => time() - 1]);
    Http::fake(fn () => throw new ConnectionException('down'));

    expect(app(Rules::class)->signatures())->toBe([$signature]);
});

test('with nothing cached a failed fetch falls back to the built-in set', function () {
    Http::fake(['carabdheer.test/*' => Http::response('oops', 500)]);

    $rules = app(Rules::class)->signatures();

    expect($rules)->toBe(app(Rules::class)->builtIn())
        ->and(collect($rules)->pluck('category')->unique()->all())->toContain('sqli', 'xss', 'traversal', 'rce', 'lfi', 'scanner', 'upload');
});

test('every built-in regex compiles and stays fast on a long hostile value', function () {
    $value = str_repeat("<a ' or union /* ../ \$( ", 400);

    foreach (app(Rules::class)->builtIn() as $rule) {
        $start = microtime(true);
        $result = $rule['match'] === 'regex' ? preg_match(Rules::compile($rule['pattern']), $value) : 0;

        expect($result)->not->toBeFalse()->and(microtime(true) - $start)->toBeLessThan(0.05);
    }
});

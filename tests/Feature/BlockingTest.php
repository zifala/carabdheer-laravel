<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Zifala\Carabdheer\Buffer;

function fakeRules(string $mode, array $ips = [], int $status = 200): void
{
    Http::fake([
        'carabdheer.test/api/v1/rules' => Http::response($status === 200 ? [
            'version' => 'v1',
            'signatures' => [['code' => 'sqli-tautology', 'category' => 'sqli', 'severity' => 'high', 'target' => 'input', 'match' => 'word', 'pattern' => 'or 1=1']],
            'block' => ['mode' => $mode, 'ips' => $ips],
        ] : 'down', $status, ['ETag' => '"v1"']),
        'carabdheer.test/*' => Http::response(['accepted' => 1], 202),
    ]);
}

function blockedEvents(): array
{
    app(Buffer::class)->flush();

    return collect(sentEvents())->where('type', 'security')->where('kind', 'blocked')->values()->all();
}

test('attacks mode answers 403 to a high signature and reports it as blocked', function () {
    fakeRules('attacks');
    Route::post('/search', fn () => 'found');

    $this->post('/search', ['q' => "' or 1=1--"])->assertForbidden()->assertSee('Request blocked.');

    expect(blockedEvents())->toHaveCount(1)->and(blockedEvents()[0])->toMatchArray(['rule' => 'sqli-tautology', 'status' => 403]);
});

test('off mode and an unreachable Carabdheer never block', function (string $mode, int $status) {
    fakeRules($mode, [], $status);
    Route::post('/search', fn () => 'found');

    $this->post('/search', ['q' => "' or 1=1--"])->assertOk()->assertSee('found');
})->with([
    'off' => ['off', 200],
    'platform down' => ['attacks', 503],
]);

test('attacks and ips blocks a listed guest ip on web routes but not a signed-in user', function () {
    fakeRules('attacks_and_ips', ['203.0.113.7']);
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    Route::middleware('web')->get('/shop', fn () => 'shop');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get('/shop')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->get('/shop')->assertOk();
    $this->actingAs((new User)->forceFill(['id' => 5]))->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get('/shop')->assertOk();

    expect(collect(blockedEvents())->pluck('rule')->all())->toBe(['ip_block']);
});

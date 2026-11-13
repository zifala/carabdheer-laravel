<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Failed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Zifala\Carabdheer\Buffer;
use Zifala\Carabdheer\Security\SecurityReporter;

beforeEach(fn () => Http::fake(['carabdheer.test/*' => Http::response(['accepted' => 1], 202)]));

function securityEvents(): array
{
    app(Buffer::class)->flush();

    return collect(sentEvents())->where('type', 'security')->values()->all();
}

test('a sqli post is reported as a signature and the response is untouched', function () {
    Route::post('/search', fn () => response('found', 201, ['X-Shop' => 'yes']));

    $this->post('/search', ['q' => "' OR 1=1--"])->assertStatus(201)->assertSee('found')->assertHeader('X-Shop', 'yes');

    $event = collect(securityEvents())->firstWhere('category', 'sqli');
    expect($event)->toMatchArray(['kind' => 'signature', 'rule' => 'sqli-tautology', 'severity' => 'high', 'field' => 'q', 'method' => 'POST', 'path' => '/search', 'status' => 201])
        ->and($event['excerpt'])->toContain("' OR 1=1--")
        ->and(collect(securityEvents())->where('category', 'sqli'))->toHaveCount(1);
});

test('a match in a secret field carries no excerpt', function () {
    Route::post('/login', fn () => 'ok');

    $this->post('/login', ['email' => 'a@b.test', 'password' => "' OR 1=1--"])->assertOk();

    $event = collect(securityEvents())->firstWhere('category', 'sqli');
    expect($event['field'])->toBe('password')->and($event)->not->toHaveKey('excerpt');
});

test('a double extension upload is reported', function () {
    Route::post('/avatar', fn () => 'ok');

    $this->post('/avatar', ['photo' => UploadedFile::fake()->create('shell.php.jpg', 1, 'image/jpeg')])->assertOk();

    expect(collect(securityEvents())->firstWhere('kind', 'upload'))
        ->toMatchArray(['category' => 'upload', 'rule' => 'upload-double-extension', 'severity' => 'high', 'field' => 'photo', 'excerpt' => 'shell.php.jpg']);
});

test('a guest write answered 419 is an unauthorized write', function () {
    Route::post('/orders', fn () => abort(419));

    $this->post('/orders', ['item' => 'tea'])->assertStatus(419);

    expect(collect(securityEvents())->firstWhere('kind', 'unauthorized_write'))->toMatchArray(['status' => 419, 'severity' => 'medium', 'method' => 'POST']);
});

test('not found and scanner paths are reported', function () {
    $this->get('/.env', ['User-Agent' => 'sqlmap/1.8'])->assertNotFound();

    $events = collect(securityEvents());
    expect($events->pluck('kind')->all())->toContain('signature', 'not_found')
        ->and($events->firstWhere('rule', 'scanner-path-env'))->not->toBeNull()
        ->and($events->where('category', 'scanner'))->toHaveCount(1);
});

test('a clean request sends nothing and ignored paths are skipped', function () {
    config(['carabdheer.security.ignore_paths' => ['webhooks/*']]);
    Route::post('/webhooks/stripe', fn () => 'ok');
    Route::post('/notes', fn () => 'ok');

    $this->post('/webhooks/stripe', ['q' => "' OR 1=1--"])->assertOk();
    $this->post('/notes', ['body' => 'Tea at 5, then the 3 o\'clock call.'])->assertOk();

    expect(securityEvents())->toBe([]);
});

test('the watcher is off with security disabled', function () {
    config(['carabdheer.security.enabled' => false]);
    Route::post('/search', fn () => 'ok');

    $this->post('/search', ['q' => "' OR 1=1--"])->assertOk();

    expect(securityEvents())->toBe([]);
});

test('over the cap the rest becomes one dropped event with a count', function () {
    $reporter = app(SecurityReporter::class);

    foreach (range(1, SecurityReporter::PER_MINUTE + 5) as $i) {
        $reporter->report(['kind' => 'not_found', 'severity' => 'low', 'ip' => '10.0.0.1', 'method' => 'GET', 'path' => "/p{$i}", 'status' => 404]);
    }
    $reporter->reportDropped();

    $events = collect(securityEvents());
    expect($events->where('kind', 'not_found'))->toHaveCount(SecurityReporter::PER_MINUTE)
        ->and($events->where('kind', 'dropped')->values()->all())->toHaveCount(1)
        ->and($events->firstWhere('kind', 'dropped'))->toMatchArray(['count' => 5, 'ip' => '10.0.0.1', 'path' => '/p305']);
});

test('a failed login sends only the hash of the identifier', function () {
    event(new Failed('web', null, ['email' => 'Max@Example.com', 'password' => 'hunter22']));
    app(Buffer::class)->flush();

    $event = collect(sentEvents())->firstWhere('type', 'auth');
    expect($event)->toMatchArray(['outcome' => 'failed', 'identifier_hash' => hash('sha256', 'max@example.com')])
        ->and(json_encode($event))->not->toContain('example.com')->not->toContain('hunter22');
});

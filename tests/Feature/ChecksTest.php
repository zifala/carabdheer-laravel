<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Zifala\Carabdheer\DatabaseProbe;
use Zifala\Carabdheer\Dependencies;
use Zifala\Carabdheer\Posture;

test('posture fails app_debug in production', function () {
    $this->app['env'] = 'production';
    config(['app.debug' => true, 'app.url' => 'https://shop.test']);

    $checks = collect(app(Posture::class)->event()['checks'])->keyBy('code');

    expect($checks['app_debug'])->toMatchArray(['status' => 'fail', 'detail' => 'APP_DEBUG is true in production'])
        ->and($checks['https']['status'])->toBe('pass')
        ->and($checks->keys()->all())->toContain('app_env', 'app_key', 'session_secure_cookie', 'session_http_only', 'session_same_site', 'session_encrypt', 'cors_wildcard', 'debug_tools_public', 'env_file_public', 'storage_link', 'password_rules', 'trusted_proxies_wildcard', 'mail_encryption');
});

test('posture passes app_debug when debug is off', function () {
    $this->app['env'] = 'production';
    config(['app.debug' => false]);

    expect(collect(app(Posture::class)->event()['checks'])->firstWhere('code', 'app_debug')['status'])->toBe('pass');
});

test('dependencies are read from composer.lock and package-lock.json', function () {
    $this->app->setBasePath(__DIR__.'/../fixtures/app');

    $events = collect(app(Dependencies::class)->events())->keyBy('manager');

    expect($events['composer']['packages'])->toBe([
        ['name' => 'laravel/framework', 'version' => 'v12.10.0'],
        ['name' => 'guzzlehttp/guzzle', 'version' => '7.9.2'],
        ['name' => 'pestphp/pest', 'version' => 'v4.1.0'],
    ])->and($events['npm']['packages'])->toBe([
        ['name' => 'axios', 'version' => '1.7.4'],
        ['name' => '@inertiajs/react', 'version' => '2.0.0'],
    ])->and(app(Dependencies::class)->events(onlyWhenChanged: true))->toBe([]);
});

test('pnpm-lock.yaml packages are read by name and version', function () {
    $this->app->setBasePath(__DIR__.'/../fixtures/pnpm');

    expect(app(Dependencies::class)->events()[0])->toBe(['type' => 'dependencies', 'manager' => 'npm', 'packages' => [
        ['name' => '@babel/core', 'version' => '7.24.0'],
        ['name' => 'react', 'version' => '18.3.1'],
    ]]);
});

test('db_probe on sqlite returns tables with rows and last insert time', function () {
    config(['database.default' => 'probe', 'database.connections.probe' => ['driver' => 'sqlite', 'database' => ':memory:']]);
    Schema::create('orders', function ($table) {
        $table->id();
        $table->timestamps();
    });
    Schema::create('migrations', fn ($table) => $table->id());
    DB::table('orders')->insert([
        ['created_at' => '2026-11-12 08:00:00', 'updated_at' => '2026-11-12 09:00:00'],
        ['created_at' => '2026-11-13 10:00:00', 'updated_at' => '2026-11-13 10:30:00'],
    ]);

    $probe = app(DatabaseProbe::class)->read();

    expect($probe)->toMatchArray(['type' => 'db_probe', 'connection' => 'probe', 'engine' => 'sqlite'])
        ->and($probe['latency_ms'])->toBeInt()
        ->and($probe['last_query_at'])->toBeString()
        ->and($probe['tables'])->toBe([[
            'name' => 'orders',
            'rows' => 2,
            'last_insert_at' => '2026-11-13T10:00:00+00:00',
            'last_update_at' => '2026-11-13T10:30:00+00:00',
        ]]);
});

test('db_probe honours the configured table list', function () {
    config(['database.default' => 'probe', 'database.connections.probe' => ['driver' => 'sqlite', 'database' => ':memory:'], 'carabdheer.probe.tables' => ['migrations']]);
    Schema::create('orders', fn ($table) => $table->id());
    Schema::create('migrations', fn ($table) => $table->id());

    expect(collect(app(DatabaseProbe::class)->read()['tables'])->pluck('name')->all())->toBe(['migrations']);
});

test('the scheduler runs the probe, posture, dependencies and rules', function () {
    $events = collect(app(Schedule::class)->events())->mapWithKeys(fn ($e) => [$e->description => $e->expression]);

    expect($events->all())->toMatchArray([
        'carabdheer:db-probe' => '*/5 * * * *',
        'carabdheer:posture' => '0 0 * * *',
        'carabdheer:dependencies' => '0 0 * * *',
        'carabdheer:dependencies-changed' => '*/5 * * * *',
        'carabdheer:rules' => '0 * * * *',
    ]);
});

<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Zifala\Carabdheer\Buffer;

require_once __DIR__.'/../fixtures/spatie-events.php';

final class WatchedOrder extends Model
{
    protected $table = 'orders';

    protected $guarded = [];

    public $timestamps = false;
}

final class WatchedRole extends Model
{
    protected $table = 'roles';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Http::fake(['carabdheer.test/*' => Http::response(['accepted' => 1], 202)]);
    config(['database.default' => 'watch', 'database.connections.watch' => ['driver' => 'sqlite', 'database' => ':memory:'], 'permission.models.role' => WatchedRole::class]);
    Schema::create('orders', function ($table) {
        $table->id();
        $table->integer('n')->default(1);
    });
    Schema::create('roles', function ($table) {
        $table->id();
        $table->string('name');
    });
});

function flushWatch(): array
{
    app(Buffer::class)->flush();

    return sentEvents();
}

test('giving and taking a role sends privilege events with names from ids', function () {
    $admin = WatchedRole::query()->create(['name' => 'admin']);
    $user = WatchedOrder::query()->create();

    event(new RoleAttachedEvent($user, [$admin->id]));
    event(new RoleDetachedEvent($user, [$admin]));

    $events = collect(flushWatch())->where('type', 'privilege')->values();
    expect($events)->toHaveCount(2)
        ->and($events[0])->toMatchArray(['action' => 'role_added', 'name' => 'admin', 'subject' => ['id' => (string) $user->id]])
        ->and($events[1])->toMatchArray(['action' => 'role_removed', 'name' => 'admin'])
        ->and(config('permission.events_enabled'))->toBeTrue();
});

test('deleting 150 records in one request sends one mass action, 50 sends none', function () {
    Route::delete('orders/bulk', function () {
        WatchedOrder::query()->insert(array_fill(0, 200, ['n' => 1]));
        WatchedOrder::query()->limit((int) request('n'))->get()->each->delete();

        return response()->noContent();
    });

    $this->delete('orders/bulk?n=150')->assertNoContent();
    $mass = collect(sentEvents())->where('type', 'mass_action')->values();
    expect($mass)->toHaveCount(1)->and($mass[0])->toMatchArray(['model' => WatchedOrder::class, 'action' => 'deleted', 'count' => 150, 'route' => 'orders/bulk']);

    Http::fake(['carabdheer.test/*' => Http::response(['accepted' => 1], 202)]);
    $this->delete('orders/bulk?n=50')->assertNoContent();
    expect(collect(sentEvents())->where('type', 'mass_action'))->toBeEmpty();
});

test('a job deleting 120 records sends one mass action with the job name', function () {
    config(['queue.default' => 'sync']);
    WatchedOrder::query()->insert(array_fill(0, 120, ['n' => 1]));

    dispatch(fn () => WatchedOrder::query()->get()->each->delete());

    $mass = collect(sentEvents())->firstWhere('type', 'mass_action');
    expect($mass)->not->toBeNull()->and($mass['count'])->toBe(120)->and($mass)->toHaveKey('job');
});

test('watch off sends no privilege or mass action events', function () {
    config(['carabdheer.watch.enabled' => false]);
    $this->refreshApplication();
    config(['database.default' => 'watch', 'database.connections.watch' => ['driver' => 'sqlite', 'database' => ':memory:']]);
    Schema::create('orders', function ($table) {
        $table->id();
        $table->integer('n')->default(1);
    });
    WatchedOrder::query()->insert(array_fill(0, 120, ['n' => 1]));

    WatchedOrder::query()->get()->each->delete();
    event(new RoleAttachedEvent(new WatchedOrder, ['admin']));

    expect(collect(flushWatch())->whereIn('type', ['privilege', 'mass_action']))->toBeEmpty();
});

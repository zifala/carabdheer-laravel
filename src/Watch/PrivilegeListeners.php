<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Watch;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use Zifala\Carabdheer\Buffer;

final class PrivilegeListeners
{
    private const EVENTS = [
        'Spatie\Permission\Events\RoleAttachedEvent' => ['role_added', 'rolesOrIds', 'role'],
        'Spatie\Permission\Events\RoleDetachedEvent' => ['role_removed', 'rolesOrIds', 'role'],
        'Spatie\Permission\Events\PermissionAttachedEvent' => ['permission_added', 'permissionsOrIds', 'permission'],
        'Spatie\Permission\Events\PermissionDetachedEvent' => ['permission_removed', 'permissionsOrIds', 'permission'],
    ];

    public function __construct(private readonly Buffer $buffer) {}

    public function subscribe(Dispatcher $events): void
    {
        if (! config('carabdheer.watch.enabled', true) || ! class_exists('Spatie\Permission\Events\RoleAttachedEvent')) {
            return;
        }

        config(['permission.events_enabled' => true]);

        foreach (self::EVENTS as $class => [$action, $property, $kind]) {
            $events->listen($class, fn (object $event) => $this->record($action, $event->model ?? null, $event->{$property} ?? [], $kind));
        }
    }

    private function record(string $action, mixed $model, mixed $given, string $kind): void
    {
        try {
            $user = auth()->id();
            $base = array_filter([
                'type' => 'privilege',
                'action' => $action,
                'subject' => $model instanceof Model ? ['id' => (string) $model->getKey()] : null,
                'user' => $user !== null ? ['id' => (string) $user] : null,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
            ], fn (mixed $value): bool => $value !== null);

            foreach ($this->names($given, $kind) as $name) {
                $this->buffer->push([...$base, 'name' => mb_substr($name, 0, 128)]);
            }
        } catch (Throwable) {
            return;
        }
    }

    /** @return list<string> */
    private function names(mixed $given, string $kind): array
    {
        $items = is_iterable($given) ? collect($given)->all() : [$given];
        $names = array_values(array_filter(array_map(fn (mixed $item): ?string => is_object($item) && isset($item->name) ? (string) $item->name : null, $items)));
        $ids = array_values(array_filter($items, fn (mixed $item): bool => is_int($item) || is_string($item)));
        $modelClass = config("permission.models.{$kind}");

        if ($ids !== [] && is_string($modelClass) && class_exists($modelClass)) {
            $names = [...$names, ...array_map('strval', $modelClass::query()->whereKey($ids)->pluck('name')->all())];
        }

        return array_values($names);
    }
}

<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Watch;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Throwable;
use Zifala\Carabdheer\Buffer;

final class MassActions
{
    /** @var array<string, int> */
    private array $counts = [];

    private ?string $job = null;

    public function __construct(private readonly Buffer $buffer) {}

    public function subscribe(Dispatcher $events): void
    {
        if (! config('carabdheer.watch.enabled', true)) {
            return;
        }

        foreach (['created', 'updated', 'deleted'] as $action) {
            $events->listen("eloquent.{$action}: *", fn (string $name) => $this->count($action, trim(substr($name, strlen("eloquent.{$action}:")))));
        }

        $events->listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->counts = [];
            $this->job = $event->job->resolveName();
        });
        $events->listen(JobProcessed::class, fn () => $this->report());
        $events->listen(JobFailed::class, fn () => $this->report());
    }

    public function report(): void
    {
        try {
            $threshold = max(1, (int) config('carabdheer.watch.mass_threshold', 100));
            $user = auth()->id();
            $route = request()->route();
            $where = match (true) {
                $this->job !== null => ['job' => mb_substr($this->job, 0, 255)],
                $route !== null => ['route' => mb_substr($route->uri(), 0, 255)],
                default => [],
            };

            foreach ($this->counts as $key => $count) {
                if ($count >= $threshold) {
                    [$action, $model] = explode('|', $key, 2);
                    $this->buffer->push(array_filter([
                        'type' => 'mass_action', 'model' => mb_substr($model, 0, 128), 'action' => $action, 'count' => $count, ...$where,
                        'user' => $user !== null ? ['id' => (string) $user] : null,
                    ], fn (mixed $value): bool => $value !== null));
                }
            }
        } catch (Throwable) {
            return;
        } finally {
            $this->counts = [];
            $this->job = null;
        }
    }

    private function count(string $action, string $model): void
    {
        if (in_array($model, (array) config('carabdheer.watch.ignore_models', []), true)) {
            return;
        }

        $key = "{$action}|{$model}";
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }
}

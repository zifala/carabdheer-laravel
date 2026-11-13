<?php

declare(strict_types=1);

namespace Zifala\Carabdheer;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class LastQuery
{
    private const STAMP_SECONDS = 10;

    /** @var array<string, int> */
    private array $stampedAt = [];

    private bool $paused = false;

    public function __construct(private readonly Client $client) {}

    public function stamp(string $connection): void
    {
        if ($this->paused || ! $this->client->enabled() || ($this->stampedAt[$connection] ?? 0) > time() - self::STAMP_SECONDS) {
            return;
        }

        $this->stampedAt[$connection] = time();

        try {
            if (Cache::add("carabdheer:query-stamp:{$connection}", true, self::STAMP_SECONDS)) {
                Cache::forever("carabdheer:last-query-at:{$connection}", now()->toIso8601String());
            }
        } catch (Throwable) {
            return;
        }
    }

    public function at(string $connection): ?string
    {
        $at = Cache::get("carabdheer:last-query-at:{$connection}");

        return is_string($at) ? $at : null;
    }

    public function unstamped(Closure $callback): mixed
    {
        $this->paused = true;

        try {
            return $callback();
        } finally {
            $this->paused = false;
        }
    }
}

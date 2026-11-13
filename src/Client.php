<?php

declare(strict_types=1);

namespace Zifala\Carabdheer;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class Client
{
    public const VERSION = '1.3.0';

    public function __construct(
        private readonly ?string $key,
        private readonly string $url,
        private readonly int $timeout,
    ) {}

    public function enabled(): bool
    {
        return is_string($this->key) && str_starts_with($this->key, 'crb_');
    }

    /** @param  list<array<string, mixed>>  $events */
    public function send(array $events): ?int
    {
        if (! $this->enabled() || $events === []) {
            return null;
        }

        try {
            return $this->http()->post($this->url, ['events' => array_slice($events, 0, 100)])->status();
        } catch (Throwable) {
            return null;
        }
    }

    public function rules(?string $etag): ?Response
    {
        if (! $this->enabled()) {
            return null;
        }

        try {
            return $this->http()->withHeaders(array_filter(['If-None-Match' => $etag]))->get($this->rulesUrl());
        } catch (Throwable) {
            return null;
        }
    }

    public function rulesUrl(): string
    {
        return Str::beforeLast(rtrim($this->url, '/'), '/ingest').'/rules';
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) $this->key)
            ->withUserAgent('carabdheer-laravel/'.self::VERSION)
            ->acceptJson()
            ->timeout($this->timeout)
            ->connectTimeout($this->timeout);
    }
}

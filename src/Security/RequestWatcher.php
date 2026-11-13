<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Zifala\Carabdheer\Client;

final class RequestWatcher
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private const GUEST_WRITE_STATUSES = [401, 403, 419, 405];

    public function __construct(private readonly Client $client, private readonly Inspector $inspector, private readonly SecurityReporter $reporter, private readonly Rules $rules) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $watching = $this->safely(fn (): bool => $this->watching($request)) === true;
        $hits = $watching ? $this->safely(fn (): array => $this->inspector->inspect($request)) ?? [] : [];
        $stop = $watching ? $this->safely(fn (): ?array => $this->blocking($hits)) : null;

        if (is_array($stop)) {
            $response = Blocked::response($request);
            $this->safely(fn () => $this->report($request, $response, [[...$stop, 'kind' => 'blocked']], false));

            return $response;
        }

        $response = $next($request);

        if ($watching) {
            $this->safely(fn () => $this->report($request, $response, $hits));
        }

        return $response;
    }

    /**
     * @param  list<array<string, mixed>>  $hits
     * @return array<string, mixed>|null
     */
    private function blocking(array $hits): ?array
    {
        if ($this->rules->block()['mode'] === 'off') {
            return null;
        }

        foreach ($hits as $hit) {
            if (($hit['severity'] ?? null) === 'high' && in_array($hit['kind'] ?? null, ['signature', 'upload'], true)) {
                return $hit;
            }
        }

        return null;
    }

    private function watching(Request $request): bool
    {
        $ignored = array_map(fn (mixed $path): string => ltrim((string) $path, '/'), (array) config('carabdheer.security.ignore_paths', []));

        return $this->client->enabled() && (bool) config('carabdheer.security.enabled', true) && ($ignored === [] || ! $request->is(...$ignored));
    }

    /** @param  list<array<string, mixed>>  $hits */
    private function report(Request $request, mixed $response, array $hits, bool $afterResponse = true): void
    {
        $status = $response instanceof Response ? $response->getStatusCode() : null;
        $user = $this->safely(fn (): mixed => $request->user());
        $base = [
            'ip' => $request->ip() ?? '0.0.0.0',
            'method' => $request->method(),
            'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 2048),
            'status' => $status,
            'user_agent' => $request->userAgent() !== null ? mb_substr($request->userAgent(), 0, 512) : null,
            'user' => is_object($user) && method_exists($user, 'getAuthIdentifier') ? ['id' => (string) $user->getAuthIdentifier()] : null,
        ];

        $after = $afterResponse && $status !== null ? $this->afterResponse($request->method(), $status, $user === null) : null;

        foreach ($after !== null ? [...$hits, $after] : $hits as $hit) {
            $this->reporter->report([...$base, ...$hit]);
        }
    }

    /** @return array<string, string>|null */
    private function afterResponse(string $method, int $status, bool $guest): ?array
    {
        return match (true) {
            $guest && in_array($method, self::WRITE_METHODS, true) && in_array($status, self::GUEST_WRITE_STATUSES, true) => ['kind' => 'unauthorized_write', 'severity' => 'medium'],
            $status === 404 => ['kind' => 'not_found', 'severity' => 'low'],
            $status === 403 => ['kind' => 'denied', 'severity' => 'low'],
            $status === 429 => ['kind' => 'throttled', 'severity' => 'low'],
            default => null,
        };
    }

    private function safely(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return null;
        }
    }
}

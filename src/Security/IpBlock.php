<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class IpBlock
{
    public function __construct(private readonly Rules $rules, private readonly SecurityReporter $reporter) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($this->blocks($request)) {
            $response = Blocked::response($request);
            $this->reporter->report(['kind' => 'blocked', 'category' => 'other', 'rule' => 'ip_block', 'severity' => 'medium', 'ip' => $request->ip(), 'method' => $request->method(), 'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 2048), 'status' => 403]);

            return $response;
        }

        return $next($request);
    }

    private function blocks(Request $request): bool
    {
        try {
            $ignored = array_map(fn (mixed $path): string => ltrim((string) $path, '/'), (array) config('carabdheer.security.ignore_paths', []));

            if (! config('carabdheer.security.enabled', true) || ($ignored !== [] && $request->is(...$ignored)) || $request->user() !== null) {
                return false;
            }

            $block = $this->rules->block();

            return $block['mode'] === 'attacks_and_ips' && in_array((string) $request->ip(), $block['ips'], true);
        } catch (Throwable) {
            return false;
        }
    }
}

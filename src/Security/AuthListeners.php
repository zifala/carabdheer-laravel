<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;
use Zifala\Carabdheer\Buffer;

final class AuthListeners
{
    private const IDENTIFIER_FIELDS = ['email', 'username', 'login', 'phone', 'name'];

    public function __construct(private readonly Buffer $buffer) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $e) => $this->push('login', $e->user, $this->tried(request()->all()) ?? data_get($e->user, 'email')));
        $events->listen(Failed::class, fn (Failed $e) => $this->push('failed', $e->user, $this->tried((array) $e->credentials)));
        $events->listen(Lockout::class, fn (Lockout $e) => $this->push('lockout', null, $this->tried($e->request->all())));
        $events->listen(PasswordReset::class, fn (PasswordReset $e) => $this->push('password_reset', $e->user, data_get($e->user, 'email')));
        $events->listen(Logout::class, fn (Logout $e) => $this->push('logout', $e->user, data_get($e->user, 'email')));
    }

    private function push(string $outcome, mixed $user, mixed $identifier): void
    {
        try {
            if (! config('carabdheer.security.enabled', true)) {
                return;
            }

            $request = request();

            $this->buffer->push(array_filter([
                'type' => 'auth',
                'outcome' => $outcome,
                'ip' => $request->ip() ?? '0.0.0.0',
                'user_agent' => $request->userAgent() !== null ? mb_substr($request->userAgent(), 0, 512) : null,
                'user' => is_object($user) && method_exists($user, 'getAuthIdentifier') ? ['id' => (string) $user->getAuthIdentifier()] : null,
                'identifier_hash' => is_scalar($identifier) && trim((string) $identifier) !== '' ? hash('sha256', mb_strtolower(trim((string) $identifier))) : null,
            ], fn (mixed $value): bool => $value !== null));
        } catch (Throwable) {
            return;
        }
    }

    /** @param  array<array-key, mixed>  $credentials */
    private function tried(array $credentials): ?string
    {
        foreach (self::IDENTIFIER_FIELDS as $field) {
            if (is_string($credentials[$field] ?? null) && $credentials[$field] !== '') {
                return $credentials[$field];
            }
        }

        return null;
    }
}

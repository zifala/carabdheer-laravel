<?php

declare(strict_types=1);

namespace Zifala\Carabdheer;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use ReflectionMethod;
use Throwable;

final class Posture
{
    private const LOCAL_MAIL_HOSTS = ['127.0.0.1', 'localhost', 'mailpit', 'mailhog', 'mailtrap'];

    /** @return array<string, mixed> */
    public function event(): array
    {
        $checks = [];

        foreach ($this->checks() as $code => [$status, $detail]) {
            $checks[] = array_filter(['code' => $code, 'status' => $status, 'detail' => $detail !== null ? mb_substr($detail, 0, 255) : null], fn (mixed $value): bool => $value !== null);
        }

        return ['type' => 'posture', 'checks' => $checks];
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    private function checks(): array
    {
        $environment = (string) app()->environment();
        $bad = $environment === 'local' ? 'warn' : 'fail';
        $sameSite = strtolower((string) config('session.same_site'));
        $wildcardOrigin = in_array('*', (array) config('cors.allowed_origins', []), true);
        $tools = $this->publicDebugTools();
        $minimum = $this->passwordMinimum();

        return [
            'app_debug' => config('app.debug') && $environment !== 'local' ? ['fail', "APP_DEBUG is true in {$environment}"] : ['pass', null],
            'app_env' => $environment === 'production' ? ['pass', null] : ['warn', "APP_ENV is {$environment}"],
            'app_key' => filled(config('app.key')) ? ['pass', null] : ['fail', 'APP_KEY is empty'],
            'https' => parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https' ? ['pass', null] : [$bad, 'APP_URL is not https'],
            'session_secure_cookie' => config('session.secure') === true ? ['pass', null] : [$bad, 'SESSION_SECURE_COOKIE is not true'],
            'session_http_only' => config('session.http_only', true) ? ['pass', null] : ['fail', 'session cookie readable from JavaScript'],
            'session_same_site' => match ($sameSite) {
                'lax', 'strict' => ['pass', null],
                'none' => [$bad, 'same_site is none'],
                default => ['warn', 'same_site is not set'],
            },
            'session_encrypt' => config('session.encrypt') ? ['pass', null] : ['warn', 'session data is not encrypted'],
            'cors_wildcard' => match (true) {
                $wildcardOrigin && config('cors.supports_credentials') => ['fail', 'any origin allowed with credentials'],
                $wildcardOrigin => ['warn', 'any origin allowed'],
                default => ['pass', null],
            },
            'debug_tools_public' => $tools === [] ? ['pass', null] : [$bad, 'open to guests: '.implode(', ', $tools)],
            'env_file_public' => is_file(public_path('.env')) ? ['fail', 'public/.env exists'] : ['pass', null],
            'storage_link' => file_exists(public_path('storage')) || ! is_dir(storage_path('app/public')) ? ['pass', null] : ['warn', 'public/storage link missing'],
            'password_rules' => $minimum >= 12 ? ['pass', null] : [$bad, "minimum password length is {$minimum}"],
            'trusted_proxies_wildcard' => $this->trustsAllProxies() ? ['warn', 'all proxies trusted'] : ['pass', null],
            'mail_encryption' => $this->mailEncrypted() ? ['pass', null] : [$bad, 'SMTP without TLS'],
        ];
    }

    /** @return list<string> */
    private function publicDebugTools(): array
    {
        $guest = Request::create('/');
        $tools = [];

        /** @var array<string, string> $gates */
        $gates = ['telescope' => 'Laravel\Telescope\Telescope', 'horizon' => 'Laravel\Horizon\Horizon'];

        foreach ($gates as $tool => $class) {
            $check = [$class, 'check'];

            if (is_callable($check) && config("{$tool}.enabled", true) && rescue(fn (): mixed => $check($guest), false, false)) {
                $tools[] = $tool;
            }
        }

        if (class_exists('Laravel\Pulse\Pulse') && config('pulse.enabled', true) && rescue(fn (): bool => Gate::forUser(null)->allows('viewPulse'), false, false)) {
            $tools[] = 'pulse';
        }

        if (class_exists('Barryvdh\Debugbar\ServiceProvider') && (config('debugbar.enabled') ?? config('app.debug'))) {
            $tools[] = 'debugbar';
        }

        return $tools;
    }

    private function passwordMinimum(): int
    {
        try {
            return (int) (Password::defaults()->appliedRules()['min'] ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private function trustsAllProxies(): bool
    {
        try {
            $middleware = app(TrustProxies::class);
            $proxies = (new ReflectionMethod($middleware, 'proxies'))->invoke($middleware);

            return in_array($proxies, ['*', '**'], true) || (is_array($proxies) && array_intersect($proxies, ['*', '**', '0.0.0.0/0']) !== []);
        } catch (Throwable) {
            return false;
        }
    }

    private function mailEncrypted(): bool
    {
        $mailer = (array) config('mail.mailers.'.config('mail.default'), []);

        if (($mailer['transport'] ?? null) !== 'smtp' || in_array($mailer['host'] ?? null, self::LOCAL_MAIL_HOSTS, true)) {
            return true;
        }

        return ($mailer['scheme'] ?? null) === 'smtps'
            || in_array($mailer['encryption'] ?? null, ['tls', 'ssl'], true)
            || in_array((int) ($mailer['port'] ?? 0), [465, 587], true);
    }
}

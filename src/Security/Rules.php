<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Illuminate\Support\Facades\Cache;
use Throwable;
use Zifala\Carabdheer\Client;

final class Rules
{
    public const CACHE_KEY = 'carabdheer:rules';

    private const FRESH_SECONDS = 21600;

    private const RETRY_SECONDS = 300;

    private const CATEGORIES = ['sqli', 'xss', 'traversal', 'rce', 'lfi', 'scanner', 'bad_bot', 'upload', 'auth', 'other'];

    private const TARGETS = ['input', 'path', 'user_agent', 'upload_name'];

    /** @var list<array<string, string>>|null */
    private ?array $signatures = null;

    private int $expiresAt = 0;

    /** @var array{mode: string, ips: list<string>} */
    private array $block = BlockList::OFF;

    public function __construct(private readonly Client $client) {}

    /** @return list<array<string, string>> */
    public function signatures(): array
    {
        $this->load();

        return $this->signatures !== null && $this->signatures !== [] ? $this->signatures : $this->builtIn();
    }

    /** @return array{mode: string, ips: list<string>} */
    public function block(): array
    {
        $this->load();

        return $this->block;
    }

    private function load(): void
    {
        if ($this->signatures === null || $this->expiresAt <= time()) {
            $cached = $this->cached();
            $this->signatures = $cached['signatures'];
            $this->block = BlockList::from($cached['block'] ?? null);
            $this->expiresAt = $cached['expires_at'];
        }
    }

    /** @return list<array<string, string>> */
    public function builtIn(): array
    {
        return $this->valid(require __DIR__.'/../../resources/rules.php');
    }

    public static function compile(string $pattern): string
    {
        return "\x01".str_replace("\x01", '', $pattern)."\x01i";
    }

    /** @return array{etag: ?string, signatures: list<array<string, string>>, block?: mixed, expires_at: int} */
    private function cached(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            /** @var array{etag: ?string, signatures: list<array<string, string>>, block?: mixed, expires_at: int}|null $previous */
            $previous = is_array($cached) && isset($cached['signatures'], $cached['expires_at']) ? $cached : null;

            if ($previous !== null && $previous['expires_at'] > time()) {
                return $previous;
            }

            $fresh = $this->fetch($previous);
            Cache::forever(self::CACHE_KEY, $fresh);

            return $fresh;
        } catch (Throwable) {
            return ['etag' => null, 'signatures' => [], 'block' => BlockList::OFF, 'expires_at' => time() + self::RETRY_SECONDS];
        }
    }

    /**
     * @param  array{etag: ?string, signatures: list<array<string, string>>, block?: mixed, expires_at: int}|null  $previous
     * @return array{etag: ?string, signatures: list<array<string, string>>, block?: mixed, expires_at: int}
     */
    private function fetch(?array $previous): array
    {
        $response = $this->client->rules($previous['etag'] ?? null);

        if ($response?->status() === 304 && $previous !== null) {
            return [...$previous, 'expires_at' => time() + self::FRESH_SECONDS];
        }

        $signatures = $response?->successful() ? $this->valid($response->json('signatures')) : [];

        if ($response !== null && $signatures !== []) {
            return ['etag' => $response->header('ETag') ?: null, 'signatures' => $signatures, 'block' => BlockList::from($response->json('block')), 'expires_at' => time() + self::FRESH_SECONDS];
        }

        return ['etag' => null, 'signatures' => $previous['signatures'] ?? [], 'block' => BlockList::OFF, 'expires_at' => time() + self::RETRY_SECONDS];
    }

    /** @return list<array<string, string>> */
    private function valid(mixed $signatures): array
    {
        $valid = [];

        foreach (is_array($signatures) ? $signatures : [] as $signature) {
            if ($this->isValid($signature)) {
                $valid[] = array_map(strval(...), array_intersect_key($signature, array_flip(['code', 'category', 'severity', 'target', 'match', 'pattern'])));
            }
        }

        return $valid;
    }

    private function isValid(mixed $signature): bool
    {
        if (! is_array($signature) || ! is_string($signature['code'] ?? null) || ! is_string($signature['pattern'] ?? null) || $signature['pattern'] === '') {
            return false;
        }

        $known = in_array($signature['category'] ?? null, self::CATEGORIES, true)
            && in_array($signature['severity'] ?? null, ['low', 'medium', 'high'], true)
            && in_array($signature['target'] ?? null, self::TARGETS, true);

        return $known && match ($signature['match'] ?? null) {
            'word' => true,
            'regex' => @preg_match(self::compile($signature['pattern']), '') !== false,
            default => false,
        };
    }
}

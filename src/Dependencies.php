<?php

declare(strict_types=1);

namespace Zifala\Carabdheer;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class Dependencies
{
    public const HASH_KEY = 'carabdheer:dependencies-hash';

    private const LOCK_FILES = ['composer.lock', 'package-lock.json', 'pnpm-lock.yaml'];

    private const MAX_PACKAGES = 2000;

    /** @return list<array<string, mixed>> */
    public function events(bool $onlyWhenChanged = false): array
    {
        $hash = hash('sha256', implode('|', array_map(fn (string $file): string => is_file(base_path($file)) ? (string) hash_file('sha256', base_path($file)) : '', self::LOCK_FILES)));

        if ($onlyWhenChanged && Cache::get(self::HASH_KEY) === $hash) {
            return [];
        }

        Cache::forever(self::HASH_KEY, $hash);
        $npm = is_file(base_path('pnpm-lock.yaml')) ? $this->pnpm() : $this->npm();

        return array_values(array_filter([$this->event('composer', $this->composer()), $this->event('npm', $npm)]));
    }

    /**
     * @param  array<string, string>  $packages
     * @return array<string, mixed>|null
     */
    private function event(string $manager, array $packages): ?array
    {
        if ($packages === []) {
            return null;
        }

        $list = [];

        foreach (array_slice($packages, 0, self::MAX_PACKAGES, true) as $name => $version) {
            $list[] = ['name' => mb_substr((string) $name, 0, 128), 'version' => mb_substr($version, 0, 64)];
        }

        return ['type' => 'dependencies', 'manager' => $manager, 'packages' => $list];
    }

    /** @return array<string, string> */
    private function composer(): array
    {
        $lock = $this->json('composer.lock');
        $packages = [];

        foreach ([...(array) ($lock['packages'] ?? []), ...(array) ($lock['packages-dev'] ?? [])] as $package) {
            if (is_array($package) && is_string($package['name'] ?? null) && is_string($package['version'] ?? null)) {
                $packages[$package['name']] = $package['version'];
            }
        }

        return $packages;
    }

    /** @return array<string, string> */
    private function npm(): array
    {
        $lock = $this->json('package-lock.json');
        $packages = [];

        foreach ((array) ($lock['packages'] ?? $lock['dependencies'] ?? []) as $path => $package) {
            $name = Str::afterLast((string) $path, 'node_modules/');

            if ($name !== '' && is_array($package) && is_string($package['version'] ?? null)) {
                $packages[$name] = $package['version'];
            }
        }

        return $packages;
    }

    /** @return array<string, string> */
    private function pnpm(): array
    {
        $packages = [];
        $inPackages = false;

        foreach (file(base_path('pnpm-lock.yaml'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if ($line !== '' && ! str_starts_with($line, ' ')) {
                $inPackages = rtrim($line) === 'packages:';

                continue;
            }

            if ($inPackages && preg_match("~^  '?/?((?:@[^/\\s]+/)?[^@\\s'/]+)@([^\\s'(:]+)~", $line, $match)) {
                $packages[$match[1]] = $match[2];
            }
        }

        return $packages;
    }

    /** @return array<array-key, mixed> */
    private function json(string $file): array
    {
        $path = base_path($file);
        $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}

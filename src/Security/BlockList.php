<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

final class BlockList
{
    public const OFF = ['mode' => 'off', 'ips' => []];

    /** @return array{mode: string, ips: list<string>} */
    public static function from(mixed $block): array
    {
        if (! is_array($block) || ! in_array($block['mode'] ?? null, ['off', 'attacks', 'attacks_and_ips'], true)) {
            return self::OFF;
        }

        $ips = array_values(array_filter(is_array($block['ips'] ?? null) ? $block['ips'] : [], fn (mixed $ip): bool => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false));

        return ['mode' => (string) $block['mode'], 'ips' => array_slice($ips, 0, 5000)];
    }
}

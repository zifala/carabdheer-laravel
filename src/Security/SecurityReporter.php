<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Zifala\Carabdheer\Buffer;

final class SecurityReporter
{
    public const PER_MINUTE = 300;

    private int $minute = 0;

    private int $sent = 0;

    private int $dropped = 0;

    /** @var array<string, mixed> */
    private array $lastDropped = [];

    public function __construct(private readonly Buffer $buffer) {}

    /** @param  array<string, mixed>  $event */
    public function report(array $event): void
    {
        $minute = intdiv(time(), 60);

        if ($minute !== $this->minute) {
            $this->minute = $minute;
            $this->sent = 0;
        }

        if ($this->sent >= self::PER_MINUTE) {
            $this->dropped++;
            $this->lastDropped = array_intersect_key($event, array_flip(['ip', 'method', 'path', 'user_agent', 'user']));

            return;
        }

        $this->sent++;
        $this->buffer->push(array_filter(['type' => 'security', ...$event], fn (mixed $value): bool => $value !== null));
    }

    public function reportDropped(): void
    {
        if ($this->dropped === 0) {
            return;
        }

        $this->buffer->push(['type' => 'security', 'kind' => 'dropped', 'severity' => 'low', ...$this->lastDropped, 'count' => $this->dropped]);
        $this->dropped = 0;
    }
}

<?php

declare(strict_types=1);

namespace Zifala\Carabdheer;

use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class DatabaseProbe
{
    private const SKIP = ['migrations', 'jobs', 'failed_jobs', 'cache*', 'sessions', 'telescope_*', 'pulse_*'];

    private const BUDGET_SECONDS = 5.0;

    public function __construct(private readonly LastQuery $lastQuery) {}

    /** @return list<array<string, mixed>> */
    public function events(): array
    {
        $connections = array_filter((array) config('carabdheer.probe.connections', [])) ?: [null];

        return array_values(array_filter(array_map(fn (mixed $connection): ?array => $this->read(is_string($connection) ? $connection : null), $connections)));
    }

    /** @return array<string, mixed>|null */
    public function read(?string $connection = null): ?array
    {
        try {
            return $this->lastQuery->unstamped(function () use ($connection): array {
                $db = DB::connection($connection);
                $deadline = microtime(true) + self::BUDGET_SECONDS;

                return array_filter([
                    'type' => 'db_probe',
                    'connection' => mb_substr((string) $db->getName(), 0, 64),
                    'engine' => $db->getDriverName(),
                    'latency_ms' => $this->latency($db),
                    'last_query_at' => $this->lastQuery->at((string) $db->getName()),
                    'tables' => $this->tables($db, $deadline),
                ], fn (mixed $value): bool => $value !== null);
            });
        } catch (Throwable) {
            return null;
        }
    }

    private function latency(Connection $db): int
    {
        $best = PHP_INT_MAX;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $start = hrtime(true);
            $db->select('select 1');
            $best = min($best, hrtime(true) - $start);
        }

        return (int) round($best / 1_000_000);
    }

    /** @return list<array<string, mixed>> */
    private function tables(Connection $db, float $deadline): array
    {
        $sqlite = $db->getDriverName() === 'sqlite';
        $estimates = $this->estimates($db);
        $only = (array) config('carabdheer.probe.tables', []);
        $names = array_filter(array_keys($estimates), fn (string $name): bool => $only !== [] ? in_array($name, $only, true) : ! Str::is(self::SKIP, $name));
        $columns = $this->timestampColumns($db);
        $tables = [];

        foreach (array_slice(array_values($names), 0, $sqlite ? 50 : 500) as $name) {
            if ($sqlite && microtime(true) >= $deadline) {
                break;
            }

            $table = ['name' => mb_substr($name, 0, 128), 'rows' => $estimates[$name] ?? $db->table($name)->count()];
            $tableColumns = $sqlite ? $db->getSchemaBuilder()->getColumnListing($name) : ($columns[$name] ?? []);

            foreach (['created_at' => 'last_insert_at', 'updated_at' => 'last_update_at'] as $column => $key) {
                if (in_array($column, $tableColumns, true) && microtime(true) < $deadline) {
                    $table[$key] = $this->iso($db->table($name)->max($column));
                }
            }

            $tables[] = array_filter($table, fn (mixed $value): bool => $value !== null);
        }

        return $tables;
    }

    /** @return array<string, int|null> */
    private function estimates(Connection $db): array
    {
        $rows = match ($db->getDriverName()) {
            'pgsql' => $db->select('select relname as name, n_live_tup as n from pg_stat_user_tables where schemaname = current_schema()'),
            'mysql', 'mariadb' => $db->select("select table_name as name, table_rows as n from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'"),
            'sqlite' => $db->select("select name, null as n from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"),
            default => [],
        };

        $estimates = [];

        foreach ($rows as $row) {
            $estimates[(string) $row->name] = $row->n === null ? null : max(0, (int) $row->n);
        }

        return $estimates;
    }

    /** @return array<string, list<string>> */
    private function timestampColumns(Connection $db): array
    {
        $schema = match ($db->getDriverName()) {
            'pgsql' => 'current_schema()',
            'mysql', 'mariadb' => 'database()',
            default => null,
        };

        if ($schema === null) {
            return [];
        }

        $columns = [];

        foreach ($db->select("select table_name as t, column_name as c from information_schema.columns where table_schema = {$schema} and column_name in ('created_at', 'updated_at')") as $row) {
            $columns[(string) $row->t][] = (string) $row->c;
        }

        return $columns;
    }

    private function iso(mixed $value): ?string
    {
        try {
            return $value === null || $value === '' ? null : (is_numeric($value) ? Carbon::createFromTimestamp((int) $value) : Carbon::parse((string) $value))->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }
}

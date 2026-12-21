<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Memoiza verificações de schema (hasTable/hasColumn) no escopo da instância
 * do container da aplicação (por requisição HTTP / por teste), evitando
 * consultas repetitivas em information_schema / sqlite_master.
 */
class SchemaCache
{
    private const CONTAINER_KEY = 'vetessence.schema_cache';

    public static function hasTable(string $table): bool
    {
        $cache = self::bucket();
        $key = 't:' . $table;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = Schema::hasTable($table);
            app()->instance(self::CONTAINER_KEY, $cache);
        }

        return $cache[$key];
    }

    public static function hasColumn(string $table, string $column): bool
    {
        $cache = self::bucket();
        $key = 'c:' . $table . '.' . $column;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = self::hasTable($table) && Schema::hasColumn($table, $column);
            app()->instance(self::CONTAINER_KEY, $cache);
        }

        return $cache[$key];
    }

    public static function flush(): void
    {
        if (app()->bound(self::CONTAINER_KEY)) {
            app()->forgetInstance(self::CONTAINER_KEY);
        }
    }

    /**
     * @return array<string, bool>
     */
    private static function bucket(): array
    {
        if (app()->bound(self::CONTAINER_KEY)) {
            return (array) app()->make(self::CONTAINER_KEY);
        }

        return [];
    }
}

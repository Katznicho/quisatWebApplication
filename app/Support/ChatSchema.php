<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

class ChatSchema
{
    /** @var array<string, bool> */
    protected static array $columns = [];

    public static function has(string $table, string $column): bool
    {
        $key = $table.'.'.$column;
        if (! array_key_exists($key, self::$columns)) {
            self::$columns[$key] = Schema::hasColumn($table, $column);
        }

        return self::$columns[$key];
    }
}

<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Support\Facades\DB;

/** Small things that are remembered: how far the activity log was read, and the switch and the signs of life of the health address. */
final class Marks
{
    public static function get(string $name): ?string
    {
        $value = DB::table('hookx_marks')->where('name', $name)->value('value');

        return $value === null ? null : (string) $value;
    }

    public static function put(string $name, string|int $value): void
    {
        DB::table('hookx_marks')->upsert(['name' => $name, 'value' => (string) $value], ['name'], ['value']);
    }

    public static function drop(string ...$names): void
    {
        DB::table('hookx_marks')->whereIn('name', $names)->delete();
    }
}

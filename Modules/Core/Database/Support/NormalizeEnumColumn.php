<?php

declare(strict_types=1);

namespace Modules\Core\Database\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use UnexpectedValueException;

/** Migration utility for non-null enum columns. Each migration owns its frozen ID map. */
final class NormalizeEnumColumn
{
    public static function convert(string $table, string $column, array $names, bool $toInteger): void
    {
        Schema::table($table, fn (Blueprint $schema) => $schema->string($column, 100)->default($names[1])->change());

        // A text intermediate preserves MySQL wire names independently of native enum ordinals.
        // The source and target alphabets are disjoint, so an interrupted conversion can be retried.
        foreach ($names as $id => $name) {
            DB::table($table)->where($column, $toInteger ? $name : (string) $id)
                ->update([$column => $toInteger ? (string) $id : $name]);
        }
        $allowed = $toInteger ? array_map('strval', array_keys($names)) : array_values($names);
        if (DB::table($table)->whereNotIn($column, $allowed)->exists()) {
            throw new UnexpectedValueException("Unmapped value in {$table}.{$column}");
        }

        Schema::table($table, function (Blueprint $schema) use ($column, $names, $toInteger): void {
            if ($toInteger) {
                $schema->unsignedTinyInteger($column)->default(1)->change();
            } else {
                $schema->enum($column, array_values($names))->default($names[1])->change();
            }
        });
    }
}

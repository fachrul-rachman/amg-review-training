<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

final class Catalog
{
    public static function write(Closure $change): void
    {
        DB::transaction(function () use ($change): void {
            // Review submission must use this lock when it rechecks the catalog.
            DB::select('select pg_advisory_xact_lock(?)', [731416002]);
            $change();
        });
    }

    public static function id(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}

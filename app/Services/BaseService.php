<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

/** Business rules live in services; they never see the HTTP request or build a response. */
abstract class BaseService
{
    /**
     * Run several writes as one unit: if one fails, all are rolled back.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function transaction(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }
}

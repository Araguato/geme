<?php

namespace App\Http\Middleware;

use App\Services\BcvSyncService;
use Closure;
use Illuminate\Http\Request;

class SyncBcvRateIfStale
{
    public function handle(Request $request, Closure $next)
    {
        if (
            $request->isMethod('GET')
            && !$request->expectsJson()
            && !$request->ajax()
            && auth()->check()
        ) {
            BcvSyncService::syncIfStale();
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows where the time goes on every API request, so slowness can be measured instead of guessed.
 *  - Adds a "Server-Timing" header: browser DevTools -> Network -> click a request -> Timing tab
 *    shows total server time, time spent in the database and how many queries ran.
 *  - Writes a log line for any API request slower than 2 seconds (Render -> Logs, search "SLOW API").
 * Costs a few microseconds per request; changes nothing else.
 */
class ServerTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $start = microtime(true);
        $queries = 0;
        $dbMs = 0.0;

        DB::listen(function ($query) use (&$queries, &$dbMs) {
            $queries++;
            $dbMs += $query->time;
        });

        $response = $next($request);

        $totalMs = (microtime(true) - $start) * 1000;
        $response->headers->set(
            'Server-Timing',
            sprintf('total;dur=%.0f, db;dur=%.0f;desc="%d queries"', $totalMs, $dbMs, $queries)
        );

        if ($totalMs > 2000) {
            Log::warning('SLOW API', [
                'method' => $request->method(),
                'path' => $request->path(),
                'total_ms' => round($totalMs),
                'db_ms' => round($dbMs),
                'queries' => $queries,
                'status' => $response->getStatusCode(),
            ]);
        }

        return $response;
    }
}

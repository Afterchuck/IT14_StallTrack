<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Health endpoint (/health) used by the deploy pipeline and uptime checks.
 */
class HealthController extends Controller
{
    /**
     * Report whether the app and its database are reachable, plus the running commit, for uptime and deploy checks.
     */
    public function __invoke(): JsonResponse
    {
        // Run the simplest possible query to prove the database connection works.
        try {
            DB::select('select 1');
            $isDatabaseReachable = true;
        } catch (Throwable $exception) {
            Log::error('Health check could not reach the database.', ['exception' => $exception->getMessage()]);
            $isDatabaseReachable = false;
        }

        // Answer 200 when healthy or 503 when the database is down, and include the deployed commit.
        return response()->json([
            'status' => $isDatabaseReachable ? 'ok' : 'degraded',
            'database' => $isDatabaseReachable ? 'ok' : 'error',
            'commit' => config('app.commit', 'local'),
        ], $isDatabaseReachable ? 200 : 503);
    }
}

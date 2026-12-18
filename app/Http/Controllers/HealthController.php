<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthController extends Controller
{
    /**
     * Report whether the app and its database are reachable, plus the running commit, for uptime and deploy checks.
     */
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
            $isDatabaseReachable = true;
        } catch (Throwable $exception) {
            Log::error('Health check could not reach the database.', ['exception' => $exception->getMessage()]);
            $isDatabaseReachable = false;
        }

        return response()->json([
            'status' => $isDatabaseReachable ? 'ok' : 'degraded',
            'database' => $isDatabaseReachable ? 'ok' : 'error',
            'commit' => config('app.commit', 'local'),
        ], $isDatabaseReachable ? 200 : 503);
    }
}

<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbUp = false;
        $cacheUp = false;
        $storageWritable = is_writable(storage_path('framework'));

        try {
            DB::select('SELECT 1');
            $dbUp = true;
        } catch (Throwable) {
            $dbUp = false;
        }

        try {
            $probeKey = 'mitlance:health:probe';
            Cache::put($probeKey, 'ok', 10);
            $cacheUp = Cache::get($probeKey) === 'ok';
        } catch (Throwable) {
            $cacheUp = false;
        }

        $healthy = $dbUp && $cacheUp && $storageWritable;

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'checks' => [
                'database' => $dbUp ? 'up' : 'down',
                'cache' => $cacheUp ? 'up' : 'down',
                'storage' => $storageWritable ? 'writable' : 'read_only',
            ],
            'runtime' => [
                'cache_store' => config('cache.default'),
                'queue_connection' => config('queue.default'),
                'search_driver' => config('mitlance.search.driver'),
                'media_disk' => config('mitlance.media_disk'),
            ],
            'timestamp' => now()->toIso8601String(),
        ], $healthy ? 200 : 503, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

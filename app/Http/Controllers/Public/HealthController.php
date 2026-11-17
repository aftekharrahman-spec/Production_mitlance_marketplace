<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbUp = false;
        $storageWritable = is_writable(storage_path('framework'));

        try {
            DB::select('SELECT 1');
            $dbUp = true;
        } catch (Throwable) {
            $dbUp = false;
        }

        $healthy = $dbUp && $storageWritable;

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'checks' => [
                'database' => $dbUp ? 'up' : 'down',
                'storage' => $storageWritable ? 'writable' : 'read_only',
            ],
            'timestamp' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }
}

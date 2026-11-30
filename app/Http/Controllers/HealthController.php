<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Readiness probe: database, private storage, and whether the scheduler has
 * run recently. Returns no configuration details.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [];
        try {
            DB::select('SELECT 1');
            $checks['database'] = 'ok';
        } catch (\Throwable) {
            $checks['database'] = 'fail';
        }
        try {
            Storage::disk(config('sendian.uploads.private_disk'))->exists('.health');
            $checks['private_storage'] = 'ok';
        } catch (\Throwable) {
            $checks['private_storage'] = 'fail';
        }
        try {
            $last = Cache::get('sendian:scheduler:heartbeat');
            $checks['scheduler'] = $last && now()->diffInMinutes($last, true) <= 10 ? 'ok' : 'stale';
            $checks['pending_jobs'] = DB::table('jobs')->count();
            $checks['failed_jobs'] = DB::table('failed_jobs')->count();
        } catch (\Throwable) {
            $checks['scheduler'] = 'unknown';
        }
        $ok = $checks['database'] === 'ok' && $checks['private_storage'] === 'ok';

        return response()->json(['status' => $ok ? 'ok' : 'fail', 'checks' => $checks], $ok ? 200 : 503);
    }
}

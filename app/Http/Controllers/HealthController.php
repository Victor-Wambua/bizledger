<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class HealthController
{
    public function __invoke()
    {
        try {
            DB::select('select 1');
            $db = 'ok';
        } catch (\Throwable) {
            $db = 'down';
        }
        $ok = $db === 'ok';

        return response()->json(['status' => $ok ? 'ok' : 'degraded', 'database' => $db, 'storage_writable' => is_writable(storage_path()), 'time' => now()->toIso8601String()], $ok ? 200 : 503);
    }
}

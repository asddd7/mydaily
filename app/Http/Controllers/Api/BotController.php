<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

class BotController extends Controller
{
    public function ping(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Bot API aktif.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function cekData(): JsonResponse
    {
        try {
            DB::connection()->getPdo();

            return response()->json([
                'success' => true,
                'message' => 'Koneksi database aktif.',
                'database' => [
                    'connected' => true,
                    'driver' => DB::connection()->getDriverName(),
                ],
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Koneksi database tidak tersedia.',
                'database' => [
                    'connected' => false,
                ],
                'timestamp' => now()->toIso8601String(),
            ], 503);
        }
    }
}

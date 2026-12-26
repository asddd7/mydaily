<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use App\Services\WhatsAppCommandService;
use Illuminate\Http\Request;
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

    public function message(Request $request, WhatsAppCommandService $commands): JsonResponse
    {
        $validated = $request->validate([
            'message_id' => ['required', 'string', 'max:191'],
            'sender' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:4096'],
        ]);

        $reply = $commands->handle(
            $validated['message_id'],
            $validated['sender'],
            $validated['body'],
        );

        return response()->json([
            'success' => true,
            'reply' => $reply,
        ]);
    }
}

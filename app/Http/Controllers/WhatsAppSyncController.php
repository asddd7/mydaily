<?php

namespace App\Http\Controllers;

use App\Services\WhatsAppCommandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsAppSyncController extends Controller
{
    public function context(Request $request): JsonResponse
    {
        $workerUrl = rtrim((string) config('services.cloudflare_push.url'), '/');
        $secret = (string) config('services.cloudflare_push.secret');

        if ($workerUrl === '' || $secret === '') {
            return response()->json(['enabled' => false]);
        }

        $header = $this->base64Url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = $this->base64Url(json_encode([
            'aud' => 'mydaily-whatsapp-sync',
            'exp' => time() + 300, // berlaku 5 menit
        ]));
        $sig = $this->base64Url(hash_hmac('sha256', "{$header}.{$payload}", $secret, true));

        return response()->json([
            'enabled' => true,
            'worker_url' => $workerUrl,
            'ticket' => "{$header}.{$payload}.{$sig}",
        ])->header('Cache-Control', 'no-store');
    }

    public function processMessage(Request $request, WhatsAppCommandService $commands): JsonResponse
    {
        $validated = $request->validate([
            'message_id' => ['required', 'string', 'max:191'],
            'sender' => ['required', 'string', 'max:100'],
            'text' => ['required', 'string', 'max:4096'],
        ]);

        $reply = $commands->handle(
            $validated['message_id'],
            $validated['sender'],
            $validated['text'],
        );

        return response()->json([
            'success' => true,
            'reply' => $reply,
        ]);
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
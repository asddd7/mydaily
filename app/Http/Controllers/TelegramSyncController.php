<?php

namespace App\Http\Controllers;

use App\Services\TelegramBrowserSyncService;
use App\Services\TelegramCommandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TelegramSyncController extends Controller
{
    public function context(Request $request, TelegramBrowserSyncService $sync): JsonResponse
    {
        return response()->json($sync->contextForUser(
            $request->attributes->get('currentUser')->id,
        ))->header('Cache-Control', 'no-store');
    }

    public function processUpdate(Request $request, TelegramCommandService $commands): JsonResponse
    {
        $update = $request->validate([
            'update_id' => ['required', 'string', 'regex:/^\d{1,20}$/'],
            'chat_id' => ['required', 'string', 'regex:/^-?\d{1,32}$/'],
            'username' => ['nullable', 'string', 'max:64'],
            'text' => ['nullable', 'string', 'max:4096'],
            'media_json' => ['nullable', 'string', 'max:2048'],
            'media_file' => ['nullable', 'file', 'max:20480', 'mimes:jpg,jpeg,png,gif,webp,mp4,mov,avi,mkv,webm,pdf,doc,docx,xls,xlsx,zip,rar,txt'],
            'claim_token' => ['required', 'string', 'max:128'],
            'delivery_ticket' => ['required', 'string', 'max:2048'],
        ]);
        $userId = $request->attributes->get('currentUser')->id;
        abort_unless($this->isValidDeliveryTicket($update, $userId), 403);
        $account = DB::table('telegram_accounts')->where('user_id', $userId)->first();
        abort_unless($account, 403);

        $isLinkedChat = is_string($account->chat_id)
            && $account->chat_id !== ''
            && hash_equals($account->chat_id, $update['chat_id']);
        $pairingCode = null;
        if (preg_match('/^\/start\s+(\d{8})$/iu', $update['text'], $matches)) {
            $pairingCode = $matches[1];
        }
        $isActivePairing = !$account->chat_id
            && $pairingCode !== null
            && is_string($account->pairing_code_hash)
            && hash_equals($account->pairing_code_hash, hash('sha256', $pairingCode))
            && $account->pairing_expires_at
            && now()->lt($account->pairing_expires_at);
        abort_unless($isLinkedChat || $isActivePairing, 403);

        $media = null;
        if (!empty($update['media_json'])) {
            try {
                $media = json_decode($update['media_json'], true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                abort(422, 'Invalid Telegram media data.');
            }
            abort_unless(is_array($media), 422, 'Invalid Telegram media data.');
        }
        $uploadedFile = $request->file('media_file');
        abort_unless($media === null || $uploadedFile !== null, 422, 'Telegram file data is missing.');

        $reply = $commands->handle(
            $update['update_id'],
            $update['chat_id'],
            $update['username'] ?? null,
            $update['text'] ?? '',
            $media,
            $uploadedFile,
        );
        $linkedAccount = DB::table('telegram_accounts')->where('user_id', $userId)->first();

        return response()->json([
            'reply' => $reply,
            'linked' => !$isLinkedChat && (bool) $linkedAccount?->chat_id,
        ]);
    }

    public function acknowledgeUpdate(Request $request, TelegramCommandService $commands): JsonResponse
    {
        $validated = $request->validate([
            'update_id' => ['required', 'string', 'regex:/^\d{1,20}$/'],
        ]);
        $userId = $request->attributes->get('currentUser')->id;

        abort_unless($commands->clearReply($validated['update_id'], $userId), 404);

        return response()->json(['acknowledged' => true]);
    }

    /**
     * @param array<string, string|null> $update
     */
    private function isValidDeliveryTicket(array $update, int|string $userId): bool
    {
        $secret = (string) config('services.cloudflare_push.secret');
        $parts = explode('.', $update['delivery_ticket']);
        if (strlen($secret) < 32 || count($parts) !== 3) {
            return false;
        }

        $decode = static function (string $value): string|false {
            $normalized = strtr($value, '-_', '+/');

            return base64_decode($normalized.str_repeat('=', (4 - strlen($normalized) % 4) % 4), true);
        };
        $headerJson = $decode($parts[0]);
        $payloadJson = $decode($parts[1]);
        $signature = $decode($parts[2]);
        if ($headerJson === false || $payloadJson === false || $signature === false) {
            return false;
        }

        try {
            $header = json_decode($headerJson, true, 512, JSON_THROW_ON_ERROR);
            $claims = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        if (!is_array($header) || !is_array($claims)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $parts[0].'.'.$parts[1], $secret, true);

        return hash_equals($expectedSignature, $signature)
            && ($header['alg'] ?? null) === 'HS256'
            && ($claims['aud'] ?? null) === 'mydaily-telegram-update'
            && (string) ($claims['sub'] ?? '') === (string) $userId
            && (string) ($claims['update_id'] ?? '') === $update['update_id']
            && (string) ($claims['chat_id'] ?? '') === $update['chat_id']
            && (string) ($claims['claim_token'] ?? '') === $update['claim_token']
            && hash_equals((string) ($claims['text_hash'] ?? ''), hash('sha256', $update['text'] ?? ''))
            && hash_equals((string) ($claims['media_hash'] ?? ''), hash('sha256', $update['media_json'] ?? ''))
            && hash_equals(
                (string) ($claims['username_hash'] ?? ''),
                hash('sha256', $update['username'] ?? ''),
            )
            && (int) ($claims['exp'] ?? 0) > now()->timestamp;
    }
}

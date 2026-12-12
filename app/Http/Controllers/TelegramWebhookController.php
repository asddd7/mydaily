<?php

namespace App\Http\Controllers;

use App\Services\TelegramCommandService;
use App\Services\TelegramReplyPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function receive(
        Request $request,
        TelegramCommandService $commands,
    ): JsonResponse {
        if (strlen($request->getContent()) > 1_000_000) {
            return response()->json(['message' => 'Webhook payload is too large.'], 413);
        }

        $secret = config('services.telegram.webhook_secret');
        $providedSecret = $request->header('X-Telegram-Bot-Api-Secret-Token');
        if (!is_string($secret) || $secret === '' || !is_string($providedSecret)
            || !hash_equals($secret, $providedSecret)) {
            return response()->json(['message' => 'Invalid webhook secret.'], 401);
        }

        try {
            $update = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return response()->json(['message' => 'Invalid JSON payload.'], 400);
        }

        if (!is_array($update) || !is_int($update['update_id'] ?? null)
            || !is_array($update['message'] ?? null)) {
            return response()->json(['ok' => true]);
        }

        $message = $update['message'];
        $chat = $message['chat'] ?? null;
        $from = $message['from'] ?? null;
        $text = is_string($message['text'] ?? null)
            ? $message['text']
            : (is_string($message['caption'] ?? null) ? $message['caption'] : '');
        $media = $this->telegramMedia($message, $update['update_id']);
        if (!is_array($chat) || ($chat['type'] ?? null) !== 'private'
            || !is_int($chat['id'] ?? null) || !is_array($from)
            || ($text === '' && $media === null)) {
            return response()->json(['ok' => true]);
        }

        $chatId = (string) $chat['id'];
        $username = is_string($from['username'] ?? null) ? $from['username'] : null;

        try {
            $reply = $commands->handle($update['update_id'], $chatId, $username, $text, $media);
            if ($reply !== null) {
                $userId = DB::table('telegram_accounts')->where('chat_id', $chatId)->value('user_id');
                if ($userId !== null) {
                    $commands->clearReply($update['update_id'], $userId);
                }

                $telegramReply = TelegramReplyPayload::decode($reply);
                $response = [
                    'method' => 'sendMessage',
                    'chat_id' => $chatId,
                    'text' => mb_substr($telegramReply['text'] ?? $reply, 0, 4096),
                ];
                if (is_array($telegramReply['reply_markup'] ?? null)) {
                    $response['reply_markup'] = $telegramReply['reply_markup'];
                }

                return response()->json($response);
            }
        } catch (Throwable $error) {
            Log::error('Telegram webhook update could not be processed.', [
                'exception' => $error::class,
                'error_code' => $error->getCode(),
            ]);

            return response()->json(['ok' => false], 503);
        }

        return response()->json(['ok' => true]);
    }

    /** @param array<string, mixed> $message
     *  @return array<string, mixed>|null
     */
    private function telegramMedia(array $message, int $updateId): ?array
    {
        $file = null;
        $kind = null;
        if (is_array($message['document'] ?? null)) {
            $file = $message['document'];
            $kind = 'document';
        } elseif (is_array($message['photo'] ?? null) && $message['photo'] !== []) {
            $photos = $message['photo'];
            $file = end($photos);
            $kind = 'photo';
            if (is_array($file)) {
                $file['file_name'] = 'telegram_photo_'.$updateId.'.jpg';
            }
        } elseif (is_array($message['video'] ?? null)) {
            $file = $message['video'];
            $kind = 'video';
        }

        if (!is_array($file) || !is_string($file['file_id'] ?? null)) {
            return null;
        }

        return [
            'file_id' => $file['file_id'],
            'file_name' => is_string($file['file_name'] ?? null) ? $file['file_name'] : null,
            'file_size' => is_int($file['file_size'] ?? null) ? $file['file_size'] : null,
            'mime_type' => is_string($file['mime_type'] ?? null) ? $file['mime_type'] : null,
            'kind' => $kind,
        ];
    }
}

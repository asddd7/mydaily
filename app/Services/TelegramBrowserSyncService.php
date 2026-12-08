<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TelegramBrowserSyncService
{
    public function __construct(private readonly CloudflarePushSyncService $cloudflare)
    {
    }

    /**
     * @return array{enabled: bool, worker_url?: string, ticket?: string}
     */
    public function contextForUser(int|string $userId): array
    {
        $account = DB::table('telegram_accounts')->where('user_id', $userId)->first();
        $chatId = $account?->chat_id ? (string) $account->chat_id : null;
        $pairingHash = null;
        $pairingExpiresAt = null;

        if (!$chatId && $account?->pairing_code_hash && $account->pairing_expires_at) {
            $expiresAt = Carbon::parse($account->pairing_expires_at);
            if ($expiresAt->isFuture()) {
                $pairingHash = (string) $account->pairing_code_hash;
                $pairingExpiresAt = $expiresAt->timestamp;
            }
        }

        if (!$chatId && !$pairingHash) {
            return ['enabled' => false];
        }

        $secret = (string) config('services.cloudflare_push.secret');
        if (strlen($secret) < 32) {
            throw new RuntimeException('CLOUDFLARE_PUSH_SYNC_SECRET is missing or too short.');
        }

        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $encode(json_encode([
            'sub' => (string) $userId,
            'aud' => 'mydaily-telegram-sync',
            'exp' => now()->timestamp + 300,
            'chat_id' => $chatId,
            'pairing_code_hmac' => $pairingHash === null
                ? null
                : hash_hmac('sha256', $pairingHash, $secret),
            'pairing_expires_at' => $pairingExpiresAt,
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header.'.'.$payload;
        $signature = $encode(hash_hmac('sha256', $unsigned, $secret, true));

        return [
            'enabled' => true,
            'worker_url' => $this->cloudflare->workerUrl(),
            'ticket' => $unsigned.'.'.$signature,
        ];
    }
}

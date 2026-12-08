<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class TelegramCommandService
{
    public function __construct(private readonly WhatsAppCommandService $commands)
    {
    }

    public function handle(int|string $updateId, string $chatId, ?string $username, string $body): ?string
    {
        return DB::transaction(function () use ($updateId, $chatId, $username, $body): ?string {
            $inserted = DB::table('telegram_inbound_updates')->insertOrIgnore([
                'update_id' => $updateId,
                'chat_id' => $chatId,
                'received_at' => now(),
            ]);
            if ($inserted === 0) {
                return null;
            }

            $account = DB::table('telegram_accounts')->where('chat_id', $chatId)->first();
            $reply = $account
                ? $this->commands->executeForUser((int) $account->user_id, trim($body), '/start <kode>')
                : $this->pairAccount($chatId, $username, trim($body));

            DB::table('telegram_inbound_updates')->where('update_id', $updateId)->update(['processed_at' => now()]);

            return $reply;
        });
    }

    private function pairAccount(string $chatId, ?string $username, string $body): string
    {
        $code = null;
        if (preg_match('/^(?:\/start|LINK|TAUTKAN)(?:\s+(\d{8}))?$/iu', $body, $matches)) {
            $code = $matches[1] ?? null;
        }
        if (!$code) {
            return "Chat Telegram ini belum terhubung ke MyDaily. Buat kode di Pengaturan > Telegram Bot, lalu kirim /start 12345678.";
        }

        $rateLimitKey = 'telegram-pair:'.hash('sha256', $chatId);
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            return 'Terlalu banyak percobaan. Coba tautkan kembali dalam 15 menit.';
        }
        RateLimiter::hit($rateLimitKey, 900);

        $account = DB::table('telegram_accounts')
            ->where('pairing_code_hash', hash('sha256', $code))
            ->where('pairing_expires_at', '>', now())
            ->lockForUpdate()
            ->first();
        if (!$account) {
            return 'Kode tautan tidak valid atau sudah kedaluwarsa. Buat kode baru dari MyDaily.';
        }

        if (DB::table('telegram_accounts')->where('chat_id', $chatId)->exists()) {
            return 'Chat Telegram ini sudah terhubung ke akun MyDaily lain.';
        }

        DB::table('telegram_accounts')->where('id', $account->id)->update([
            'chat_id' => $chatId,
            'telegram_username' => $username,
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'linked_at' => now(),
            'updated_at' => now(),
        ]);
        RateLimiter::clear($rateLimitKey);

        return "Akun MyDaily berhasil ditautkan.\nKirim BANTUAN untuk melihat perintah.";
    }
}

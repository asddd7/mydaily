<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramBotApiService
{
    public function setWebhook(string $url, string $secret): void
    {
        $this->request('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
            'drop_pending_updates' => false,
        ]);
    }

    public function setMyCommands(): void
    {
        $this->request('setMyCommands', [
            'commands' => [
                ['command' => 'todo', 'description' => 'Lihat daftar to-do berdasarkan tanggal'],
                ['command' => 'todo_add', 'description' => 'Tambah to-do untuk hari ini'],
                ['command' => 'todo_add_date', 'description' => 'Tambah to-do pada tanggal tertentu'],
                ['command' => 'todo_done', 'description' => 'Tandai to-do selesai'],
                ['command' => 'todo_undo', 'description' => 'Tandai to-do belum selesai'],
                ['command' => 'todo_edit', 'description' => 'Edit satu atau semua to-do berulang'],
                ['command' => 'todo_repeat', 'description' => 'Atur pengulangan to-do'],
                ['command' => 'todo_delete', 'description' => 'Hapus satu atau semua to-do berulang'],
                ['command' => 'tasks', 'description' => 'Lihat daftar task aktif'],
                ['command' => 'task_add', 'description' => 'Tambah task dengan tenggat hari ini'],
                ['command' => 'task_add_date', 'description' => 'Tambah task dengan tenggat tertentu'],
                ['command' => 'task_add_no_deadline', 'description' => 'Tambah task tanpa tenggat'],
                ['command' => 'task_edit', 'description' => 'Ubah judul task'],
                ['command' => 'task_deadline', 'description' => 'Atur atau hapus tenggat task'],
                ['command' => 'task_repeat', 'description' => 'Atur pengulangan task'],
                ['command' => 'task_done', 'description' => 'Tandai task selesai'],
                ['command' => 'task_undo', 'description' => 'Tandai task belum selesai'],
                ['command' => 'task_delete', 'description' => 'Hapus task dan subtugas'],
                ['command' => 'money_summary', 'description' => 'Lihat ringkasan keuangan bulanan'],
                ['command' => 'money_history', 'description' => 'Lihat riwayat transaksi bulanan'],
                ['command' => 'money_add', 'description' => 'Catat pemasukan atau pengeluaran'],
                ['command' => 'money_delete', 'description' => 'Hapus transaksi keuangan'],
                ['command' => 'money_limit', 'description' => 'Atur limit pengeluaran bulanan'],
                ['command' => 'help', 'description' => 'Lihat bantuan bot'],
            ],
        ]);
    }

    public function getWebhookInfo(): array
    {
        $result = $this->request('getWebhookInfo', []);

        if (!is_array($result['result'] ?? null)) {
            throw new RuntimeException('Telegram returned an invalid webhook status response.');
        }

        return $result['result'];
    }

    private function request(string $method, array $payload): array
    {
        $token = config('services.telegram.bot_token');
        if (!is_string($token) || $token === '') {
            throw new RuntimeException('Telegram bot token is not configured.');
        }

        $response = Http::acceptJson()
            ->asJson()
            ->timeout(15)
            ->post("https://api.telegram.org/bot{$token}/{$method}", $payload);
        $result = $response->json();

        if (!$response->successful() || !is_array($result) || ($result['ok'] ?? false) !== true) {
            throw new RuntimeException('Telegram Bot API request failed.', $response->status());
        }

        return $result;
    }
}

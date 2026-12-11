<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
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

    public function setMyCommands(?array $commands = null): void
    {
        $commands ??= app(TelegramBotCommandRegistry::class)->menuCommands();
        if ($commands === []) {
            $this->request('deleteMyCommands', []);
            return;
        }

        $this->request('setMyCommands', [
            'commands' => $commands,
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

    public function getFile(string $fileId): array
    {
        $result = $this->request('getFile', ['file_id' => $fileId]);
        if (!is_array($result['result'] ?? null) || !is_string($result['result']['file_path'] ?? null)) {
            throw new RuntimeException('Telegram returned an invalid file response.');
        }

        return $result['result'];
    }

    public function downloadFile(string $filePath, string $destination): Response
    {
        if ($filePath === '' || str_contains($filePath, '..') || str_starts_with($filePath, '/')) {
            throw new RuntimeException('Telegram returned an invalid file path.');
        }

        $token = config('services.telegram.bot_token');
        if (!is_string($token) || $token === '') {
            throw new RuntimeException('Telegram bot token is not configured.');
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $filePath)));
        return Http::timeout(60)
            ->sink($destination)
            ->get("https://api.telegram.org/file/bot{$token}/{$encodedPath}");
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

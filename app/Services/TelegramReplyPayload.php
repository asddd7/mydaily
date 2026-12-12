<?php

namespace App\Services;

class TelegramReplyPayload
{
    private const PREFIX = '__MYDAILY_TELEGRAM_REPLY_V1__:';

    /** @param array<string, mixed> $markup */
    public static function withMarkup(string $text, array $markup): string
    {
        $payload = json_encode([
            'text' => $text,
            'reply_markup' => $markup,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return self::PREFIX.base64_encode($payload);
    }

    /** @return array{text: string, reply_markup?: array<string, mixed>}|null */
    public static function decode(string $reply): ?array
    {
        if (!str_starts_with($reply, self::PREFIX)) {
            return null;
        }

        $json = base64_decode(substr($reply, strlen(self::PREFIX)), true);
        if ($json === false) {
            return null;
        }

        try {
            $payload = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($payload) || !is_string($payload['text'] ?? null)) {
            return null;
        }

        $result = ['text' => $payload['text']];
        if (is_array($payload['reply_markup'] ?? null)) {
            $result['reply_markup'] = $payload['reply_markup'];
        }

        return $result;
    }
}

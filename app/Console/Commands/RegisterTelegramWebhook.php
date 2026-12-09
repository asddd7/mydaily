<?php

namespace App\Console\Commands;

use App\Services\TelegramBotApiService;
use Illuminate\Console\Command;
use Throwable;

class RegisterTelegramWebhook extends Command
{
    protected $signature = 'telegram:webhook-register {url : Public HTTPS URL ending in /webhooks/telegram or /telegram/webhook}';

    protected $description = 'Register the MyDaily Telegram webhook from this machine.';

    public function handle(TelegramBotApiService $botApi): int
    {
        $url = (string) $this->argument('url');
        $parts = parse_url($url);
        $secret = config('services.telegram.webhook_secret');
        $allowedPaths = ['/webhooks/telegram', '/telegram/webhook'];

        if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? null) !== 'https'
            || !in_array($parts['path'] ?? null, $allowedPaths, true)
            || !is_string($secret) || preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secret) !== 1) {
            $this->error('Provide a public HTTPS Laravel or Cloudflare webhook URL and a valid TELEGRAM_WEBHOOK_SECRET.');

            return self::FAILURE;
        }

        try {
            $botApi->setWebhook($url, $secret);
            $botApi->setMyCommands();
        } catch (Throwable $error) {
            $this->error('Telegram webhook registration failed. Check the bot token and this machine\'s internet connection.');
            $this->line('Error: '.$error::class.' (code '.$error->getCode().')');

            return self::FAILURE;
        }

        $this->info('Telegram webhook and command menu registered: '.$url);

        return self::SUCCESS;
    }
}

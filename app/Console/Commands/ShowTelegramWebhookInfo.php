<?php

namespace App\Console\Commands;

use App\Services\TelegramBotApiService;
use Illuminate\Console\Command;
use Throwable;

class ShowTelegramWebhookInfo extends Command
{
    protected $signature = 'telegram:webhook-info';

    protected $description = 'Show Telegram webhook delivery status without displaying the bot token.';

    public function handle(TelegramBotApiService $botApi): int
    {
        try {
            $info = $botApi->getWebhookInfo();
        } catch (Throwable $error) {
            $this->error('Could not read Telegram webhook status. Check the bot token and this machine\'s internet connection.');
            $this->line('Error: '.$error::class.' (code '.$error->getCode().')');

            return self::FAILURE;
        }

        $this->line('Webhook URL: '.(($info['url'] ?? '') !== '' ? $info['url'] : '(not registered)'));
        $this->line('Pending updates: '.($info['pending_update_count'] ?? 0));

        if (isset($info['last_error_date'])) {
            $this->line('Last delivery error at: '.date(DATE_ATOM, (int) $info['last_error_date']));
        }

        if (isset($info['last_error_message'])) {
            $this->error('Last delivery error: '.$info['last_error_message']);
        } else {
            $this->info('Telegram reports no recent webhook delivery error.');
        }

        return self::SUCCESS;
    }
}

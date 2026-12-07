<?php

namespace App\Console\Commands;

use App\Services\DueTaskPushSender;
use Illuminate\Console\Command;
use Throwable;

class SendDueTaskPushNotifications extends Command
{
    protected $signature = 'notifications:send-due-task-pushes';

    protected $description = 'Send push notifications for unfinished tasks and daily to-dos.';

    public function handle(DueTaskPushSender $sender): int
    {
        try {
            $dueTasks = $sender->sendTodayDueTasks();
            $reminders = $sender->sendScheduledReminders();
            $todos = $sender->sendTodayTodos();
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $sent = $dueTasks['sent'] + $reminders['sent'] + $todos['sent'];
        $skipped = $dueTasks['skipped'] + $reminders['skipped'] + $todos['skipped'];
        $this->info("Push notifications sent: {$sent}; skipped: {$skipped}.");

        return self::SUCCESS;
    }
}

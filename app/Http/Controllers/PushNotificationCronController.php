<?php

namespace App\Http\Controllers;

use App\Services\DueTaskPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class PushNotificationCronController extends Controller
{
    public function __invoke(Request $request, DueTaskPushSender $sender): JsonResponse
    {
        $secret = (string) config('firebase.cron_secret');
        $providedSecret = (string) $request->bearerToken();
        abort_if(strlen($secret) < 32 || !hash_equals($secret, $providedSecret), 403);

        try {
            $dueTasks = $sender->sendTodayDueTasks();
            $scheduledReminders = $sender->sendScheduledReminders();
            $dailyTodos = $sender->sendTodayTodos();

            return response()->json([
                'sent' => $dueTasks['sent'] + $scheduledReminders['sent'] + $dailyTodos['sent'],
                'skipped' => $dueTasks['skipped'] + $scheduledReminders['skipped'] + $dailyTodos['skipped'],
                'failed' => $dueTasks['failed'] + $scheduledReminders['failed'] + $dailyTodos['failed'],
                'due_tasks' => $dueTasks,
                'scheduled_reminders' => $scheduledReminders,
                'daily_todos' => $dailyTodos,
            ]);
        } catch (Throwable $error) {
            report($error);

            throw new RuntimeException('Unable to send scheduled task and to-do push notifications.', 0, $error);
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\TelegramBotApiService;
use App\Services\TelegramBrowserSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class TelegramSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->attributes->get('currentUser')->id;
        $account = DB::table('telegram_accounts')->where('user_id', $userId)->first();
        $botConfigured = $this->botConfigured();
        $botUsername = ltrim((string) config('services.telegram.bot_username'), '@');
        $workerBaseUrl = rtrim((string) config('services.cloudflare_push.url'), '/');
        $workerConfigured = filter_var($workerBaseUrl, FILTER_VALIDATE_URL)
            && str_starts_with($workerBaseUrl, 'https://');
        $webhookUrl = $workerConfigured
            ? $workerBaseUrl.'/telegram/webhook'
            : route('telegram.webhook.receive');

        return view('telegram.settings', compact(
            'account',
            'botConfigured',
            'botUsername',
            'webhookUrl',
            'workerConfigured',
        ));
    }

    public function issueLinkCode(Request $request): RedirectResponse
    {
        if (!$this->botConfigured()) {
            return redirect()->route('telegram.settings')
                ->with('error', 'Integrasi Telegram belum dikonfigurasi oleh administrator.');
        }

        $userId = $request->attributes->get('currentUser')->id;
        $account = DB::table('telegram_accounts')->where('user_id', $userId)->first();
        if ($account?->chat_id) {
            return redirect()->route('telegram.settings')
                ->with('error', 'Putuskan tautan chat saat ini sebelum membuat kode baru.');
        }

        $code = null;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = (string) random_int(10000000, 99999999);
            if (!DB::table('telegram_accounts')->where('pairing_code_hash', hash('sha256', $candidate))->exists()) {
                $code = $candidate;
                break;
            }
        }
        if ($code === null) {
            throw new RuntimeException('Unable to generate a unique Telegram pairing code.');
        }

        DB::table('telegram_accounts')->updateOrInsert(
            ['user_id' => $userId],
            [
                'pairing_code_hash' => hash('sha256', $code),
                'pairing_expires_at' => now()->addMinutes(10),
                'chat_id' => null,
                'telegram_username' => null,
                'linked_at' => null,
                'updated_at' => now(),
                'created_at' => $account?->created_at ?? now(),
            ],
        );

        return redirect()->route('telegram.settings')->with('link_code', $code);
    }

    public function unlink(Request $request): RedirectResponse
    {
        DB::table('telegram_accounts')
            ->where('user_id', $request->attributes->get('currentUser')->id)
            ->delete();

        return redirect()->route('telegram.settings')->with('status', 'Chat Telegram berhasil diputuskan dari akun MyDaily.');
    }

    public function testNotification(Request $request, TelegramBrowserSyncService $sync): JsonResponse
    {
        $userId = $request->attributes->get('currentUser')->id;
        $account = DB::table('telegram_accounts')->where('user_id', $userId)->first();
        abort_unless($account?->chat_id, 422, 'Tautkan akun Telegram terlebih dahulu.');

        try {
            $context = $sync->contextForUser($userId);
            abort_unless($context['enabled'] ?? false, 503, 'Cloudflare Worker belum dikonfigurasi.');

            return response()->json([
                'worker_url' => $context['worker_url'],
                'ticket' => $context['ticket'],
            ]);
        } catch (Throwable $error) {
            Log::warning('Unable to prepare Telegram test notification.', [
                'user_id' => $userId,
                'exception' => $error::class,
            ]);

            return response()->json(['message' => 'Notifikasi uji belum dapat disiapkan. Periksa konfigurasi Worker.'], 503);
        }
    }

    public function registerWebhook(Request $request, TelegramBotApiService $botApi): RedirectResponse
    {
        abort_unless(($request->attributes->get('currentUser')->role ?? null) === 'admin', 403);
        if (!$this->botConfigured()) {
            return redirect()->route('telegram.settings')
                ->with('error', 'Token bot dan secret webhook Telegram harus dikonfigurasi lebih dahulu.');
        }

        try {
            $workerBaseUrl = rtrim((string) config('services.cloudflare_push.url'), '/');
            $workerConfigured = filter_var($workerBaseUrl, FILTER_VALIDATE_URL)
                && str_starts_with($workerBaseUrl, 'https://');
            $webhookUrl = $workerConfigured
                ? $workerBaseUrl.'/telegram/webhook'
                : route('telegram.webhook.receive');
            $botApi->setWebhook($webhookUrl, (string) config('services.telegram.webhook_secret'));
            $botApi->setMyCommands();
        } catch (Throwable $error) {
            Log::error('Telegram webhook registration failed.', [
                'exception' => $error::class,
                'error_code' => $error->getCode(),
            ]);

            return redirect()->route('telegram.settings')
                ->with('error', 'Webhook gagal didaftarkan. Periksa token bot, secret, dan koneksi server.');
        }

        return redirect()->route('telegram.settings')->with('status', 'Webhook Telegram berhasil didaftarkan.');
    }

    private function botConfigured(): bool
    {
        $token = config('services.telegram.bot_token');
        $secret = config('services.telegram.webhook_secret');

        return is_string($token) && $token !== ''
            && is_string($secret) && preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secret) === 1;
    }
}

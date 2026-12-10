<?php

namespace App\Http\Controllers;

use App\Services\TelegramBotApiService;
use App\Services\TelegramBotCommandRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class TelegramBotCommandController extends Controller
{
    public function index(Request $request, TelegramBotCommandRegistry $registry): View
    {
        $this->authorizeAdmin($request);
        $tableReady = Schema::hasTable('telegram_bot_commands');
        if ($tableReady) $registry->ensureDefaults();

        $commands = $tableReady
            ? DB::table('telegram_bot_commands')->orderByDesc('is_custom')->orderBy('command')->get()
            : collect();

        return view('telegram.commands', [
            'commands' => $commands,
            'actions' => $registry->actions(),
            'tableReady' => $tableReady,
        ]);
    }

    public function store(Request $request, TelegramBotCommandRegistry $registry, TelegramBotApiService $bot): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(Schema::hasTable('telegram_bot_commands'), 503, 'Jalankan migrasi command Telegram terlebih dahulu.');

        $data = $request->validate([
            'command' => ['required', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_]{0,31}$/', 'unique:telegram_bot_commands,command'],
            'description' => ['required', 'string', 'max:256'],
            'action_key' => ['required', Rule::in(array_keys($registry->actions()))],
            'custom_reply' => [Rule::requiredIf($request->input('action_key') === 'custom_reply'), 'nullable', 'string', 'max:3500'],
        ]);

        DB::table('telegram_bot_commands')->insert([
            ...$data,
            'is_enabled' => true,
            'is_custom' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->redirectAfterMenuRefresh($bot, 'Command baru berhasil ditambahkan.');
    }

    public function update(Request $request, int $command, TelegramBotCommandRegistry $registry, TelegramBotApiService $bot): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(Schema::hasTable('telegram_bot_commands'), 503);

        $record = DB::table('telegram_bot_commands')->where('id', $command)->first();
        abort_unless($record, 404);

        $rules = [
            'description' => ['required', 'string', 'max:256'],
            'action_key' => ['required', Rule::in(array_keys($registry->actions()))],
            'custom_reply' => [Rule::requiredIf($request->input('action_key') === 'custom_reply'), 'nullable', 'string', 'max:3500'],
            'is_enabled' => ['required', 'boolean'],
        ];
        if ($record->is_custom) {
            $rules['command'] = [
                'required', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_]{0,31}$/',
                Rule::unique('telegram_bot_commands', 'command')->ignore($record->id),
            ];
        }
        $data = $request->validate($rules);

        DB::table('telegram_bot_commands')->where('id', $record->id)->update([
            'command' => $record->is_custom ? $data['command'] : $record->command,
            'description' => $data['description'],
            'action_key' => $data['action_key'],
            'custom_reply' => $data['action_key'] === 'custom_reply' ? ($data['custom_reply'] ?? null) : null,
            'is_enabled' => (bool) $data['is_enabled'],
            'updated_at' => now(),
        ]);

        return $this->redirectAfterMenuRefresh($bot, 'Pengaturan command berhasil disimpan.');
    }

    public function destroy(Request $request, int $command, TelegramBotApiService $bot): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $record = DB::table('telegram_bot_commands')->where('id', $command)->first();
        abort_unless($record && $record->is_custom, 404);
        DB::table('telegram_bot_commands')->where('id', $record->id)->delete();

        return $this->redirectAfterMenuRefresh($bot, 'Command khusus berhasil dihapus.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless(($request->attributes->get('currentUser')->role ?? null) === 'admin', 403);
    }

    private function redirectAfterMenuRefresh(TelegramBotApiService $bot, string $success): RedirectResponse
    {
        $token = config('services.telegram.bot_token');
        if (!is_string($token) || $token === '') {
            return redirect()->route('admin.telegram-commands.index')
                ->with('status', $success)
                ->with('error', 'Menu Telegram belum diperbarui karena token bot belum dikonfigurasi.');
        }

        try {
            $bot->setMyCommands();

            return redirect()->route('admin.telegram-commands.index')->with('status', $success.' Menu bot Telegram juga diperbarui.');
        } catch (Throwable $error) {
            Log::warning('Telegram command menu update failed.', ['exception' => $error::class]);

            return redirect()->route('admin.telegram-commands.index')
                ->with('status', $success)
                ->with('error', 'Command tersimpan, tetapi menu Telegram gagal diperbarui. Daftarkan ulang webhook untuk mencoba lagi.');
        }
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TelegramBotCommandRegistry
{
    /** @return array<string, string> */
    public function actions(): array
    {
        return [
            'help' => 'Tampilkan bantuan command',
            'todo' => 'Lihat to-do berdasarkan tanggal',
            'todo_add' => 'Tambah to-do hari ini',
            'todo_add_date' => 'Tambah to-do pada tanggal tertentu',
            'todo_done' => 'Tandai to-do selesai',
            'todo_undo' => 'Tandai to-do belum selesai',
            'todo_edit' => 'Edit to-do satu atau seluruh rangkaian',
            'todo_repeat' => 'Atur pengulangan to-do',
            'todo_delete' => 'Hapus to-do satu atau seluruh rangkaian',
            'tasks' => 'Lihat task aktif',
            'task_add' => 'Tambah task dengan tenggat hari ini',
            'task_add_date' => 'Tambah task dengan tenggat tertentu',
            'task_add_no_deadline' => 'Tambah task tanpa tenggat',
            'task_edit' => 'Ubah judul task',
            'task_deadline' => 'Atur atau hapus tenggat task',
            'task_repeat' => 'Atur pengulangan task',
            'task_done' => 'Tandai task selesai',
            'task_undo' => 'Tandai task belum selesai',
            'task_delete' => 'Hapus task dan subtugas',
            'money_summary' => 'Lihat ringkasan keuangan bulanan',
            'money_history' => 'Lihat riwayat transaksi bulanan',
            'money_add' => 'Catat transaksi dengan pilihan bertahap',
            'money_delete' => 'Hapus transaksi keuangan',
            'money_limit' => 'Atur limit pengeluaran bulanan',
            'upload_file' => 'Simpan file ke File Manager',
            'custom_reply' => 'Balas dengan teks khusus',
        ];
    }

    /** @return array<int, array{command: string, description: string, action_key: string}> */
    public function defaults(): array
    {
        return [
            ['command' => 'todo', 'description' => 'Lihat daftar to-do berdasarkan tanggal', 'action_key' => 'todo'],
            ['command' => 'todo_add', 'description' => 'Tambah to-do untuk hari ini', 'action_key' => 'todo_add'],
            ['command' => 'todo_add_date', 'description' => 'Tambah to-do pada tanggal tertentu', 'action_key' => 'todo_add_date'],
            ['command' => 'todo_done', 'description' => 'Tandai to-do selesai', 'action_key' => 'todo_done'],
            ['command' => 'todo_undo', 'description' => 'Tandai to-do belum selesai', 'action_key' => 'todo_undo'],
            ['command' => 'todo_edit', 'description' => 'Edit satu atau semua to-do berulang', 'action_key' => 'todo_edit'],
            ['command' => 'todo_repeat', 'description' => 'Atur pengulangan to-do', 'action_key' => 'todo_repeat'],
            ['command' => 'todo_delete', 'description' => 'Hapus satu atau semua to-do berulang', 'action_key' => 'todo_delete'],
            ['command' => 'tasks', 'description' => 'Lihat daftar task aktif', 'action_key' => 'tasks'],
            ['command' => 'task_add', 'description' => 'Tambah task dengan tenggat hari ini', 'action_key' => 'task_add'],
            ['command' => 'task_add_date', 'description' => 'Tambah task dengan tenggat tertentu', 'action_key' => 'task_add_date'],
            ['command' => 'task_add_no_deadline', 'description' => 'Tambah task tanpa tenggat', 'action_key' => 'task_add_no_deadline'],
            ['command' => 'task_edit', 'description' => 'Ubah judul task', 'action_key' => 'task_edit'],
            ['command' => 'task_deadline', 'description' => 'Atur atau hapus tenggat task', 'action_key' => 'task_deadline'],
            ['command' => 'task_repeat', 'description' => 'Atur pengulangan task', 'action_key' => 'task_repeat'],
            ['command' => 'task_done', 'description' => 'Tandai task selesai', 'action_key' => 'task_done'],
            ['command' => 'task_undo', 'description' => 'Tandai task belum selesai', 'action_key' => 'task_undo'],
            ['command' => 'task_delete', 'description' => 'Hapus task dan subtugas', 'action_key' => 'task_delete'],
            ['command' => 'money_summary', 'description' => 'Lihat ringkasan keuangan bulanan', 'action_key' => 'money_summary'],
            ['command' => 'money_history', 'description' => 'Lihat riwayat transaksi bulanan', 'action_key' => 'money_history'],
            ['command' => 'money_add', 'description' => 'Catat transaksi dengan pilihan bertahap', 'action_key' => 'money_add'],
            ['command' => 'money_delete', 'description' => 'Hapus transaksi keuangan', 'action_key' => 'money_delete'],
            ['command' => 'money_limit', 'description' => 'Atur limit pengeluaran bulanan', 'action_key' => 'money_limit'],
            ['command' => 'upload', 'description' => 'Kirim file untuk disimpan di File Manager', 'action_key' => 'upload_file'],
            ['command' => 'help', 'description' => 'Lihat bantuan bot', 'action_key' => 'help'],
        ];
    }

    public function ensureDefaults(): void
    {
        if (!Schema::hasTable('telegram_bot_commands')) return;

        foreach ($this->defaults() as $command) {
            DB::table('telegram_bot_commands')->insertOrIgnore([
                ...$command,
                'custom_reply' => null,
                'is_enabled' => true,
                'is_custom' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function find(string $command): ?object
    {
        if (!Schema::hasTable('telegram_bot_commands')) return null;

        return DB::table('telegram_bot_commands')->where('command', $command)->first();
    }

    /** @return array<int, array{command: string, description: string}> */
    public function menuCommands(): array
    {
        if (!Schema::hasTable('telegram_bot_commands')) {
            return array_map(static fn (array $item): array => [
                'command' => $item['command'],
                'description' => $item['description'],
            ], $this->defaults());
        }

        $this->ensureDefaults();

        return DB::table('telegram_bot_commands')
            ->where('is_enabled', true)
            ->orderBy('command')
            ->limit(100)
            ->get(['command', 'description'])
            ->map(static fn (object $item): array => [
                'command' => $item->command,
                'description' => $item->description,
            ])
            ->all();
    }
}

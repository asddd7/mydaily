<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class WhatsAppCommandService
{
    public function __construct(
        private readonly TaskCompletionService $taskCompletion,
        private readonly CloudflarePushSyncService $pushSync
    ) {
    }

    public function handle(string $messageId, string $sender, string $body): ?string
    {
        return DB::transaction(function () use ($messageId, $sender, $body): ?string {
            $inserted = DB::table('whatsapp_inbound_messages')->insertOrIgnore([
                'message_id' => $messageId,
                'sender' => $sender,
                'received_at' => now(),
            ]);

            if ($inserted === 0) {
                return null;
            }

            $account = DB::table('whatsapp_accounts')
                ->where('phone_number', $sender)
                ->orWhere('baileys_id', $sender)
                ->first();

            if ($account) {
                $reply = $this->runCommand((int) $account->user_id, trim($body));
            } else {
                $reply = $this->pairAccount($sender, trim($body));
            }

            DB::table('whatsapp_inbound_messages')
                ->where('message_id', $messageId)
                ->update(['processed_at' => now()]);

            return $reply;
        });
    }

    public function executeForUser(int $userId, string $body, string $linkInstruction = 'TAUTKAN <kode>'): string
    {
        return $this->runCommand($userId, trim($body), $linkInstruction);
    }

    private function pairAccount(string $sender, string $body): string
    {
        if (!preg_match('/^(?:LINK|TAUTKAN)\s+(\d{8})$/iu', $body, $matches)) {
            return 'Nomor ini belum nyambung ke MyDaily kamu. Bikin kode dulu di Pengaturan > WhatsApp Bot, terus kirim: tautkan 12345678';
        }

        $rateLimitKey = 'whatsapp-pair:'.hash('sha256', $sender);
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            return 'Kebanyakan percobaan nih. Coba lagi 15 menit lagi ya.';
        }

        RateLimiter::hit($rateLimitKey, 900);
        $codeHash = hash('sha256', $matches[1]);
        $account = DB::table('whatsapp_accounts')
            ->where('pairing_code_hash', $codeHash)
            ->where('pairing_expires_at', '>', now())
            ->lockForUpdate()
            ->first();

        if (!$account) {
            return 'Kodenya nggak cocok atau udah kedaluwarsa. Coba bikin kode baru dari MyDaily ya.';
        }

        $isBaileys = str_contains($sender, '@'); // contoh: 164853813620846@lid
        $targetColumn = $isBaileys ? 'baileys_id' : 'phone_number';

        // Cegah nomor/LID yang sama dipakai oleh akun MyDaily lain
        $usedByOther = DB::table('whatsapp_accounts')
            ->where('user_id', '!=', $account->user_id)
            ->where(function ($query) use ($sender) {
                $query->where('phone_number', $sender)
                    ->orWhere('baileys_id', $sender);
            })
            ->exists();

        if ($usedByOther) {
            return 'Nomor/ID WhatsApp ini sudah terhubung ke akun MyDaily lain.';
        }

        // Simpan hanya ke slot yang sesuai, biarkan slot lainnya tetap utuh
        DB::table('whatsapp_accounts')
            ->where('id', $account->id)
            ->update([
                $targetColumn => $sender,
                'pairing_code_hash' => null,
                'pairing_expires_at' => null,
                'linked_at' => $account->linked_at ?? now(),
                'updated_at' => now(),
            ]);

        $label = $isBaileys ? 'Baileys' : 'Meta Cloud API';
        return "Sip, akun {$label} kamu berhasil ditautkan. Slot lainnya tetap aman.";
    }

    private function moneySummary(int $userId, string $period): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            return 'Format periode tidak valid. Gunakan YYYY-MM.';
        }

        $username = DB::table('users')->where('id', $userId)->value('username');
        $totals = DB::table('money_plan')
            ->where('username', $username)
            ->whereYear('tanggal', (int) $m[1])
            ->whereMonth('tanggal', (int) $m[2])
            ->selectRaw("SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) AS income")
            ->selectRaw("SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) AS expense")
            ->selectRaw("SUM(CASE WHEN payment_method = 'cash' AND type = 'income' THEN amount WHEN payment_method = 'cash' AND type = 'expense' THEN -amount ELSE 0 END) AS cash")
            ->selectRaw("SUM(CASE WHEN payment_method = 'online' AND type = 'income' THEN amount WHEN payment_method = 'online' AND type = 'expense' THEN -amount ELSE 0 END) AS online")
            ->first();

        $income = (float) ($totals->income ?? 0);
        $expense = (float) ($totals->expense ?? 0);

        return "Keuangan kamu bulan {$period}:\n"
            .'Masuk: Rp '.number_format($income, 0, ',', '.')."\n"
            .'Keluar: Rp '.number_format($expense, 0, ',', '.')."\n"
            .'Selisih: Rp '.number_format($income - $expense, 0, ',', '.')."\n"
            .'Cash: Rp '.number_format((float) ($totals->cash ?? 0), 0, ',', '.')."\n"
            .'Online: Rp '.number_format((float) ($totals->online ?? 0), 0, ',', '.');
    }

    private function moneyHistory(int $userId, string $period): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            return 'Format periode tidak valid. Gunakan YYYY-MM.';
        }

        $username = DB::table('users')->where('id', $userId)->value('username');
        $rows = DB::table('money_plan')
            ->where('username', $username)
            ->whereYear('tanggal', (int) $m[1])
            ->whereMonth('tanggal', (int) $m[2])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'tanggal', 'type', 'category', 'amount', 'payment_method']);

        if ($rows->isEmpty()) {
            return "Belum ada catatan transaksi di bulan {$period}.";
        }

        $lines = ["Riwayat duit kamu bulan {$period}:"];
        foreach ($rows as $row) {
            $kind = $row->type === 'income' ? 'Masuk' : 'Keluar';
            $lines[] = "#{$row->id} {$row->tanggal} {$kind} Rp ".number_format((float) $row->amount, 0, ',', '.')." - {$row->category} ({$row->payment_method})";
        }
        $lines[] = '';
        $lines[] = 'Kalau mau hapus salah satunya, ketik: money hapus <id> konfirmasi';

        return implode("\n", $lines);
    }

    private function addMoneyTransaction(int $userId, string $type, string $method, string $amount, string $date, string $details): string
    {
        $parts = array_map('trim', explode('|', $details, 2));
        $category = $this->normalizeTitle($parts[0] ?? '');
        $description = $this->normalizeTitle($parts[1] ?? '');
        $value = (float) $amount;

        if ($category === '' || mb_strlen($category) > 100 || $value <= 0 || $value > 9999999999.99) {
            return 'Kategori wajib diisi (maks 100 karakter) dan nominal harus lebih dari 0.';
        }

        $username = DB::table('users')->where('id', $userId)->value('username');
        DB::table('money_plan')->insert([
            'username' => $username,
            'type' => $type,
            'category' => $category,
            'amount' => number_format($value, 2, '.', ''),
            'description' => $description !== '' ? mb_substr($description, 0, 1000) : null,
            'tanggal' => $date,
            'payment_method' => $method,
        ]);

        $label = $type === 'income' ? 'pemasukan' : 'pengeluaran';
        return "Oke, {$label} Rp ".number_format($value, 0, ',', '.')." buat {$category} ({$method}, {$date}) udah aku catat.";
    }

    private function runCommand(int $userId, string $body, string $linkInstruction = 'TAUTKAN <kode>'): string
    {

        if (preg_match('/^KALENDER(?:\s+(\d{4}-\d{2}))?$/iu', $body, $m)) {
            $period = ($m[1] ?? '') !== '' ? $m[1] : now()->format('Y-m');
            return $this->calendarList($userId, $period);
        }

        if (preg_match('/^KALENDER\s+TAMBAH\s+(\d{4}-\d{2}-\d{2})\s+(.+)$/isu', $body, $m)) {
            return $this->addCalendarMark($userId, $m[1], $m[2]);
        }

        if (preg_match('/^KALENDER\s+SELESAI\s+(\d+)$/iu', $body, $m)) {
            $updated = DB::table('calendar_marks')
                ->where('id', (int) $m[1])
                ->where('user_id', $userId)
                ->update(['selesai' => 1]);

            return $updated ? 'Mantap, agenda kalendernya udah ditandai selesai.' : 'Agenda kalender itu nggak ketemu nih.';
        }

        if (preg_match('/^KALENDER\s+HAPUS\s+(\d+)\s+KONFIRMASI$/iu', $body, $m)) {
            $deleted = DB::table('calendar_marks')
                ->where('id', (int) $m[1])
                ->where('user_id', $userId)
                ->delete();

            return $deleted > 0
                ? "Oke, agenda kalender #{$m[1]} udah dihapus."
                : "Agenda kalender #{$m[1]} nggak ketemu nih.";
        }

        if (preg_match('/^KALENDER\s+HAPUS\s+(\d+)$/iu', $body, $m)) {
            return "Biar nggak salah hapus, konfirmasi dulu ya dengan ketik:\nkalender hapus {$m[1]} konfirmasi";
        }

        if (preg_match('/^MONEY(?:\s+RINGKASAN)?(?:\s+(\d{4}-\d{2}))?$/iu', $body, $m)) {
            $period = ($m[1] ?? '') !== '' ? $m[1] : now()->format('Y-m');
            return $this->moneySummary($userId, $period);
        }

        if (preg_match('/^MONEY\s+RIWAYAT(?:\s+(\d{4}-\d{2}))?$/iu', $body, $m)) {
            $period = ($m[1] ?? '') !== '' ? $m[1] : now()->format('Y-m');
            return $this->moneyHistory($userId, $period);
        }

        if (preg_match('/^MONEY\s+TAMBAH\s+(income|expense)\s+(cash|online)\s+(\d+(?:\.\d{1,2})?)(?:\s+(\d{4}-\d{2}-\d{2}))?\s+(.+)$/isu', $body, $m)) {
            $date = ($m[4] ?? '') !== '' ? $m[4] : now()->toDateString();
            return $this->addMoneyTransaction($userId, strtolower($m[1]), strtolower($m[2]), $m[3], $date, $m[5]);
        }

        if (preg_match('/^MONEY\s+HAPUS\s+(\d+)\s+KONFIRMASI$/iu', $body, $m)) {
            $username = DB::table('users')->where('id', $userId)->value('username');
            $deleted = DB::table('money_plan')
                ->where('id', (int) $m[1])
                ->where('username', $username)
                ->delete();

            return $deleted > 0
                ? "Oke, transaksi #{$m[1]} udah aku hapus."
                : "Transaksi #{$m[1]} nggak ketemu nih.";
        }

        if (preg_match('/^MONEY\s+HAPUS\s+(\d+)$/iu', $body, $m)) {
            return "Biar nggak salah hapus, konfirmasi dulu ya dengan ketik:\nmoney hapus {$m[1]} konfirmasi";
        }

        if (preg_match('/^(?:BANTUAN|HELP)$/iu', $body)) {
            return $this->helpMessage($linkInstruction);
        }

        if (preg_match('/^DAFTAR$/iu', $body)) {
            return $this->listItems($userId);
        }

        if (preg_match('/^TODO\s+TAMBAH\s+(.+)$/isu', $body, $matches)) {
            $title = $this->normalizeTitle($matches[1]);
            if ($title === '' || mb_strlen($title) > 255) {
                return 'Judul to-do harus berisi 1-255 karakter.';
            }

            DB::table('daily_todos')->insert([
                'user_id' => $userId,
                'todo_date' => today()->toDateString(),
                'title' => $title,
                'is_completed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return "Siap, to-do hari ini ditambahin: {$title}";
        }

        if (preg_match('/^TODO\s+UBAH\s+(\d+)\s+(.+)$/isu', $body, $matches)) {
            $title = $this->normalizeTitle($matches[2]);
            if ($title === '' || mb_strlen($title) > 255) {
                return 'Judul to-do harus berisi 1-255 karakter.';
            }

            $updated = DB::table('daily_todos')
                ->where('id', (int) $matches[1])
                ->where('user_id', $userId)
                ->update(['title' => $title, 'updated_at' => now()]);

            return $updated ? 'To-do-nya udah aku ubah.' : 'To-do itu nggak ketemu atau nggak ada yang berubah.';
        }

        if (preg_match('/^TODO\s+SELESAI\s+(\d+)$/iu', $body, $matches)) {
            $updated = DB::table('daily_todos')
                ->where('id', (int) $matches[1])
                ->where('user_id', $userId)
                ->update(['is_completed' => true, 'updated_at' => now()]);

            return $updated ? 'Mantap, to-do-nya udah aku tandai kelar.' : 'To-do itu nggak ketemu nih.';
        }

        if (preg_match('/^TODO\s+HAPUS\s+(\d+)\s+KONFIRMASI$/iu', $body, $matches)) {
            $deleted = DB::table('daily_todos')
                ->where('id', (int) $matches[1])
                ->where('user_id', $userId)
                ->delete();

            return $deleted ? 'Oke, to-do-nya udah dihapus.' : 'To-do itu nggak ketemu nih.';
        }

        if (preg_match('/^TASK\s+TAMBAH\s+(?:(\d{4}-\d{2}-\d{2})\s+)?(?:(\d{1,2}[:.]\d{2})\s+)?(?:(once|every_minute|hourly|daily|weekly)\s+)?(.+)$/isu', $body, $matches)) {
            $deadlineInput = $matches[1] ?? '';
            $timeInput = $matches[2] ?? '';
            $repeatInput = strtolower($matches[3] ?? 'once');
            $deadline = Carbon::now('Asia/Jakarta')->toDateString();

            if ($deadlineInput !== '') {
                [$year, $month, $day] = array_map('intval', explode('-', $deadlineInput));
                if (!checkdate($month, $day, $year)) {
                    return 'Tanggal deadline tidak valid. Gunakan format YYYY-MM-DD.';
                }
                $deadline = $deadlineInput;
            }

            $reminderAtLocal = null;
            $reminderAtUtcIso = null;
            if ($timeInput !== '') {
                $normalizedTime = str_replace('.', ':', $timeInput);
                [$hour, $minute] = array_map('intval', explode(':', $normalizedTime));
                if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
                    return 'Jam pengingat tidak valid. Gunakan format HH:MM (contoh 15:45).';
                }
                $jakartaReminder = Carbon::createFromFormat(
                    'Y-m-d H:i',
                    sprintf('%s %02d:%02d', $deadline, $hour, $minute),
                    'Asia/Jakarta'
                );
                $reminderAtLocal = $jakartaReminder->format('Y-m-d H:i:s');
                $reminderAtUtcIso = $jakartaReminder->copy()->utc()->toISOString();
            }

            $title = $this->normalizeTitle($matches[4]);
            if ($title === '' || mb_strlen($title) > 100) {
                return 'Judul task harus berisi 1-100 karakter.';
            }

            $taskId = DB::table('tugas')->insertGetId([
                'user_id' => $userId,
                'nama_tugas' => $title,
                'deadline' => $deadline,
                'reminder_at' => $reminderAtLocal,
                'reminder_repeat_type' => $repeatInput,
                'reminder_sent_at' => null,
                'selesai' => false,
                'recurring_type' => 'none',
                'kategori' => 'casual',
                'urutan' => 0,
            ]);

            if ($reminderAtUtcIso !== null) {
                $this->pushSync->syncTask($taskId, $userId, $title, $reminderAtUtcIso, $repeatInput);
                $repeatLabel = $repeatInput === 'once' ? '' : ", ulang: {$repeatInput}";
                return "Siap, task baru udah masuk (tenggat {$deadline}, notif ".substr($reminderAtLocal, 11, 5)." WIB{$repeatLabel}): {$title}";
            }

            return "Siap, task baru udah masuk (tenggat {$deadline}): {$title}";
        }

        if (preg_match('/^TASK\s+NOTIF\s+(\d+)\s+(MATI|OFF)$/iu', $body, $matches)) {
            $taskId = (int) $matches[1];
            $updated = DB::table('tugas')
                ->where('id', $taskId)
                ->where('user_id', $userId)
                ->whereNull('parent_id')
                ->update([
                    'reminder_at' => null,
                    'reminder_sent_at' => null,
                ]);

            if (!$updated) {
                return 'Task itu nggak ketemu nih.';
            }

            $this->pushSync->deleteTask($taskId);
            return "Oke, notifikasi task #{$taskId} udah dimatiin.";
        }

        if (preg_match('/^TASK\s+NOTIF\s+(\d+)\s+(?:(\d{4}-\d{2}-\d{2})\s+)?(\d{1,2}[:.]\d{2})(?:\s+(once|every_minute|hourly|daily|weekly))?$/iu', $body, $matches)) {
            $taskId = (int) $matches[1];
            $task = DB::table('tugas')
                ->where('id', $taskId)
                ->where('user_id', $userId)
                ->whereNull('parent_id')
                ->first(['id', 'nama_tugas', 'deadline']);

            if (!$task) {
                return 'Task itu nggak ketemu nih.';
            }

            $date = ($matches[2] ?? '') !== '' ? $matches[2] : ($task->deadline ?: Carbon::now('Asia/Jakarta')->toDateString());
            $normalizedTime = str_replace('.', ':', $matches[3]);
            [$hour, $minute] = array_map('intval', explode(':', $normalizedTime));
            if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
                return 'Jam pengingat tidak valid. Gunakan format HH:MM (contoh 15:45).';
            }

            $repeatInput = strtolower($matches[4] ?? 'once');
            $jakartaReminder = Carbon::createFromFormat('Y-m-d H:i', sprintf('%s %02d:%02d', $date, $hour, $minute), 'Asia/Jakarta');

            DB::table('tugas')
                ->where('id', $taskId)
                ->update([
                    'reminder_at' => $jakartaReminder->format('Y-m-d H:i:s'),
                    'reminder_repeat_type' => $repeatInput,
                    'reminder_sent_at' => null,
                ]);

            $this->pushSync->syncTask(
                $taskId,
                $userId,
                $task->nama_tugas,
                $jakartaReminder->copy()->utc()->toISOString(),
                $repeatInput
            );

            return "Siap, notifikasi task #{$taskId} aktif buat {$date} jam ".sprintf('%02d:%02d', $hour, $minute)." WIB.";
        }

        if (preg_match('/^TASK\s+UBAH\s+(\d+)\s+(.+)$/isu', $body, $matches)) {
            $title = $this->normalizeTitle($matches[2]);
            if ($title === '' || mb_strlen($title) > 100) {
                return 'Judul task harus berisi 1-100 karakter.';
            }

            $updated = DB::table('tugas')
                ->where('id', (int) $matches[1])
                ->where('user_id', $userId)
                ->whereNull('parent_id')
                ->update(['nama_tugas' => $title]);

            return $updated ? 'Task-nya udah aku ubah.' : 'Task itu nggak ketemu atau nggak ada yang berubah.';
        }

        if (preg_match('/^TASK\s+SELESAI\s+(\d+)$/iu', $body, $matches)) {
            $taskId = (int) $matches[1];
            $exists = DB::table('tugas')
                ->where('id', $taskId)
                ->where('user_id', $userId)
                ->whereNull('parent_id')
                ->exists();

            if (!$exists) {
                return 'Task gak ketemu nih.';
            }

            $this->taskCompletion->setCompleted($userId, $taskId, true);

            return 'Mantap, task-nya udah beres.';
        }

        if (preg_match('/^TASK\s+HAPUS\s+(\d+)\s+KONFIRMASI$/iu', $body, $matches)) {
            $taskId = (int) $matches[1];
            $deleted = DB::transaction(function () use ($taskId, $userId): int {
                $exists = DB::table('tugas')
                    ->where('id', $taskId)
                    ->where('user_id', $userId)
                    ->whereNull('parent_id')
                    ->lockForUpdate()
                    ->exists();
                if (!$exists) {
                    return 0;
                }

                DB::table('tugas')->where('parent_id', $taskId)->where('user_id', $userId)->delete();

                return DB::table('tugas')->where('id', $taskId)->where('user_id', $userId)->delete();
            });

            return $deleted ? 'Oke, task sama subtugasnya udah aku hapus.' : 'Task itu nggak ketemu nih.';
        }

        if (preg_match('/^GAME$/iu', $body)) {
            return $this->gameStatus($userId);
        }

        if (preg_match('/^GAME\s+(SELESAI|BATAL)\s+SEMUA\s+(daily|weekly)$/iu', $body, $m)) {
            $isDone = strtoupper($m[1]) === 'SELESAI';
            return $this->setAllGameRoutinesStatus($userId, strtolower($m[2]), $isDone);
        }

        if (preg_match('/^GAME\s+(SELESAI|BATAL)\s+([a-z0-9_-]+)\s+(daily|weekly)$/iu', $body, $m)) {
            $isDone = strtoupper($m[1]) === 'SELESAI';
            return $this->setGameRoutineStatus($userId, $m[2], strtolower($m[3]), $isDone);
        }

        return 'Aku belum nangkep perintah itu. Coba ketik bantuan buat lihat apa aja yang bisa dipakai.';
    }

    private function setAllGameRoutinesStatus(int $userId, string $routineKey, bool $isDone): string
    {
        $this->syncGameDefaultMissions($userId);

        $updated = DB::table('game_activities')
            ->where('user_id', $userId)
            ->where('routine_key', $routineKey)
            ->update(['is_completed' => $isDone, 'updated_at' => now()]);

        $this->pushSync->syncGameRoutines($userId);

        $statusText = $isDone ? 'kelar' : 'dibuka lagi';
        return "Mantap, semua misi {$routineKey} ({$updated} game) udah ditandai {$statusText}.";
    }

    private function calendarList(int $userId, string $period): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            return 'Format periode tidak valid. Gunakan YYYY-MM.';
        }

        $rows = DB::table('calendar_marks')
            ->where('user_id', $userId)
            ->whereYear('tanggal', (int) $m[1])
            ->whereMonth('tanggal', (int) $m[2])
            ->orderBy('tanggal')
            ->orderBy('id')
            ->limit(25)
            ->get(['id', 'tanggal', 'title', 'description', 'selesai']);

        if ($rows->isEmpty()) {
            return "Belum ada penanda kalender di bulan {$period}.";
        }

        $lines = ["Agenda kalender bulan {$period}:"];
        foreach ($rows as $row) {
            $mark = $row->selesai ? '[x]' : '[ ]';
            $desc = trim((string) ($row->description ?? ''));
            $suffix = $desc !== '' ? ' — '.mb_substr($desc, 0, 80) : '';
            $lines[] = "{$mark} #{$row->id} {$row->tanggal} {$row->title}{$suffix}";
        }
        $lines[] = '';
        $lines[] = 'Tandai kelar: kalender selesai <id> | Hapus: kalender hapus <id> konfirmasi';

        return implode("\n", $lines);
    }

    private function addCalendarMark(int $userId, string $date, string $details): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (!checkdate($month, $day, $year)) {
            return 'Tanggal tidak valid. Gunakan format YYYY-MM-DD.';
        }

        $parts = array_map('trim', explode('|', $details, 2));
        $title = $this->normalizeTitle($parts[0] ?? '');
        $description = $this->normalizeTitle($parts[1] ?? '');

        if ($title === '' || mb_strlen($title) > 255) {
            return 'Judul agenda wajib diisi (maks 255 karakter).';
        }

        DB::table('calendar_marks')->insert([
            'user_id' => $userId,
            'tanggal' => $date,
            'title' => $title,
            'description' => $description !== '' ? $description : null,
            'selesai' => 0,
            'category' => 'general',
            'color' => '#3b82f6',
            'created_at' => now(),
        ]);

        return "Siap, agenda kalender udah ditambahin ({$date}): {$title}";
    }

    private function gameRules(): array
    {
        return [
            'arknights' => ['label' => 'Arknights', 'reset_hour' => 18, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'endfield' => ['label' => 'Endfield', 'reset_hour' => 3, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'starrail' => ['label' => 'Star Rail', 'reset_hour' => 3, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'silver-palace' => ['label' => 'Silver Palace', 'reset_hour' => 3, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'fgo-na' => ['label' => 'FGO NA', 'reset_hour' => 11, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
        ];
    }

    private function resolveGameKey(string $input): ?string
    {
        $key = strtolower(trim($input));
        $aliases = [
            'arknights' => 'arknights',
            'ak' => 'arknights',
            'endfield' => 'endfield',
            'ef' => 'endfield',
            'starrail' => 'starrail',
            'hsr' => 'starrail',
            'silver-palace' => 'silver-palace',
            'silverpalace' => 'silver-palace',
            'sp' => 'silver-palace',
            'fgo-na' => 'fgo-na',
            'fgona' => 'fgo-na',
            'fgo' => 'fgo-na',
            'fate' => 'fgo-na',
        ];

        return $aliases[$key] ?? null;
    }

    private function syncGameDefaultMissions(int $userId): void
    {
        $now = Carbon::now('Asia/Jakarta');

        foreach ($this->gameRules() as $gameKey => $rule) {
            $dailyBoundary = $now->copy()->startOfDay()->setTime($rule['reset_hour'], 0);
            $dailyPeriod = $now->lessThan($dailyBoundary)
                ? $dailyBoundary->copy()->subDay()->format('Ymd')
                : $dailyBoundary->format('Ymd');

            $weeklyBoundary = $now->copy()->startOfWeek(Carbon::MONDAY)->setTime($rule['reset_hour'], 0);
            $weeklyPeriod = $now->lessThan($weeklyBoundary)
                ? $weeklyBoundary->copy()->subWeek()->format('oW')
                : $weeklyBoundary->format('oW');

            foreach ([
                'daily' => [$rule['daily'], $dailyPeriod, sprintf('Reset setiap hari pukul %02d.00 WIB.', $rule['reset_hour'])],
                'weekly' => [$rule['weekly'], $weeklyPeriod, sprintf('Reset setiap Senin pukul %02d.00 WIB.', $rule['reset_hour'])],
            ] as $routineKey => [$title, $period, $description]) {
                DB::table('game_activities')->insertOrIgnore([
                    'user_id' => $userId,
                    'game_key' => $gameKey,
                    'routine_key' => $routineKey,
                    'type' => 'mission',
                    'title' => $title,
                    'description' => $description,
                    'is_completed' => false,
                    'reset_period' => $period,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('game_activities')
                    ->where('user_id', $userId)
                    ->where('game_key', $gameKey)
                    ->where('routine_key', $routineKey)
                    ->where('reset_period', '!=', $period)
                    ->update(['is_completed' => false, 'reset_period' => $period, 'updated_at' => now()]);
            }
        }
    }

    private function gameStatus(int $userId): string
    {
        $this->syncGameDefaultMissions($userId);

        $rows = DB::table('game_activities')
            ->where('user_id', $userId)
            ->whereNotNull('routine_key')
            ->get(['game_key', 'routine_key', 'is_completed'])
            ->groupBy('game_key');

        $lines = ['Progress misi game kamu:'];
        foreach ($this->gameRules() as $gameKey => $rule) {
            $items = $rows->get($gameKey, collect())->keyBy('routine_key');
            $daily = ($items->get('daily')?->is_completed) ? '[x]' : '[ ]';
            $weekly = ($items->get('weekly')?->is_completed) ? '[x]' : '[ ]';
            $lines[] = "• {$rule['label']} ({$gameKey}): {$daily} daily  {$weekly} weekly";
        }
        $lines[] = '';
        $lines[] = 'Tandai selesai: game selesai <game> <daily|weekly>';

        return implode("\n", $lines);
    }

    private function setGameRoutineStatus(int $userId, string $gameInput, string $routineKey, bool $isDone): string
    {
        $gameKey = $this->resolveGameKey($gameInput);
        if ($gameKey === null) {
            return 'Game tidak dikenal. Pilihan: arknights, endfield, starrail, silver-palace.';
        }

        $this->syncGameDefaultMissions($userId);

        $updated = DB::table('game_activities')
            ->where('user_id', $userId)
            ->where('game_key', $gameKey)
            ->where('routine_key', $routineKey)
            ->update(['is_completed' => $isDone, 'updated_at' => now()]);

        $this->pushSync->syncGameRoutines($userId);

        
        if (!$updated) {
            return "Misi {$routineKey} untuk {$gameKey} belum ketemu.";
        }

        $label = $this->gameRules()[$gameKey]['label'];
        $statusText = $isDone ? 'kelar' : 'dibuka lagi';
        return "Sip, misi {$routineKey} {$label} udah ditandai {$statusText}.";
    }

    private function listItems(int $userId): string
    {
        $todos = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->whereDate('todo_date', today()->toDateString())
            ->orderBy('id')
            ->limit(10)
            ->get(['id', 'title', 'is_completed']);
        $tasks = DB::table('tugas')
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->where('selesai', false)
            ->orderBy('deadline')
            ->orderBy('urutan')
            ->limit(10)
            ->get(['id', 'nama_tugas', 'deadline']);

        $lines = ['To-do hari ini:'];
        foreach ($todos as $todo) {
            $mark = $todo->is_completed ? '[x]' : '[ ]';
            $lines[] = "{$mark} #{$todo->id} ".mb_substr($todo->title, 0, 120);
        }
        if ($todos->isEmpty()) {
            $lines[] = 'Kosong nih, belum ada to-do.';
        }

        $lines[] = '';
        $lines[] = 'Task yang masih jalan:';
        foreach ($tasks as $task) {
            $lines[] = "[ ] #{$task->id} ".mb_substr($task->nama_tugas, 0, 120)." ({$task->deadline})";
        }
        if ($tasks->isEmpty()) {
            $lines[] = 'Aman, nggak ada task yang numpuk.';
        }
        $lines[] = '';
        $lines[] = 'Kirim BANTUAN untuk perintah.';

        return implode("\n", $lines);
    }

    private function normalizeTitle(string $title): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $title));
    }

    private function helpMessage(string $linkInstruction = 'tautkan <kode>'): string
    {
        return implode("\n", [
            'Ini yang bisa kamu lakuin bareng aku:',
            '• daftar — cek to-do hari ini & task aktif',
            '• todo tambah <judul>',
            '• todo ubah <id> <judul baru>',
            '• todo selesai <id>',
            '• todo hapus <id> konfirmasi',
            '• task tambah [YYYY-MM-DD] <judul>',
            '• task ubah <id> <judul baru>',
            '• task selesai <id>',
            '• task hapus <id> konfirmasi',
            '• money ringkasan [YYYY-MM]',
            '• money riwayat [YYYY-MM]',
            '• kalender [YYYY-MM]',
            '• kalender tambah <YYYY-MM-DD> <judul> | <catatan>',
            '• kalender selesai <id>',
            '• kalender hapus <id> konfirmasi',
            '• money tambah <income|expense> <cash|online> <nominal> <kategori> | <catatan>',
            '• money hapus <id> konfirmasi',
            '• game — cek misi daily & weekly semua game',
            '• game selesai|batal <arknights|endfield|starrail|silver-palace> <daily|weekly>',
            '• game selesai semua daily',
            '• game selesai semua weekly',
            '• task tambah [YYYY-MM-DD] [HH:MM] [once|daily|weekly] <judul>',
            '• task notif <id> [YYYY-MM-DD] <HH:MM> [once|daily|weekly] / mati',
            '',
            'Atau chat biasa aja juga bisa, nggak usah kaku (misal: "tambahin todo beli roti", "tadi jajan kopi 15k cash", "cek saldo bulan ini").',
            'Buat nyambungin akun: '.$linkInstruction.'.',
        ]);
    }
}

<?php

namespace App\Services;

use App\Http\Controllers\DailyTodoController;
use Illuminate\Support\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

class TelegramCommandService
{
    public function __construct(
        private readonly WhatsAppCommandService $commands,
        private readonly TaskCompletionService $taskCompletion,
        private readonly TelegramBotCommandRegistry $commandRegistry,
        private readonly TelegramFileUploadService $telegramFiles,
        private readonly TelegramMoneyReceiptService $telegramReceipts,
    )
    {
    }

    public function handle(int|string $updateId, string $chatId, ?string $username, string $body, ?array $media = null, ?UploadedFile $uploadedFile = null): ?string
    {
        return DB::transaction(function () use ($updateId, $chatId, $username, $body, $media, $uploadedFile): ?string {
            $inserted = DB::table('telegram_inbound_updates')->insertOrIgnore([
                'update_id' => $updateId,
                'chat_id' => $chatId,
                'received_at' => now(),
            ]);
            if ($inserted === 0) {
                return DB::table('telegram_inbound_updates')
                    ->where('update_id', $updateId)
                    ->value('reply_text');
            }

            $account = DB::table('telegram_accounts')->where('chat_id', $chatId)->first();
            if ($account) {
                if ($media !== null) {
                    $receiptSession = DB::table('telegram_command_sessions')
                        ->where('user_id', $account->user_id)
                        ->where('chat_id', $chatId)
                        ->where('flow_key', 'money_add_receipt')
                        ->first();
                    if ($receiptSession && Carbon::parse($receiptSession->expires_at)->isPast()) {
                        DB::table('telegram_command_sessions')->where('user_id', $account->user_id)->delete();
                        $reply = TelegramReplyPayload::withMarkup(
                            'Sesi bukti pembayaran sudah kedaluwarsa. Transaksi tetap tersimpan; tambahkan bukti dari halaman keuangan.',
                            ['remove_keyboard' => true],
                        );
                    } elseif ($receiptSession) {
                        $receiptData = json_decode((string) $receiptSession->data_json, true);
                        $transactionId = (int) ($receiptData['transaction_id'] ?? 0);
                        $result = $transactionId > 0
                            ? $this->telegramReceipts->store((int) $account->user_id, $transactionId, $media, $uploadedFile)
                            : ['saved' => false, 'message' => 'Transaksi tidak ditemukan.'];
                        if ($result['saved']) {
                            $receiptCount = DB::table('money_plan_receipts')->where('money_plan_id', $transactionId)->count();
                            if ($receiptCount >= 10) {
                                DB::table('telegram_command_sessions')->where('user_id', $account->user_id)->delete();
                                $reply = TelegramReplyPayload::withMarkup($result['message'].' Batas 10 foto per transaksi tercapai.', ['remove_keyboard' => true]);
                            } else {
                                $receiptData['receipt_count'] = $receiptCount;
                                $this->updateMoneyAddSession((int) $account->user_id, $chatId, 'money_add_receipt', $receiptData);
                                $reply = TelegramReplyPayload::withMarkup(
                                    $result['message'].' Kirim foto lain atau tekan Selesai.',
                                    $this->moneyAddKeyboard([['Selesai', 'Lewati']]),
                                );
                            }
                        } else {
                            $reply = TelegramReplyPayload::withMarkup($result['message'].' Kirim foto bukti yang valid atau tekan Lewati.', $this->moneyAddKeyboard([['Lewati']]));
                        }
                    } else {
                        $reply = $this->telegramFiles->store((int) $account->user_id, $media, $uploadedFile);
                    }
                } else {
                    $body = trim($body);
                    if (in_array(mb_strtolower($body), ['/cancel', 'batal'], true)) {
                        $session = DB::table('telegram_command_sessions')->where('user_id', $account->user_id)->first();
                        DB::table('telegram_command_sessions')->where('user_id', $account->user_id)->delete();
                        $message = $session?->flow_key === 'money_add_receipt'
                            ? 'Transaksi sudah dicatat. Penambahan bukti pembayaran dibatalkan.'
                            : 'Input transaksi dibatalkan.';
                        $reply = TelegramReplyPayload::withMarkup($message, ['remove_keyboard' => true]);
                    } else {
                        $reply = $this->advanceMoneyAddFlow((int) $account->user_id, $chatId, $body);
                    }
                    $reply ??= $this->runTelegramCommand((int) $account->user_id, $chatId, $body);
                    $reply ??= $this->commands->executeForUser((int) $account->user_id, trim($body), '/start <kode>');
                }
            } else {
                $reply = $this->pairAccount($chatId, $username, trim($body));
            }
            if ($reply !== null) {
                $payload = TelegramReplyPayload::decode($reply);
                $reply = $payload === null
                    ? mb_substr($reply, 0, 4096)
                    : TelegramReplyPayload::withMarkup(mb_substr($payload['text'], 0, 4096), $payload['reply_markup'] ?? []);
            }

            if (!$account) {
                $account = DB::table('telegram_accounts')->where('chat_id', $chatId)->first();
            }

            DB::table('telegram_inbound_updates')->where('update_id', $updateId)->update([
                'processed_at' => now(),
                'user_id' => $account?->user_id,
                'reply_text' => $reply,
            ]);

            return $reply;
        });
    }

    private function runTelegramCommand(int $userId, string $chatId, string $body): ?string
    {
        $body = preg_replace('/^\/([a-z0-9_]+)@[a-z0-9_]+/i', '/$1', $body) ?? $body;

        if (preg_match('/^\/([a-z][a-z0-9_]*)(?:\s+(.*))?$/isu', $body, $commandMatch)) {
            $configured = $this->commandRegistry->find(strtolower($commandMatch[1]));
            if ($configured) {
                if (!$configured->is_enabled) {
                    return 'Command ini sedang dinonaktifkan oleh administrator.';
                }

                $arguments = trim($commandMatch[2] ?? '');
                if ($configured->action_key === 'upload_file') {
                    return 'Kirim foto atau dokumen (gambar, video, PDF, Office, ZIP/RAR, atau TXT) ke chat bot. File hingga 20 MB akan disimpan di File Manager.';
                }
                if ($configured->action_key === 'custom_reply') {
                    return str_replace('{args}', $arguments, (string) $configured->custom_reply);
                }

                $body = '/'.$configured->action_key.($arguments === '' ? '' : ' '.$arguments);
            }
        }

        if (preg_match('/^\/(?:help|start)$/iu', $body)) {
            return $this->helpMessage();
        }
        if (preg_match('/^\/tasks?$/iu', $body)) {
            return $this->listTasks($userId);
        }
        if (preg_match('/^\/task_add\s+(.+)$/isu', $body, $matches)) {
            return $this->addTask($userId, today()->toDateString(), $matches[1]);
        }
        if (preg_match('/^\/task_add_date\s+(\d{4}-\d{2}-\d{2})\s+(.+)$/isu', $body, $matches)) {
            $date = $this->validDate($matches[1]);
            return $date ? $this->addTask($userId, $date, $matches[2]) : 'Format tanggal tidak valid. Gunakan YYYY-MM-DD.';
        }
        if (preg_match('/^\/task_add_no_deadline\s+(.+)$/isu', $body, $matches)) {
            return $this->addTask($userId, null, $matches[1]);
        }
        if (preg_match('/^\/task_edit\s+(\d+)\s+(.+)$/isu', $body, $matches)) {
            return $this->commands->executeForUser($userId, 'TASK UBAH '.$matches[1].' '.$matches[2], '/start <kode>');
        }
        if (preg_match('/^\/task_deadline\s+(\d+)\s+(\S+)$/iu', $body, $matches)) {
            $date = mb_strtolower($matches[2]) === 'hapus' ? null : $this->validDate($matches[2]);
            if (mb_strtolower($matches[2]) !== 'hapus' && $date === null) return 'Format tenggat tidak valid. Gunakan YYYY-MM-DD atau hapus.';
            $updated = DB::table('tugas')->where('id', (int) $matches[1])->where('user_id', $userId)->whereNull('parent_id')->update(['deadline' => $date]);
            return $updated ? ($date ? 'Tenggat task diperbarui: '.$date : 'Tenggat task dihapus.') : 'Task tidak ditemukan atau tenggat tidak berubah.';
        }
        if (preg_match('/^\/task_repeat\s+(\d+)\s+(none|daily|weekly|monthly|yearly)$/iu', $body, $matches)) {
            $taskId = (int) $matches[1];
            $type = strtolower($matches[2]);
            $task = DB::table('tugas')->where('id', $taskId)->where('user_id', $userId)->whereNull('parent_id')->first();
            if (!$task) return 'Task tidak ditemukan.';
            if ($type !== 'none' && !$task->deadline) return 'Task perlu tenggat sebelum pengulangan diaktifkan. Atur dengan /task_deadline '.$taskId.' YYYY-MM-DD.';
            DB::table('tugas')->where('id', $taskId)->where('user_id', $userId)->update(['recurring_type' => $type]);
            return $type === 'none' ? 'Pengulangan task dihentikan.' : 'Pengulangan task diatur: '.$type.'.';
        }
        if (preg_match('/^\/task_done\s+(\d+)$/iu', $body, $matches)) {
            return $this->setTaskCompleted($userId, (int) $matches[1], true);
        }
        if (preg_match('/^\/task_undo\s+(\d+)$/iu', $body, $matches)) {
            return $this->setTaskCompleted($userId, (int) $matches[1], false);
        }
        if (preg_match('/^\/task_delete\s+(\d+)\s+KONFIRMASI$/iu', $body, $matches)) {
            return $this->commands->executeForUser($userId, 'TASK HAPUS '.$matches[1].' KONFIRMASI', '/start <kode>');
        }
        if (preg_match('/^\/task_delete\s+\d+$/iu', $body)) {
            return 'Penghapusan perlu konfirmasi. Contoh: /task_delete 12 KONFIRMASI.';
        }
        if (preg_match('/^\/money(?:_summary)?(?:\s+(\d{4}-\d{2}))?$/iu', $body, $matches)) {
            $period = $matches[1] ?? now()->format('Y-m');
            return $this->moneySummary($userId, $period);
        }
        if (preg_match('/^\/money_history(?:\s+(\d{4}-\d{2}))?$/iu', $body, $matches)) {
            $period = $matches[1] ?? now()->format('Y-m');
            return $this->moneyHistory($userId, $period);
        }
        if (preg_match('/^\/money_add$/iu', $body)) {
            return $this->startMoneyAddFlow($userId, $chatId);
        }
        if (preg_match('/^\/money_add\s+(income|expense)\s+(cash|online)\s+(\d+(?:\.\d{1,2})?)(?:\s+(\d{4}-\d{2}-\d{2}))?\s+(.+)$/isu', $body, $matches)) {
            $date = isset($matches[4]) && $matches[4] !== '' ? $this->validDate($matches[4]) : today()->toDateString();
            if (!$date) return 'Format tanggal tidak valid. Gunakan YYYY-MM-DD.';
            return $this->addMoneyTransaction($userId, strtolower($matches[1]), strtolower($matches[2]), $matches[3], $date, $matches[5]);
        }
        if (preg_match('/^\/money_delete\s+(\d+)\s+KONFIRMASI$/iu', $body, $matches)) {
            $username = $this->telegramUsername($userId);
            $transactionId = (int) $matches[1];
            $receiptPaths = DB::table('money_plan_receipts as receipts')->join('money_plan', 'money_plan.id', '=', 'receipts.money_plan_id')
                ->where('money_plan.id', $transactionId)->where('money_plan.username', $username)->pluck('receipts.file_path');
            $deleted = DB::table('money_plan')->where('id', $transactionId)->where('username', $username)->delete();
            if (!$deleted) return 'Transaksi tidak ditemukan.';
            if ($receiptPaths->isNotEmpty()) Storage::disk('local')->delete($receiptPaths->all());
            return 'Transaksi berhasil dihapus.';
        }
        if (preg_match('/^\/money_delete\s+\d+$/iu', $body)) {
            return 'Penghapusan perlu konfirmasi. Contoh: /money_delete 25 KONFIRMASI.';
        }
        if (preg_match('/^\/money_limit\s+(cash|online)\s+(\d+(?:\.\d{1,2})?)$/iu', $body, $matches)) {
            $amount = (float) $matches[2];
            if ($amount <= 0 || $amount > 9999999999.99) return 'Limit harus lebih besar dari 0 dan maksimal Rp 9.999.999.999,99.';
            $period = now();
            DB::table('money_plan_limits')->updateOrInsert([
                'username' => $this->telegramUsername($userId),
                'period_year' => (int) $period->year,
                'period_month' => (int) $period->month,
                'payment_method' => strtolower($matches[1]),
            ], ['amount' => number_format($amount, 2, '.', ''), 'updated_at' => now(), 'created_at' => now()]);
            return 'Limit '.$matches[1].' bulan ini diatur menjadi Rp '.number_format($amount, 0, ',', '.').'.';
        }
        if (preg_match('/^\/todo(?:\s+(\d{4}-\d{2}-\d{2}))?$/iu', $body, $matches)) {
            $date = isset($matches[1]) ? $this->validDate($matches[1]) : today()->toDateString();
            return $date ? $this->listTodos($userId, $date) : 'Format tanggal tidak valid. Gunakan YYYY-MM-DD.';
        }
        if (preg_match('/^\/todo_add\s+(.+)$/isu', $body, $matches)) {
            return $this->addTodo($userId, today()->toDateString(), $matches[1]);
        }
        if (preg_match('/^\/todo_add_date\s+(\d{4}-\d{2}-\d{2})\s+(.+)$/isu', $body, $matches)) {
            $date = $this->validDate($matches[1]);
            return $date ? $this->addTodo($userId, $date, $matches[2]) : 'Format tanggal tidak valid. Gunakan YYYY-MM-DD.';
        }
        if (preg_match('/^\/todo_done\s+(\d+)$/iu', $body, $matches)) {
            return $this->setTodoCompleted($userId, (int) $matches[1], true);
        }
        if (preg_match('/^\/todo_undo\s+(\d+)$/iu', $body, $matches)) {
            return $this->setTodoCompleted($userId, (int) $matches[1], false);
        }
        if (preg_match('/^\/todo_edit\s+(\d+)\s+(?:(satu|semua)\s+)?(.+)$/isu', $body, $matches)) {
            $title = $this->normalizeTitle($matches[3]);
            if ($title === '' || mb_strlen($title) > 255) {
                return 'Judul to-do harus berisi 1-255 karakter.';
            }
            return $this->editTodo($userId, (int) $matches[1], $title, strtolower($matches[2] ?? 'semua'));
        }
        if (preg_match('/^\/todo_repeat\s+(\d+)\s+(\S+)$/iu', $body, $matches)) {
            return $this->setTodoRecurrence($userId, (int) $matches[1], strtolower($matches[2]));
        }
        if (preg_match('/^\/todo_delete\s+(\d+)(?:\s+(satu|semua))?\s+KONFIRMASI$/iu', $body, $matches)) {
            $scope = strtolower($matches[2] ?? 'satu');
            return $this->deleteTodo($userId, (int) $matches[1], $scope);
        }
        if (preg_match('/^\/todo_delete\s+(\d+)(?:\s+(satu|semua))?$/iu', $body)) {
            return 'Penghapusan perlu konfirmasi. Contoh: /todo_delete 12 satu KONFIRMASI atau /todo_delete 12 semua KONFIRMASI.';
        }

        return null;
    }

    private function listTasks(int $userId): string
    {
        $tasks = DB::table('tugas')->where('user_id', $userId)->whereNull('parent_id')->where('selesai', false)
            ->orderByRaw('deadline IS NULL')->orderBy('deadline')->orderBy('urutan')->limit(30)
            ->get(['id', 'nama_tugas', 'deadline', 'recurring_type']);
        if ($tasks->isEmpty()) return "Tidak ada task yang belum selesai.\nGunakan /task_add <judul> untuk menambahkan.";

        $lines = ['Task yang belum selesai:'];
        foreach ($tasks as $task) {
            $deadline = $task->deadline ? ' (tenggat '.$task->deadline.')' : ' (tanpa tenggat)';
            $repeat = $task->recurring_type && $task->recurring_type !== 'none' ? ' (berulang '.$task->recurring_type.')' : '';
            $lines[] = '[ ] TASK #'.$task->id.' '.mb_substr($task->nama_tugas, 0, 120).$deadline.$repeat;
        }
        $lines[] = '';
        $lines[] = 'Gunakan /task_done, /task_edit, /task_deadline, atau /task_delete dengan ID di atas.';
        return implode("\n", $lines);
    }

    private function addTask(int $userId, ?string $deadline, string $title): string
    {
        $title = $this->normalizeTitle($title);
        if ($title === '' || mb_strlen($title) > 100) return 'Judul task harus berisi 1-100 karakter.';
        DB::table('tugas')->insert([
            'user_id' => $userId, 'nama_tugas' => $title, 'deadline' => $deadline, 'selesai' => false,
            'recurring_type' => 'none', 'kategori' => 'casual', 'urutan' => 0,
        ]);
        return $deadline ? "Task ditambahkan dengan tenggat {$deadline}: {$title}" : 'Task ditambahkan tanpa tenggat: '.$title;
    }

    private function setTaskCompleted(int $userId, int $taskId, bool $completed): string
    {
        $exists = DB::table('tugas')->where('id', $taskId)->where('user_id', $userId)->whereNull('parent_id')->exists();
        if (!$exists) return 'Task tidak ditemukan.';
        $this->taskCompletion->setCompleted($userId, $taskId, $completed);
        return $completed ? 'Task ditandai selesai.' : 'Task ditandai belum selesai.';
    }

    private function telegramUsername(int $userId): string
    {
        return (string) DB::table('users')->where('id', $userId)->value('username');
    }

    private function moneySummary(int $userId, string $period): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $matches) || (int) $matches[2] < 1 || (int) $matches[2] > 12) {
            return 'Format periode tidak valid. Gunakan YYYY-MM.';
        }
        $username = $this->telegramUsername($userId);
        $totals = DB::table('money_plan')->where('username', $username)->whereYear('tanggal', (int) $matches[1])->whereMonth('tanggal', (int) $matches[2])
            ->selectRaw("SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) AS income")
            ->selectRaw("SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) AS expense")
            ->selectRaw("SUM(CASE WHEN payment_method = 'cash' AND type = 'income' THEN amount WHEN payment_method = 'cash' AND type = 'expense' THEN -amount ELSE 0 END) AS cash")
            ->selectRaw("SUM(CASE WHEN payment_method = 'online' AND type = 'income' THEN amount WHEN payment_method = 'online' AND type = 'expense' THEN -amount ELSE 0 END) AS online")
            ->first();
        $income = (float) ($totals->income ?? 0);
        $expense = (float) ($totals->expense ?? 0);
        return "Ringkasan keuangan {$period}:\nPemasukan: Rp ".number_format($income, 0, ',', '.')."\nPengeluaran: Rp ".number_format($expense, 0, ',', '.')."\nSelisih: Rp ".number_format($income - $expense, 0, ',', '.')."\nSaldo cash: Rp ".number_format((float) ($totals->cash ?? 0), 0, ',', '.')."\nSaldo online: Rp ".number_format((float) ($totals->online ?? 0), 0, ',', '.');
    }

    private function moneyHistory(int $userId, string $period): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $matches) || (int) $matches[2] < 1 || (int) $matches[2] > 12) {
            return 'Format periode tidak valid. Gunakan YYYY-MM.';
        }
        $transactions = DB::table('money_plan')->where('username', $this->telegramUsername($userId))->whereYear('tanggal', (int) $matches[1])->whereMonth('tanggal', (int) $matches[2])
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(20)->get(['id', 'tanggal', 'type', 'category', 'amount', 'payment_method']);
        if ($transactions->isEmpty()) return "Belum ada transaksi untuk {$period}.";
        $lines = ["Riwayat keuangan {$period}:"];
        foreach ($transactions as $transaction) {
            $kind = $transaction->type === 'income' ? 'Masuk' : 'Keluar';
            $lines[] = "#{$transaction->id} {$transaction->tanggal} {$kind} Rp ".number_format((float) $transaction->amount, 0, ',', '.')." - {$transaction->category} ({$transaction->payment_method})";
        }
        $lines[] = '';
        $lines[] = 'Hapus transaksi dengan /money_delete <id> KONFIRMASI.';
        return implode("\n", $lines);
    }

    private function addMoneyTransaction(int $userId, string $type, string $method, string $amount, string $date, string $details, ?int &$transactionId = null): string
    {
        $parts = array_map('trim', explode('|', $details, 2));
        $category = $this->normalizeTitle($parts[0] ?? '');
        $description = $this->normalizeTitle($parts[1] ?? '');
        $value = (float) $amount;
        if ($category === '' || mb_strlen($category) > 100 || $value <= 0 || $value > 9999999999.99) {
            return 'Kategori wajib diisi (maksimal 100 karakter) dan jumlah harus lebih besar dari 0.';
        }
        $transactionId = (int) DB::table('money_plan')->insertGetId([
            'username' => $this->telegramUsername($userId), 'type' => $type, 'category' => $category,
            'amount' => number_format($value, 2, '.', ''), 'description' => $description !== '' ? mb_substr($description, 0, 1000) : null,
            'tanggal' => $date, 'payment_method' => $method,
        ]);
        return ($type === 'income' ? 'Pemasukan' : 'Pengeluaran')." dicatat: Rp ".number_format($value, 0, ',', '.')." ({$category}, {$date}).";
    }

    private function startMoneyAddFlow(int $userId, string $chatId): string
    {
        DB::table('telegram_command_sessions')->updateOrInsert(
            ['user_id' => $userId],
            [
                'chat_id' => $chatId,
                'flow_key' => 'money_add_type',
                'data_json' => json_encode([], JSON_THROW_ON_ERROR),
                'expires_at' => now()->addMinutes(30),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        return TelegramReplyPayload::withMarkup(
            'Pilih jenis transaksi:',
            $this->moneyAddKeyboard([['Pemasukan', 'Pengeluaran']]),
        );
    }

    private function advanceMoneyAddFlow(int $userId, string $chatId, string $body): ?string
    {
        if ($body === '' || str_starts_with($body, '/')) {
            return null;
        }

        $session = DB::table('telegram_command_sessions')
            ->where('user_id', $userId)
            ->where('chat_id', $chatId)
            ->where('expires_at', '>', now())
            ->first();
        if (!$session) {
            DB::table('telegram_command_sessions')->where('user_id', $userId)->delete();
            return null;
        }

        $data = json_decode((string) $session->data_json, true);
        $data = is_array($data) ? $data : [];
        $choice = mb_strtolower(trim($body));

        if ($session->flow_key === 'money_add_type') {
            $type = match ($choice) {
                'pemasukan', 'income' => 'income',
                'pengeluaran', 'expense' => 'expense',
                default => null,
            };
            if ($type === null) {
                return TelegramReplyPayload::withMarkup('Pilih Pemasukan atau Pengeluaran dari tombol berikut:', $this->moneyAddKeyboard([['Pemasukan', 'Pengeluaran']]));
            }
            $data['type'] = $type;
            $this->updateMoneyAddSession($userId, $chatId, 'money_add_method', $data);
            return TelegramReplyPayload::withMarkup('Pilih metode pembayaran:', $this->moneyAddKeyboard([['Cash', 'Online']]));
        }

        if ($session->flow_key === 'money_add_method') {
            $method = match ($choice) {
                'tunai', 'cash' => 'cash',
                'online' => 'online',
                default => null,
            };
            if ($method === null) {
                return TelegramReplyPayload::withMarkup('Pilih Cash atau Online dari tombol berikut:', $this->moneyAddKeyboard([['Cash', 'Online']]));
            }
            $data['method'] = $method;
            $this->updateMoneyAddSession($userId, $chatId, 'money_add_amount', $data);
            return TelegramReplyPayload::withMarkup(
                'Ketik jumlah transaksi (contoh: 25000 atau 25000.50).',
                $this->moneyAddKeyboard([]),
            );
        }

        if ($session->flow_key === 'money_add_amount') {
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $choice) || (float) $choice <= 0 || (float) $choice > 9999999999.99) {
                return TelegramReplyPayload::withMarkup('Jumlah tidak valid. Ketik angka seperti 25000 atau 25000.50.', $this->moneyAddKeyboard([]));
            }
            $data['amount'] = $choice;
            $this->updateMoneyAddSession($userId, $chatId, 'money_add_details', $data);
            return TelegramReplyPayload::withMarkup(
                'Ketik kategori transaksi (tanggal otomatis hari ini). Catatan opsional bisa ditambahkan setelah tanda |, contoh: Makanan | makan siang.',
                $this->moneyAddKeyboard([]),
            );
        }

        if ($session->flow_key === 'money_add_details') {
            $category = trim(explode('|', $body, 2)[0] ?? '');
            if ($category === '' || mb_strlen($category) > 100) {
                return TelegramReplyPayload::withMarkup('Kategori wajib diisi dan maksimal 100 karakter. Silakan ketik ulang kategori.', $this->moneyAddKeyboard([]));
            }

            $reply = $this->addMoneyTransaction(
                $userId,
                $data['type'],
                $data['method'],
                $data['amount'],
                today()->toDateString(),
                $body,
                $transactionId,
            );
            if ($transactionId === null) {
                return TelegramReplyPayload::withMarkup($reply, $this->moneyAddKeyboard([['Lewati']]));
            }
            $data['transaction_id'] = $transactionId;
            $this->updateMoneyAddSession($userId, $chatId, 'money_add_receipt', $data);
            return TelegramReplyPayload::withMarkup(
                $reply."\nKirim foto bukti pembayaran (maksimal 10), atau tekan Lewati.",
                $this->moneyAddKeyboard([['Lewati']]),
            );
        }

        if ($session->flow_key === 'money_add_receipt') {
            if (in_array($choice, ['selesai', 'lewati', 'skip'], true)) {
                DB::table('telegram_command_sessions')->where('user_id', $userId)->delete();
                $receiptCount = (int) ($data['receipt_count'] ?? 0);
                $completion = $receiptCount > 0
                    ? "Transaksi sudah dicatat dengan {$receiptCount} foto bukti pembayaran."
                    : 'Transaksi sudah dicatat tanpa bukti pembayaran.';
                return TelegramReplyPayload::withMarkup($completion, ['remove_keyboard' => true]);
            }
            return TelegramReplyPayload::withMarkup(
                'Kirim foto bukti pembayaran, atau tekan Selesai.',
                $this->moneyAddKeyboard([['Selesai', 'Lewati']]),
            );
        }

        DB::table('telegram_command_sessions')->where('user_id', $userId)->delete();
        return null;
    }

    /** @param array<int, array<int, string>> $rows
     *  @return array<string, mixed>
     */
    private function moneyAddKeyboard(array $rows): array
    {
        $keyboard = array_map(
            static fn (array $row): array => array_map(static fn (string $text): array => ['text' => $text], $row),
            $rows,
        );
        $keyboard[] = [['text' => 'Batal']];

        return [
            'keyboard' => $keyboard,
            'resize_keyboard' => true,
            'one_time_keyboard' => true,
            'input_field_placeholder' => 'Pilih atau ketik jawaban',
        ];
    }

    /** @param array<string, string> $data */
    private function updateMoneyAddSession(int $userId, string $chatId, string $flow, array $data): void
    {
        DB::table('telegram_command_sessions')->where('user_id', $userId)->update([
            'chat_id' => $chatId,
            'flow_key' => $flow,
            'data_json' => json_encode($data, JSON_THROW_ON_ERROR),
            'expires_at' => now()->addMinutes(30),
            'updated_at' => now(),
        ]);
    }

    private function listTodos(int $userId, string $date): string
    {
        DailyTodoController::materializeRecurring($userId, $date);
        $todos = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->whereDate('todo_date', $date)
            ->where('is_deleted', false)
            ->orderBy('id')
            ->limit(30)
            ->get(['id', 'title', 'is_completed', 'recurring_type', 'recurring_days', 'recurring_source_id']);
        if ($todos->isEmpty()) {
            return "To-do {$date}: belum ada to-do.\nGunakan /todo_add <judul> untuk menambahkan.";
        }

        $sourceIds = $todos->pluck('recurring_source_id')->filter()->unique();
        $sources = DB::table('daily_todos')->where('user_id', $userId)->whereIn('id', $sourceIds)->get(['id', 'recurring_type', 'recurring_days'])->keyBy('id');
        $lines = ["To-do {$date}:"];
        foreach ($todos as $todo) {
            $source = $todo->recurring_source_id !== null ? ($sources[$todo->recurring_source_id] ?? null) : $todo;
            $repeat = $source?->recurring_type === 'weekly_custom'
                ? ' ('.implode(', ', $this->weekdayLabels($source->recurring_days)).')'
                : (($source?->recurring_type && $source->recurring_type !== 'none') ? ' (berulang '.$source->recurring_type.')' : '');
            $mark = $todo->is_completed ? '[x]' : '[ ]';
            $lines[] = "{$mark} TODO #{$todo->id} ".mb_substr($todo->title, 0, 120).$repeat;
        }

        $lines[] = '';
        $lines[] = 'Gunakan /todo_done, /todo_edit, atau /todo_delete dengan ID di atas.';

        return implode("\n", $lines);
    }

    private function addTodo(int $userId, string $date, string $title): string
    {
        $title = $this->normalizeTitle($title);
        if ($title === '' || mb_strlen($title) > 255) {
            return 'Judul to-do harus berisi 1-255 karakter.';
        }

        DB::table('daily_todos')->insert([
            'user_id' => $userId,
            'todo_date' => $date,
            'title' => $title,
            'recurring_type' => 'none',
            'recurring_days' => null,
            'is_completed' => false,
            'is_deleted' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return "To-do ditambahkan untuk {$date}: {$title}";
    }

    private function setTodoCompleted(int $userId, int $todoId, bool $completed): string
    {
        $updated = DB::table('daily_todos')
            ->where('id', $todoId)
            ->where('user_id', $userId)
            ->where('is_deleted', false)
            ->update(['is_completed' => $completed, 'updated_at' => now()]);

        return $updated
            ? ($completed ? 'To-do ditandai selesai.' : 'To-do ditandai belum selesai.')
            : 'To-do tidak ditemukan.';
    }

    private function editTodo(int $userId, int $todoId, string $title, string $scope): string
    {
        $todo = DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->where('is_deleted', false)->first();
        if (!$todo) return 'To-do tidak ditemukan.';

        $sourceId = $todo->recurring_source_id ?? $todo->id;
        $source = DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $userId)->first();
        if (!$source) return 'To-do tidak ditemukan.';

        if ($scope === 'semua' && ($source->recurring_type !== 'none' || $todo->recurring_source_id !== null)) {
            DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $userId)->update(['title' => $title, 'updated_at' => now()]);
            DB::table('daily_todos')->where('recurring_source_id', $sourceId)->where('user_id', $userId)->update(['title' => $title, 'updated_at' => now()]);
        } elseif ($scope === 'satu' && $todo->recurring_source_id === null && $source->recurring_type !== 'none') {
            $newSourceId = DB::table('daily_todos')->insertGetId([
                'user_id' => $userId,
                'todo_date' => $source->todo_date,
                'title' => $source->title,
                'recurring_type' => $source->recurring_type,
                'recurring_days' => $source->recurring_days,
                'is_deleted' => true,
                'is_completed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('daily_todos')->where('recurring_source_id', $sourceId)->where('user_id', $userId)->update(['recurring_source_id' => $newSourceId]);
            DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->update([
                'title' => $title,
                'recurring_type' => 'none',
                'recurring_days' => null,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->update(['title' => $title, 'updated_at' => now()]);
        }

        return $scope === 'semua' ? 'To-do berhasil diubah pada seluruh rangkaian.' : 'To-do berhasil diubah.';
    }

    private function setTodoRecurrence(int $userId, int $todoId, string $pattern): string
    {
        $todo = DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->where('is_deleted', false)->first();
        if (!$todo) return 'To-do tidak ditemukan.';

        $type = $pattern;
        $days = null;
        if (str_starts_with($pattern, 'days:')) {
            $days = $this->parseWeekdays(substr($pattern, 5));
            if ($days === null) return 'Hari tidak valid. Contoh: /todo_repeat 12 days:senin,rabu.';
            $type = 'weekly_custom';
        }
        if (!in_array($type, ['none', 'daily', 'weekly', 'monthly', 'yearly', 'weekly_custom'], true)) {
            return 'Pola tidak dikenal. Gunakan none, daily, weekly, monthly, yearly, atau days:senin,rabu.';
        }
        if ($type === 'weekly_custom' && $days === null) return 'Gunakan pola days:senin,rabu untuk memilih hari tertentu.';

        $sourceId = $todo->recurring_source_id ?? $todo->id;
        DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $userId)->update([
            'recurring_type' => $type,
            'recurring_days' => $days ? implode(',', $days) : null,
            'updated_at' => now(),
        ]);

        return $type === 'none' ? 'Pengulangan to-do dihentikan.' : 'Pola pengulangan to-do berhasil diperbarui.';
    }

    private function deleteTodo(int $userId, int $todoId, string $scope): string
    {
        if (!in_array($scope, ['satu', 'semua'], true)) return 'Pilih jangkauan satu atau semua.';
        $todo = DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->where('is_deleted', false)->first();
        if (!$todo) return 'To-do tidak ditemukan.';

        $sourceId = $todo->recurring_source_id ?? $todo->id;
        $source = DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $userId)->first();
        $hasSeries = $source && ($source->recurring_type !== 'none' || $todo->recurring_source_id !== null);
        if ($scope === 'semua' && $hasSeries) {
            DB::table('daily_todos')->where('recurring_source_id', $sourceId)->where('user_id', $userId)->delete();
            DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $userId)->delete();
        } elseif ($source && $source->recurring_type !== 'none') {
            DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->update(['is_deleted' => true, 'updated_at' => now()]);
        } elseif ($todo->recurring_source_id !== null) {
            DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->update(['is_deleted' => true, 'updated_at' => now()]);
        } else {
            DB::table('daily_todos')->where('id', $todoId)->where('user_id', $userId)->delete();
        }

        return $scope === 'semua' ? 'Seluruh rangkaian to-do berhasil dihapus.' : 'To-do berhasil dihapus.';
    }

    private function validDate(string $date): ?string
    {
        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable) {
            return null;
        }

        return $parsed && $parsed->format('Y-m-d') === $date ? $date : null;
    }

    private function normalizeTitle(string $title): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $title));
    }

    /** @return array<int, int>|null */
    private function parseWeekdays(string $value): ?array
    {
        $mapping = [
            'senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, 'sabtu' => 6, 'minggu' => 0,
            'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 0,
        ];
        $days = [];
        foreach (explode(',', mb_strtolower($value)) as $day) {
            $day = trim($day);
            if (!array_key_exists($day, $mapping)) return null;
            $days[] = $mapping[$day];
        }

        return $days === [] ? null : array_values(array_unique($days));
    }

    /** @return array<int, string> */
    private function weekdayLabels(?string $days): array
    {
        $labels = [0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];
        return array_map(static fn (string $day): string => $labels[(int) $day] ?? $day, explode(',', (string) $days));
    }

    private function helpMessage(): string
    {
        $commands = $this->commandRegistry->menuCommands();
        if ($commands === []) {
            return 'Belum ada command Telegram yang diaktifkan.';
        }

        return "Command Telegram yang aktif:\n".implode("\n", array_map(
            static fn (array $command): string => '/'.$command['command'].' - '.$command['description'],
            $commands
        ));
    }

    public function clearReply(int|string $updateId, int|string $userId): bool
    {
        $updates = DB::table('telegram_inbound_updates')
            ->where('update_id', $updateId)
            ->where('user_id', $userId);
        if (!$updates->exists()) {
            return false;
        }

        $updates->update(['reply_text' => null]);

        return true;
    }

    private function pairAccount(string $chatId, ?string $username, string $body): string
    {
        $code = null;
        if (preg_match('/^(?:\/start|LINK|TAUTKAN)(?:\s+(\d{8}))?$/iu', $body, $matches)) {
            $code = $matches[1] ?? null;
        }
        if (!$code) {
            return "Chat Telegram ini belum terhubung ke MyDaily. Buat kode di Pengaturan > Telegram Bot, lalu kirim /start 12345678.";
        }

        $rateLimitKey = 'telegram-pair:'.hash('sha256', $chatId);
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            return 'Terlalu banyak percobaan. Coba tautkan kembali dalam 15 menit.';
        }
        RateLimiter::hit($rateLimitKey, 900);

        $account = DB::table('telegram_accounts')
            ->where('pairing_code_hash', hash('sha256', $code))
            ->where('pairing_expires_at', '>', now())
            ->lockForUpdate()
            ->first();
        if (!$account) {
            return 'Kode tautan tidak valid atau sudah kedaluwarsa. Buat kode baru dari MyDaily.';
        }

        if (DB::table('telegram_accounts')->where('chat_id', $chatId)->exists()) {
            return 'Chat Telegram ini sudah terhubung ke akun MyDaily lain.';
        }

        DB::table('telegram_accounts')->where('id', $account->id)->update([
            'chat_id' => $chatId,
            'telegram_username' => $username,
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'linked_at' => now(),
            'updated_at' => now(),
        ]);
        RateLimiter::clear($rateLimitKey);

        return "Akun MyDaily berhasil ditautkan.\nKirim BANTUAN untuk melihat perintah.";
    }
}

<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

class TelegramMoneyReceiptService
{
    private const MAX_RECEIPT_SIZE = 10 * 1024 * 1024;

    public function __construct(private readonly TelegramBotApiService $bot)
    {
    }

    /**
     * @param array<string, mixed> $media
     * @return array{saved: bool, message: string}
     */
    public function store(int $userId, int $transactionId, array $media, ?UploadedFile $uploadedFile = null): array
    {
        $transaction = DB::table('money_plan')
            ->where('id', $transactionId)
            ->where('username', DB::table('users')->where('id', $userId)->value('username'))
            ->first();
        if (!$transaction) {
            return ['saved' => false, 'message' => 'Transaksi tidak ditemukan untuk akun ini.'];
        }
        if (DB::table('money_plan_receipts')->where('money_plan_id', $transactionId)->count() >= 10) {
            return ['saved' => false, 'message' => 'Satu transaksi maksimal memiliki 10 foto bukti.'];
        }

        $fileId = $media['file_id'] ?? null;
        $fileName = $media['file_name'] ?? null;
        $declaredSize = $media['file_size'] ?? null;
        if (!is_string($fileId) || $fileId === '' || strlen($fileId) > 512) {
            return ['saved' => false, 'message' => 'File Telegram tidak dapat dibaca. Kirim ulang foto bukti.'];
        }
        if ($declaredSize !== null && (!is_int($declaredSize) || $declaredSize < 0 || $declaredSize > self::MAX_RECEIPT_SIZE)) {
            return ['saved' => false, 'message' => 'Ukuran bukti maksimal 10 MB.'];
        }
        if (!is_string($fileName) || $fileName === '') {
            $fileName = ($media['kind'] ?? null) === 'photo' ? 'telegram_receipt.jpg' : '';
        }
        $fileName = $this->sanitizeName($fileName);
        if ($fileName === '') {
            return ['saved' => false, 'message' => 'Kirim foto JPG, PNG, atau WEBP sebagai bukti pembayaran.'];
        }

        $temporaryPath = null;
        try {
            if ($uploadedFile === null) {
                $temporaryPath = tempnam(sys_get_temp_dir(), 'mydaily-receipt-');
                if ($temporaryPath === false) {
                    throw new RuntimeException('Unable to create a temporary Telegram receipt file.');
                }

                $telegramFile = $this->bot->getFile($fileId);
                $response = $this->bot->downloadFile($telegramFile['file_path'], $temporaryPath);
                if (!$response->successful()) {
                    throw new RuntimeException('Telegram receipt download failed.');
                }

                $size = filesize($temporaryPath);
                if ($size === false || $size < 1) {
                    return ['saved' => false, 'message' => 'Foto bukti kosong atau tidak dapat diunduh.'];
                }
                if ($size > self::MAX_RECEIPT_SIZE) {
                    return ['saved' => false, 'message' => 'Ukuran bukti maksimal 10 MB.'];
                }

                $uploadedFile = new UploadedFile($temporaryPath, $fileName, null, UPLOAD_ERR_OK, true);
            }

            $size = $uploadedFile->getSize();
            if (!is_int($size) || $size < 1) {
                return ['saved' => false, 'message' => 'Foto bukti kosong atau tidak dapat dibaca.'];
            }
            if ($size > self::MAX_RECEIPT_SIZE) {
                return ['saved' => false, 'message' => 'Ukuran bukti maksimal 10 MB.'];
            }

            $validator = Validator::make(
                ['receipt' => $uploadedFile],
                ['receipt' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']],
            );
            if ($validator->fails()) {
                return ['saved' => false, 'message' => 'Bukti harus berupa gambar JPG, PNG, atau WEBP maksimal 10 MB.'];
            }

            $path = Storage::disk('local')->putFile('money-receipts/'.$transactionId, $uploadedFile);
            if (!is_string($path) || $path === '') {
                throw new RuntimeException('Unable to store Telegram payment receipt.');
            }

            try {
                DB::table('money_plan_receipts')->insert([
                    'money_plan_id' => $transactionId,
                    'file_path' => $path,
                    'original_name' => mb_substr($fileName, 0, 255),
                    'mime_type' => $uploadedFile->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $size,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (Throwable $error) {
                Storage::disk('local')->delete($path);
                throw $error;
            }

            return ['saved' => true, 'message' => 'Bukti pembayaran berhasil disimpan pada transaksi ini.'];
        } finally {
            if ($temporaryPath !== null && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    private function sanitizeName(string $name): string
    {
        $name = str_replace(['/', '\\'], '_', trim($name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return trim($name, " .\t\n\r\0\x0B");
    }
}

<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TelegramFileUploadService
{
    private const MAX_FILE_SIZE = 20 * 1024 * 1024;

    private const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif',
        'mp4', 'mov', 'avi', 'mkv', 'webm',
        'pdf', 'doc', 'docx', 'xls', 'xlsx',
        'zip', 'rar', 'txt',
    ];

    public function __construct(private readonly TelegramBotApiService $bot)
    {
    }

    /** @param array<string, mixed> $media */
    public function store(int $userId, array $media, ?UploadedFile $uploadedFile = null): string
    {
        $fileId = $media['file_id'] ?? null;
        $fileName = $media['file_name'] ?? null;
        $declaredSize = $media['file_size'] ?? null;

        if (!is_string($fileId) || $fileId === '' || strlen($fileId) > 512) {
            return 'File Telegram tidak dapat dibaca. Kirim ulang file tersebut.';
        }
        if ($declaredSize !== null && (!is_int($declaredSize) || $declaredSize < 0 || $declaredSize > self::MAX_FILE_SIZE)) {
            return 'Ukuran file melebihi batas Telegram, yaitu 20 MB.';
        }
        if (!is_string($fileName) || $fileName === '') {
            $fileName = match ($media['kind'] ?? null) {
                'photo' => 'telegram_photo.jpg',
                'video' => 'telegram_video.mp4',
                default => '',
            };
        }

        $displayName = $this->sanitizeDisplayName($fileName);
        $extension = strtolower(pathinfo($displayName, PATHINFO_EXTENSION));
        if ($displayName === '' || !in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return 'Jenis file ini belum didukung File Manager. Kirim gambar, video, PDF, dokumen Office, ZIP/RAR, atau TXT.';
        }
        if (mb_strlen($displayName) > 255) {
            $baseName = pathinfo($displayName, PATHINFO_FILENAME);
            $displayName = mb_substr($baseName, 0, max(1, 254 - mb_strlen($extension))).'.'.$extension;
        }

        $temporaryPath = null;
        $storedPath = null;
        try {
            $directory = base_path('uploads/files');
            File::ensureDirectoryExists($directory);
            $physicalName = Str::random(64).'.'.$extension;
            $storedPath = $directory.DIRECTORY_SEPARATOR.$physicalName;

            if ($uploadedFile !== null) {
                $size = $uploadedFile->getSize();
                if (!is_int($size) || $size < 1) {
                    return 'File kosong atau tidak dapat diunggah.';
                }
                if ($size > self::MAX_FILE_SIZE) {
                    return 'Ukuran file melebihi batas Telegram, yaitu 20 MB.';
                }
                $uploadedFile->move($directory, $physicalName);
            } else {
                $temporaryPath = tempnam(sys_get_temp_dir(), 'mydaily-telegram-');
                if ($temporaryPath === false) {
                    throw new RuntimeException('Unable to create a temporary file for Telegram upload.');
                }
                $telegramFile = $this->bot->getFile($fileId);
                $response = $this->bot->downloadFile($telegramFile['file_path'], $temporaryPath);
                if (!$response->successful()) {
                    throw new RuntimeException('Telegram file download failed.');
                }

                $size = filesize($temporaryPath);
                if ($size === false || $size < 1) {
                    return 'File kosong atau tidak dapat diunduh.';
                }
                if ($size > self::MAX_FILE_SIZE) {
                    return 'Ukuran file melebihi batas Telegram, yaitu 20 MB.';
                }
                if (!@rename($temporaryPath, $storedPath)) {
                    if (!@copy($temporaryPath, $storedPath)) {
                        throw new RuntimeException('Unable to move the Telegram upload into File Manager storage.');
                    }
                }
            }

            try {
                DB::table('file_manager')->insert([
                    'user_id' => $userId,
                    'folder_id' => null,
                    'file_name' => $physicalName,
                    'file_original' => $displayName,
                    'file_size' => $size,
                    'file_type' => $extension,
                    'created_at' => now(),
                ]);
            } catch (Throwable $error) {
                File::delete($storedPath);
                $storedPath = null;
                throw $error;
            }

            return 'File berhasil diunggah ke File Manager: '.$displayName;
        } finally {
            if ($temporaryPath !== null && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    private function sanitizeDisplayName(string $name): string
    {
        $name = str_replace(['/', '\\'], '_', trim($name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return trim($name, " .\t\n\r\0\x0B");
    }
}

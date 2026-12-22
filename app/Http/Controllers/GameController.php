<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class GameController extends Controller
{
    public function index(): View
    {
        $workerBaseUrl = rtrim((string) config('services.cloudflare_push.url'), '/');
        $arknightsApiUrl = filter_var($workerBaseUrl, FILTER_VALIDATE_URL)
            && str_starts_with($workerBaseUrl, 'https://')
            ? $workerBaseUrl.'/games/arknights'
            : null;
        $games = [
            [
                'key' => 'arknights',
                'name' => 'Arknights',
                'short_name' => 'AK',
                'accent' => '#2563eb',
                'description' => 'Event, misi, dan jadwal aktivitas Arknights.',
                'items' => [
                    [
                        'type' => 'event',
                        'title' => 'Event contoh: Operasi spesial',
                        'description' => 'Contoh event yang sedang berjalan. Data resmi akan terhubung pada tahap API.',
                        'ends_at' => now()->addDays(3)->addHours(8)->toIso8601String(),
                    ],
                    [
                        'type' => 'mission',
                        'title' => 'Misi contoh: Harian',
                        'description' => 'Selesaikan misi harian sebelum reset berikutnya.',
                        'ends_at' => now()->addHours(9)->toIso8601String(),
                    ],
                ],
            ],
            [
                'key' => 'endfield',
                'name' => 'Arknights: Endfield',
                'short_name' => 'EF',
                'accent' => '#f97316',
                'description' => 'Event dan misi Arknights: Endfield.',
                'activity_api_url' => 'https://starrailassistant.top/api/v1/activity/end-en-US.json',
                'items' => [
                    [
                        'type' => 'event',
                        'title' => 'Event contoh: Penjelajahan',
                        'description' => 'Contoh jadwal event yang masih aktif.',
                        'ends_at' => now()->addDays(5)->toIso8601String(),
                    ],
                    [
                        'type' => 'mission',
                        'title' => 'Misi contoh: Produksi',
                        'description' => 'Contoh misi produksi dengan batas waktu.',
                        'ends_at' => now()->addHours(14)->toIso8601String(),
                    ],
                ],
            ],
            [
                'key' => 'starrail',
                'name' => 'Honkai: Star Rail',
                'short_name' => 'HSR',
                'accent' => '#7c3aed',
                'description' => 'Event dan misi Honkai: Star Rail.',
                'activity_api_url' => 'https://starrailassistant.top/api/v1/activity/sr-en-US.json',
                'items' => [
                    [
                        'type' => 'event',
                        'title' => 'Event contoh: Perjalanan baru',
                        'description' => 'Contoh event yang sedang berjalan.',
                        'ends_at' => now()->addDays(7)->toIso8601String(),
                    ],
                    [
                        'type' => 'mission',
                        'title' => 'Misi contoh: Daily Training',
                        'description' => 'Contoh misi harian sebelum reset.',
                        'ends_at' => now()->addHours(6)->toIso8601String(),
                    ],
                ],
            ],
            [
                'key' => 'silver-palace',
                'name' => 'Silver Palace',
                'short_name' => 'SP',
                'accent' => '#0891b2',
                'description' => 'Event dan misi Silver Palace.',
                'activity_api_url' => 'https://gamecal.nv5.me/api/events/silverpalace',
                'items' => [
                    [
                        'type' => 'event',
                        'title' => 'Event contoh: Penyidikan',
                        'description' => 'Contoh event sementara menunggu API resmi.',
                        'ends_at' => now()->addDays(4)->toIso8601String(),
                    ],
                    [
                        'type' => 'mission',
                        'title' => 'Misi contoh: Kasus harian',
                        'description' => 'Contoh misi harian untuk halaman game.',
                        'ends_at' => now()->addHours(11)->toIso8601String(),
                    ],
                ],
            ],
        ];

        $selectedGame = request()->query('game');
        $selectedGame = is_string($selectedGame)
            ? collect($games)->firstWhere('key', $selectedGame)
            : null;

        return view('games.index', [
            'games' => $selectedGame ? [$selectedGame] : $games,
            'arknightsApiUrl' => $arknightsApiUrl,
        ]);
    }
}

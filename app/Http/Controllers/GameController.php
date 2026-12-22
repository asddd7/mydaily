<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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
                'activity_api_url' => route('games.silver-palace-activities'),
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

    public function silverPalaceActivities(): JsonResponse
    {
        try {
            $data = Cache::remember('games.silver-palace.activities', now()->addMinutes(10), function (): array {
                $response = Http::acceptJson()
                    ->connectTimeout(5)
                    ->timeout(12)
                    ->get('https://gamecal.nv5.me/api/events/silverpalace')
                    ->throw();
                $payload = $response->json();
                if (!is_array($payload)) {
                    throw new \UnexpectedValueException('Respons API Silver Palace bukan JSON yang valid.');
                }

                return $payload;
            });

            return response()->json($data);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Layanan data Silver Palace sedang tidak dapat dihubungi.',
            ], 502);
        }
    }

    public function arknightsCovers(): JsonResponse
    {
        try {
            $activities = Cache::remember('games.arknights.covers', now()->addMinutes(30), function (): array {
                $payload = Http::acceptJson()
                    ->connectTimeout(5)
                    ->timeout(12)
                    ->get('https://starrailassistant.top/api/v1/activity/ak.json')
                    ->throw()
                    ->json();

                if (!is_array($payload) || !is_array($payload['activities'] ?? null)) {
                    throw new \UnexpectedValueException('Respons API cover Arknights tidak valid.');
                }

                return collect($payload['activities'])
                    ->filter(fn ($activity): bool => is_array($activity) && filter_var($activity['cover'] ?? null, FILTER_VALIDATE_URL))
                    ->map(fn (array $activity): array => [
                        'startTime' => $activity['startTime'] ?? $activity['start_time'] ?? null,
                        'endTime' => $activity['endTime'] ?? $activity['end_time'] ?? null,
                        'cover' => $activity['cover'],
                    ])
                    ->values()
                    ->all();
            });

            return response()->json(['activities' => $activities]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Gambar event Arknights sedang tidak dapat diambil.',
                'activities' => [],
            ], 502);
        }
    }
}

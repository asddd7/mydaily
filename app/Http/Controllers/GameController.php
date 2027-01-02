<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GameController extends Controller
{
    private const GAME_OPTIONS = [
        'arknights' => 'Arknights',
        'endfield' => 'Arknights: Endfield',
        'starrail' => 'Honkai: Star Rail',
        'silver-palace' => 'Silver Palace',
        'fgo-na' => 'Fate/Grand Order NA',
    ];

    private function gamesList(): array
    {
        return [
            [
                'key' => 'arknights',
                'name' => 'Arknights',
                'short_name' => 'AK',
                'accent' => '#2563eb',
                'description' => 'Event, misi, dan jadwal aktivitas Arknights.',
                'covers_api_url' => 'https://arknights.wiki.gg/api.php',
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
                'covers_api_url' => 'https://endfield.wiki.gg/api.php',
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
                'covers_api_url' => 'https://honkai-star-rail.fandom.com/api.php',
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
                'key' => 'fgo-na',
                'name' => 'Fate/Grand Order NA',
                'short_name' => 'FGO NA',
                'accent' => '#b91c1c',
                'description' => 'Event aktif dan mendatang di server North America. Waktu mengikuti data resmi FGO NA.',
                'activity_api_url' => 'https://api.atlasacademy.io/export/NA/basic_event.json',
                'items' => [
                    [
                        'type' => 'event',
                        'title' => 'Memuat event FGO NA…',
                        'description' => 'Mengambil jadwal event server North America.',
                        'ends_at' => now()->addDay()->toIso8601String(),
                    ],
                ],
            ],
            [
                'key' => 'silver-palace',
                'name' => 'Silver Palace',
                'short_name' => 'SP',
                'accent' => '#0891b2',
                'description' => 'Event dan misi Silver Palace.',
                // Relative path avoids stale APP_URL domains after moving hosts.
                'activity_api_url' => route('games.silver-palace-activities', [], false),
                'covers_api_url' => 'https://silverpalace.fandom.com/api.php',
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
    }

    public function index(Request $request): View
    {
        $userId = $request->attributes->get('currentUser')->id;
        $this->syncDefaultMissions($userId);
        $workerBaseUrl = rtrim((string) config('services.cloudflare_push.url'), '/');
        $arknightsApiUrl = filter_var($workerBaseUrl, FILTER_VALIDATE_URL)
            && str_starts_with($workerBaseUrl, 'https://')
            ? $workerBaseUrl.'/games/arknights'
            : null;

        $games = $this->gamesList();
        $selectedGame = $request->query('game');
        $selectedGame = is_string($selectedGame)
            ? collect($games)->firstWhere('key', $selectedGame)
            : null;
        $visibleGames = $selectedGame ? [$selectedGame] : $games;

        $localActivities = DB::table('game_activities')
            ->where('user_id', $userId)
            ->whereIn('game_key', collect($visibleGames)->pluck('key'))
            ->orderBy('is_completed')
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->orderBy('id')
            ->get()
            ->groupBy('game_key');

        $visibleGames = collect($visibleGames)->map(function (array $game) use ($localActivities): array {
            $game['local_items'] = $localActivities->get($game['key'], collect());

            return $game;
        })->all();

        return view('games.index', [
            'games' => $visibleGames,
            'allGames' => $games,
            'selectedGameKey' => $selectedGame['key'] ?? null,
            'arknightsApiUrl' => $arknightsApiUrl,
        ]);
    }

    private function syncDefaultMissions(int $userId): void
    {
        $zone = 'Asia/Jakarta';
        $now = Carbon::now($zone);
        $rules = [
            'arknights' => ['reset_hour' => 18, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'endfield' => ['reset_hour' => 3, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'starrail' => ['reset_hour' => 3, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'silver-palace' => ['reset_hour' => 3, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
            'fgo-na' => ['reset_hour' => 11, 'daily' => 'Misi Harian', 'weekly' => 'Misi Mingguan'],
        ];

        foreach ($rules as $gameKey => $rule) {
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

                app(\App\Services\CloudflarePushSyncService::class)->syncGameRoutines($userId);

                DB::table('game_activities')
                    ->where('user_id', $userId)
                    ->where('game_key', $gameKey)
                    ->where('routine_key', $routineKey)
                    ->where('reset_period', '!=', $period)
                    ->update(['is_completed' => false, 'reset_period' => $period, 'updated_at' => now()]);
            }
        }
    }

    public function activities(Request $request): View
    {
        $userId = $request->attributes->get('currentUser')->id;
        $workerBaseUrl = rtrim((string) config('services.cloudflare_push.url'), '/');
        $arknightsApiUrl = filter_var($workerBaseUrl, FILTER_VALIDATE_URL)
            && str_starts_with($workerBaseUrl, 'https://')
            ? $workerBaseUrl.'/games/arknights'
            : null;
        $games = $this->gamesList();
        $selectedGameKey = $request->query('game');
        $selectedGameKey = is_string($selectedGameKey) && array_key_exists($selectedGameKey, self::GAME_OPTIONS)
            ? $selectedGameKey
            : null;

        $query = DB::table('game_activities')
            ->where('user_id', $userId)
            ->orderBy('is_completed')
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->orderBy('id');

        if ($selectedGameKey) {
            $query->where('game_key', $selectedGameKey);
        }

        $activities = $query->get();

        $counts = DB::table('game_activities')
            ->where('user_id', $userId)
            ->selectRaw('game_key, COUNT(*) as total, SUM(CASE WHEN is_completed = 0 THEN 1 ELSE 0 END) as pending')
            ->groupBy('game_key')
            ->get()
            ->keyBy('game_key');

        return view('games.activities', [
            'allGames' => $games,
            'gameOptions' => self::GAME_OPTIONS,
            'selectedGameKey' => $selectedGameKey,
            'activities' => $activities,
            'counts' => $counts,
            'arknightsApiUrl' => $arknightsApiUrl,
        ]);
    }

    public function storeLocalActivity(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'game_key' => ['required', 'string', Rule::in(array_keys(self::GAME_OPTIONS))],
            'type' => ['required', Rule::in(['event', 'mission'])],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'image_url' => ['nullable', 'url:https', 'max:2048'],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $userId = $request->attributes->get('currentUser')->id;
        $title = trim($data['title']);

        $existing = DB::table('game_activities')
            ->where('user_id', $userId)
            ->where('game_key', $data['game_key'])
            ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($title)])
            ->first();

        if ($existing) {
            if (empty($existing->image_url) && filled($data['image_url'] ?? null)) {
                DB::table('game_activities')
                    ->where('id', $existing->id)
                    ->where('user_id', $userId)
                    ->update([
                        'image_url' => trim($data['image_url']),
                        'updated_at' => now(),
                    ]);
                $existing = DB::table('game_activities')->where('id', $existing->id)->first();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'already_exists' => true,
                    'message' => 'Misi/event ini sudah ada di aktivitas lokal.',
                    'item' => $this->serializeLocalActivity($existing),
                ]);
            }

            return redirect()->route('games.activities.index', ['game' => $data['game_key']])
                ->with('status', 'Misi/event sudah ada; foto event diperbarui jika sebelumnya kosong.');
        }

        $dueAt = !empty($data['due_at'])
            ? Carbon::parse($data['due_at'])->format('Y-m-d H:i:s')
            : null;

        $id = DB::table('game_activities')->insertGetId([
            'user_id' => $userId,
            'game_key' => $data['game_key'],
            'type' => $data['type'],
            'title' => $title,
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'image_url' => filled($data['image_url'] ?? null) ? trim($data['image_url']) : null,
            'due_at' => $dueAt,
            'is_completed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->expectsJson()) {
            $created = DB::table('game_activities')->where('id', $id)->first();

            return response()->json([
                'already_exists' => false,
                'message' => 'Misi/event berhasil diambil ke aktivitas lokal.',
                'item' => $this->serializeLocalActivity($created),
            ], 201);
        }

        return redirect()->route('games.activities.index', ['game' => $data['game_key']])
            ->with('status', 'Misi/event berhasil ditambahkan ke database lokal.');
    }

    private function serializeLocalActivity(object $activity): array
    {
        return [
            'id' => (int) $activity->id,
            'game_key' => (string) $activity->game_key,
            'type' => $activity->type === 'mission' ? 'mission' : 'event',
            'title' => (string) $activity->title,
            'description' => $activity->description ? (string) $activity->description : null,
            'image_url' => $activity->image_url ? (string) $activity->image_url : null,
            'due_at' => $activity->due_at ? (string) $activity->due_at : null,
            'due_at_label' => $activity->due_at
                ? Carbon::parse($activity->due_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB'
                : null,
            'is_completed' => (bool) $activity->is_completed,
            'toggle_url' => route('games.activities.toggle', $activity->id),
            'delete_url' => route('games.activities.destroy', $activity->id),
        ];
    }

    public function updateLocalActivity(Request $request, int $activity): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;
        $localActivity = DB::table('game_activities')
            ->where('id', $activity)
            ->where('user_id', $userId)
            ->first();
        abort_unless($localActivity, 404);

        $data = $request->validate([
            'game_key' => ['required', 'string', Rule::in(array_keys(self::GAME_OPTIONS))],
            'type' => ['required', Rule::in(['event', 'mission'])],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'image_url' => ['nullable', 'url:https', 'max:2048'],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);

        DB::table('game_activities')
            ->where('id', $activity)
            ->where('user_id', $userId)
            ->update([
                'game_key' => $data['game_key'],
                'type' => $data['type'],
                'title' => trim($data['title']),
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'image_url' => filled($data['image_url'] ?? null) ? trim($data['image_url']) : null,
                'due_at' => !empty($data['due_at']) ? Carbon::parse($data['due_at'])->format('Y-m-d H:i:s') : null,
                'updated_at' => now(),
            ]);

        return redirect()->route('games.activities.index', ['game' => $data['game_key']])
            ->with('status', 'Misi/event lokal berhasil diperbarui.');
    }

    public function toggleLocalActivity(Request $request, int $activity): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;
        $localActivity = DB::table('game_activities')
            ->where('id', $activity)
            ->where('user_id', $userId)
            ->first();
        abort_unless($localActivity, 404);

        DB::table('game_activities')
            ->where('id', $activity)
            ->where('user_id', $userId)
            ->update([
                'is_completed' => !$localActivity->is_completed,
                'updated_at' => now(),
            ]);

        return back()->with('status', $localActivity->is_completed ? 'Ditandai belum selesai.' : 'Ditandai selesai.');
    }

    public function destroyLocalActivity(Request $request, int $activity): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;
        $localActivity = DB::table('game_activities')
            ->where('id', $activity)
            ->where('user_id', $userId)
            ->first();
        abort_unless($localActivity, 404);

        DB::table('game_activities')
            ->where('id', $activity)
            ->where('user_id', $userId)
            ->delete();

        return back()->with('status', 'Misi/event lokal dihapus.');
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
}

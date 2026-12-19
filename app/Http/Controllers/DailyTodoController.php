<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DailyTodoController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $date = $request->query('date');
        $weekDates = $this->currentWeekDateStrings();
        $todoDate = is_string($date) && in_array($date, $weekDates, true)
            ? $date
            : today()->toDateString();

        return redirect()->route('tasks.index', [
            'view' => 'todos',
            'todo_date' => $todoDate,
            'todo_week' => Carbon::parse($todoDate)->startOfWeek(Carbon::MONDAY)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'weekday_date' => ['required', 'date_format:Y-m-d', Rule::in($this->currentWeekDateStrings())],
            'date' => ['nullable', 'date_format:Y-m-d', Rule::in($this->currentWeekDateStrings())],
            'title' => ['required', 'string', 'max:255'],
            'task_id' => [
                'nullable',
                'integer',
                Rule::exists('tugas', 'id')->where(
                    fn ($query) => $query
                        ->where('user_id', $request->attributes->get('currentUser')->id)
                        ->whereNull('parent_id')
                ),
            ],
            'recurring_type' => ['required', Rule::in(['none', 'daily', 'weekly_custom', 'weekly', 'monthly', 'yearly'])],
            'recurring_days' => ['required_if:recurring_type,weekly_custom', 'array', 'min:1', 'max:7'],
            'recurring_days.*' => ['required', 'integer', Rule::in([0, 1, 2, 3, 4, 5, 6])],
        ]);
        $todoDate = $data['date'] ?? $data['weekday_date'];

        DB::table('daily_todos')->insert([
            'user_id' => $request->attributes->get('currentUser')->id,
            'task_id' => $data['task_id'] ?? null,
            'todo_date' => $todoDate,
            'title' => $data['title'],
            'recurring_type' => $data['recurring_type'],
            'recurring_days' => $data['recurring_type'] === 'weekly_custom'
                ? implode(',', array_unique($data['recurring_days']))
                : null,
            'is_completed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('tasks.index', [
            'view' => 'todos',
            'todo_date' => $todoDate,
            'todo_week' => Carbon::parse($todoDate)->startOfWeek(Carbon::MONDAY)->toDateString(),
        ])
            ->with('status', 'To-do berhasil ditambahkan.');
    }

    public function toggle(Request $request, int $item): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::in($this->currentWeekDateStrings())],
        ]);
        $userId = $request->attributes->get('currentUser')->id;
        $todo = DB::table('daily_todos')
            ->where('id', $item)
            ->where('user_id', $userId)
            ->first();
        abort_unless($todo, 404);

        DB::table('daily_todos')
            ->where('id', $item)
            ->where('user_id', $userId)
            ->update([
                'is_completed' => !$todo->is_completed,
                'updated_at' => now(),
            ]);

        return redirect()->route('tasks.index', [
            'view' => 'todos',
            'todo_date' => $data['date'],
            'todo_week' => Carbon::parse($data['date'])->startOfWeek(Carbon::MONDAY)->toDateString(),
        ]);
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;
        $applyToSeries = $request->boolean('apply_to_series');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::in($this->currentWeekDateStrings())],
            'title' => ['required', 'string', 'max:255'],
            'task_id' => [
                'nullable',
                'integer',
                Rule::exists('tugas', 'id')->where(
                    fn ($query) => $query
                        ->where('user_id', $userId)
                        ->whereNull('parent_id')
                ),
            ],
            'recurring_type' => ['required', Rule::in(['none', 'daily', 'weekly_custom', 'weekly', 'monthly', 'yearly'])],
            'recurring_days' => ['required_if:recurring_type,weekly_custom', 'array', 'min:1', 'max:7'],
            'recurring_days.*' => ['required', 'integer', Rule::in([0, 1, 2, 3, 4, 5, 6])],
        ]);

        $todo = DB::table('daily_todos')->where('id', $item)->where('user_id', $userId)->first();
        abort_unless($todo, 404);
        $sourceId = $todo->recurring_source_id ?? $todo->id;

        DB::transaction(function () use ($todo, $sourceId, $userId, $data, $applyToSeries): void {
            $source = DB::table('daily_todos')
                ->where('id', $sourceId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();
            abort_unless($source, 404);

            if ($source->recurring_type !== 'none' && $applyToSeries) {
                DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $userId)->update([
                    'title' => $data['title'],
                    'task_id' => $data['task_id'] ?? null,
                    'recurring_type' => $data['recurring_type'],
                    'recurring_days' => $data['recurring_type'] === 'weekly_custom'
                        ? implode(',', array_unique($data['recurring_days']))
                        : null,
                    'updated_at' => now(),
                ]);
                DB::table('daily_todos')->where('recurring_source_id', $sourceId)->where('user_id', $userId)->update([
                    'title' => $data['title'],
                    'task_id' => $data['task_id'] ?? null,
                    'updated_at' => now(),
                ]);
            } elseif ($source->recurring_type !== 'none' && $todo->recurring_source_id === null) {
                $newSourceId = DB::table('daily_todos')->insertGetId([
                    'user_id' => $userId,
                    'task_id' => $source->task_id,
                    'todo_date' => $source->todo_date,
                    'title' => $source->title,
                    'recurring_type' => $source->recurring_type,
                    'recurring_days' => $source->recurring_days,
                    'is_deleted' => true,
                    'is_completed' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('daily_todos')->where('recurring_source_id', $sourceId)->where('user_id', $userId)->update([
                    'recurring_source_id' => $newSourceId,
                    'updated_at' => now(),
                ]);
                DB::table('daily_todos')->where('id', $todo->id)->where('user_id', $userId)->update([
                    'title' => $data['title'],
                    'task_id' => $data['task_id'] ?? null,
                    'recurring_type' => 'none',
                    'recurring_days' => null,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('daily_todos')->where('id', $todo->id)->where('user_id', $userId)->update([
                    'title' => $data['title'],
                    'task_id' => $data['task_id'] ?? null,
                    'recurring_type' => $todo->recurring_source_id === null ? $data['recurring_type'] : 'none',
                    'recurring_days' => $todo->recurring_source_id === null && $data['recurring_type'] === 'weekly_custom'
                        ? implode(',', array_unique($data['recurring_days'])) : null,
                    'updated_at' => now(),
                ]);
            }
        });

        return redirect()->route('tasks.index', [
            'view' => 'todos',
            'todo_date' => $data['date'],
            'todo_week' => Carbon::parse($data['date'])->startOfWeek(Carbon::MONDAY)->toDateString(),
        ])->with('status', 'To-do berhasil diperbarui.');
    }

    public function destroy(Request $request, int $item): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::in($this->currentWeekDateStrings())],
            'delete_scope' => ['sometimes', Rule::in(['single', 'series'])],
        ]);
        $todo = DB::table('daily_todos')
            ->where('id', $item)
            ->where('user_id', $request->attributes->get('currentUser')->id)
            ->first();
        abort_unless($todo, 404);
        $deleteScope = $data['delete_scope'] ?? 'single';
        $sourceId = $todo->recurring_source_id ?? $todo->id;
        $source = DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $request->attributes->get('currentUser')->id)->first();
        $activeSeries = $source && $source->recurring_type !== 'none';
        if ($activeSeries && $deleteScope === 'series') {
            DB::table('daily_todos')->where('recurring_source_id', $sourceId)->where('user_id', $todo->user_id)->delete();
            DB::table('daily_todos')->where('id', $sourceId)->where('user_id', $todo->user_id)->delete();
        } elseif ($activeSeries) {
            DB::table('daily_todos')->where('id', $item)->where('user_id', $todo->user_id)->update(['is_deleted' => true, 'updated_at' => now()]);
        } elseif ($todo->recurring_source_id !== null) {
            DB::table('daily_todos')->where('id', $item)->update(['is_deleted' => true, 'updated_at' => now()]);
        } else {
            DB::table('daily_todos')->where('recurring_source_id', $item)->delete();
            DB::table('daily_todos')->where('id', $item)->delete();
        }

        return redirect()->route('tasks.index', [
            'view' => 'todos',
            'todo_date' => $data['date'],
            'todo_week' => Carbon::parse($data['date'])->startOfWeek(Carbon::MONDAY)->toDateString(),
        ])
            ->with('status', 'To-do berhasil dihapus.');
    }

    /**
     * @return array<int, string>
     */
    private function currentWeekDateStrings(): array
    {
        $weekStart = today()->startOfWeek(\Illuminate\Support\Carbon::MONDAY);

        return array_map(
            static fn (int $offset): string => $weekStart->copy()->addDays($offset)->toDateString(),
            range(0, 27),
        );
    }

    public static function materializeRecurring(int|string $userId, string $date): void
    {
        $target = Carbon::parse($date);
        $sources = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->whereNull('recurring_source_id')
            ->where('recurring_type', '<>', 'none')
            ->whereDate('todo_date', '<=', $date)
            ->get();

        foreach ($sources as $source) {
            $start = Carbon::parse($source->todo_date);
            $matches = match ($source->recurring_type) {
                'daily' => true,
                'weekly' => $start->dayOfWeek === $target->dayOfWeek,
                'weekly_custom' => in_array((string) $target->dayOfWeek, explode(',', (string) $source->recurring_days), true),
                'monthly' => min($start->day, $target->copy()->endOfMonth()->day) === $target->day,
                'yearly' => $start->month === $target->month
                    && min($start->day, $target->copy()->endOfMonth()->day) === $target->day,
                default => false,
            };
            if (!$matches || $date === $source->todo_date) continue;

            DB::table('daily_todos')->insertOrIgnore([
                'user_id' => $userId,
                'task_id' => $source->task_id,
                'todo_date' => $date,
                'title' => $source->title,
                'recurring_type' => 'none',
                'recurring_source_id' => $source->id,
                'is_deleted' => false,
                'is_completed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Services\TaskCompletionService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TaskController extends Controller
{
    private const TASK_CATEGORIES = [
        'work' => 'Work',
        'casual' => 'Casual',
        'game' => 'Game',
        'urgent' => 'Urgent',
    ];

    public function index(Request $request): View
    {
        $userId = $request->attributes->get('currentUser')->id;
        $activeView = $request->query('view') === 'todos' ? 'todos' : 'tasks';
        $today = today();
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);
        $calendarWeeks = collect(range(0, 3))->map(function (int $weekOffset) use ($weekStart): array {
            $start = $weekStart->copy()->addWeeks($weekOffset);
            return [
                'start' => $start,
                'dates' => collect(range(0, 6))->map(fn (int $dayOffset): Carbon => $start->copy()->addDays($dayOffset)),
            ];
        });
        $requestedWeek = $request->query('todo_week');
        $selectedWeek = $calendarWeeks->first(
            fn (array $week): bool => $week['start']->toDateString() === $requestedWeek
        );
        $weekSelected = !$request->boolean('todo_calendar');
        $selectedWeekStart = $selectedWeek['start'] ?? $weekStart;
        $weekDates = collect(range(0, 6))->map(fn (int $offset): Carbon => $selectedWeekStart->copy()->addDays($offset));
        $weekDateStrings = $weekDates->map(fn (Carbon $date): string => $date->toDateString());
        $defaultTodoDate = $selectedWeekStart->isSameWeek($today, Carbon::MONDAY) ? $today->toDateString() : $selectedWeekStart->toDateString();
        $todoQuery = $request->validate([
            'todo_date' => ['sometimes', 'date_format:Y-m-d'],
            'todo_task_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('tugas', 'id')->where(
                    fn ($query) => $query
                        ->where('user_id', $userId)
                        ->whereNull('parent_id')
                ),
            ],
        ]);
        $todoDateInput = $todoQuery['todo_date'] ?? $defaultTodoDate;
        $requestedTodoTaskId = $todoQuery['todo_task_id'] ?? null;
        $todoDate = $weekDateStrings->contains($todoDateInput)
            ? $todoDateInput
            : $selectedWeekStart->toDateString();

        foreach ($calendarWeeks as $calendarWeek) {
            foreach ($calendarWeek['dates'] as $calendarDate) {
                DailyTodoController::materializeRecurring($userId, $calendarDate->toDateString());
            }
        }
        $calendarDateStrings = $calendarWeeks->flatMap(fn (array $week) => $week['dates']->map(fn (Carbon $date) => $date->toDateString()));
        $todosByDate = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->whereBetween('todo_date', [$calendarDateStrings->first(), $calendarDateStrings->last()])
            ->where('is_deleted', false)
            ->orderBy('id')
            ->get()
            ->groupBy('todo_date');
        $visibleTodos = $todosByDate->flatten(1);
        $recurrenceSources = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->whereIn('id', $visibleTodos->pluck('recurring_source_id')->filter()->unique())
            ->get(['id', 'recurring_type', 'recurring_days'])
            ->keyBy('id');
        foreach ($visibleTodos as $todo) {
            $series = $todo->recurring_source_id !== null
                ? ($recurrenceSources[$todo->recurring_source_id] ?? null)
                : $todo;
            $todo->series_recurring_type = $series->recurring_type ?? 'none';
            $todo->series_recurring_days = $series->recurring_days ?? '';
            $dayNames = ['0' => 'Min', '1' => 'Sen', '2' => 'Sel', '3' => 'Rab', '4' => 'Kam', '5' => 'Jum', '6' => 'Sab'];
            $todo->series_recurring_days_label = collect(explode(',', (string) $todo->series_recurring_days))
                ->map(fn (string $day): ?string => $dayNames[$day] ?? null)
                ->filter()
                ->implode(', ');
        }
        $knownCategories = DB::table('tugas')
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->whereNotNull('kategori')
            ->distinct()
            ->orderBy('kategori')
            ->pluck('kategori')
            ->all();
        $categoryOptions = self::TASK_CATEGORIES;
        foreach ($knownCategories as $knownCategory) {
            if (!array_key_exists($knownCategory, $categoryOptions)) {
                $categoryOptions[$knownCategory] = ucfirst($knownCategory);
            }
        }
        $taskOptions = DB::table('tugas')
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->orderBy('selesai')
            ->orderByRaw('deadline IS NULL')
            ->orderBy('deadline')
            ->orderBy('urutan')
            ->get(['id', 'nama_tugas', 'deadline', 'selesai']);

        $filters = $request->validate([
            'date' => ['sometimes', 'date'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in(array_keys($categoryOptions))],
            'task_relation' => ['sometimes', 'nullable', 'string', Rule::in(['with_todos', 'without_todos'])],
            'todo_relation' => ['sometimes', 'nullable', 'string', Rule::in(['related', 'standalone'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $category = $filters['category'] ?? '';
        $taskRelation = $filters['task_relation'] ?? '';
        $todoRelation = $filters['todo_relation'] ?? '';
        $showAll = $request->boolean('show_all');
        $tasks = DB::table('tugas')
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->when(!$showAll, fn ($query) => $query->where('selesai', 0))
            ->when(isset($filters['date']), fn ($query) => $query->whereDate('deadline', $filters['date']))
            ->when($category !== '', fn ($query) => $query->where('kategori', $category))
            ->when($taskRelation === 'with_todos', function ($query) use ($userId): void {
                $query->whereExists(function ($subquery) use ($userId): void {
                    $subquery->selectRaw('1')
                        ->from('daily_todos')
                        ->whereColumn('daily_todos.task_id', 'tugas.id')
                        ->where('daily_todos.user_id', $userId)
                        ->where('daily_todos.is_deleted', false);
                });
            })
            ->when($taskRelation === 'without_todos', function ($query) use ($userId): void {
                $query->whereNotExists(function ($subquery) use ($userId): void {
                    $subquery->selectRaw('1')
                        ->from('daily_todos')
                        ->whereColumn('daily_todos.task_id', 'tugas.id')
                        ->where('daily_todos.user_id', $userId)
                        ->where('daily_todos.is_deleted', false);
                });
            })
            ->when($search !== '', function ($query) use ($search, $userId): void {
                $query->where(function ($query) use ($search, $userId): void {
                    $query->where('nama_tugas', 'like', '%'.$search.'%')
                        ->orWhereExists(function ($subquery) use ($search, $userId): void {
                            $subquery->selectRaw('1')
                                ->from('tugas as matching_subtask')
                                ->whereColumn('matching_subtask.parent_id', 'tugas.id')
                                ->where('matching_subtask.user_id', $userId)
                                ->where('matching_subtask.nama_tugas', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderBy('deadline')
            ->orderBy('urutan')
            ->get();
        $taskNames = $taskOptions->keyBy('id');
        $todosByDate = $todosByDate->map(function ($todos) use ($todoRelation, $taskNames) {
            return $todos
                ->filter(fn ($todo): bool => $todoRelation === 'related'
                    ? $todo->task_id !== null
                    : ($todoRelation === 'standalone' ? $todo->task_id === null : true))
                ->map(function ($todo) use ($taskNames) {
                    $todo->task_name = $todo->task_id !== null
                        ? $taskNames->get($todo->task_id)?->nama_tugas
                        : null;

                    return $todo;
                })
                ->values();
        });
        $dailyTodos = $todosByDate->only($weekDateStrings->all())->flatten(1);

        $subtasks = DB::table('tugas')
            ->where('user_id', $userId)
            ->whereIn('parent_id', $tasks->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('parent_id');
        $todoCounts = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->whereIn('task_id', $tasks->pluck('id'))
            ->where('is_deleted', false)
            ->selectRaw('task_id, COUNT(*) AS total, SUM(is_completed) AS completed')
            ->groupBy('task_id')
            ->get()
            ->keyBy('task_id');

        if ($search !== '') {
            foreach ($tasks as $task) {
                if (mb_stripos($task->nama_tugas, $search) === false) {
                    $subtasks[$task->id] = ($subtasks[$task->id] ?? collect())
                        ->filter(fn ($subtask): bool => mb_stripos($subtask->nama_tugas, $search) !== false)
                        ->values();
                }
            }
        }

        return view('tasks.index', [
            'tasks' => $tasks,
            'subtasks' => $subtasks,
            'todoCounts' => $todoCounts,
            'dailyTodos' => $dailyTodos,
            'todoDate' => $todoDate,
            'weekDates' => $weekDates,
            'calendarWeeks' => $calendarWeeks,
            'selectedWeekStart' => $selectedWeekStart,
            'weekSelected' => $weekSelected,
            'todosByDate' => $todosByDate,
            'activeView' => $activeView,
            'search' => $search,
            'category' => $category,
            'categoryOptions' => $categoryOptions,
            'taskRelation' => $taskRelation,
            'todoRelation' => $todoRelation,
            'taskOptions' => $taskOptions,
            'requestedTodoTaskId' => $requestedTodoTaskId,
            'showAll' => $showAll,
        ]);
    }

    public function show(Request $request, int $task): View
    {
        $userId = $request->attributes->get('currentUser')->id;
        $task = DB::table('tugas')
            ->where('id', $task)
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->first();
        abort_unless($task, 404);

        $subtasks = DB::table('tugas')
            ->where('parent_id', $task->id)
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();
        $relatedTodos = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->where('task_id', $task->id)
            ->where('is_deleted', false)
            ->orderByDesc('todo_date')
            ->orderBy('id')
            ->get();

        return view('tasks.show', compact('task', 'subtasks', 'relatedTodos'));
    }


    public function store(Request $request): RedirectResponse
    {
        $recurringType = $request->input('recurring_type', 'none');

        $usesDeadline = $recurringType === 'none'
            && $request->boolean('deadline_enabled');

        $data = $request->validate([
            'nama_tugas' => ['required', 'string', 'max:100'],
            'deadline_enabled' => ['required', 'boolean'],
            'deadline' => $usesDeadline
                ? ['required', 'date']
                : ['nullable', 'date'],
            'reminder_enabled' => ['required', 'boolean'],
            'reminder_at' => ['nullable', 'required_if:reminder_enabled,1', 'date'],
            'reminder_repeat_type' => [
                'nullable',
                'required_if:reminder_enabled,1',
                Rule::in(['once', 'every_minute', 'hourly', 'daily', 'weekly']),
            ],
            'recurring_type' => [
                'nullable',
                Rule::in(['none', 'daily', 'weekly', 'monthly', 'yearly']),
            ],
            'kategori' => ['required', Rule::in(array_keys(self::TASK_CATEGORIES))],
            // Field image dipertahankan untuk kompatibilitas dengan form lama.
            'image' => ['nullable', 'image', 'mimes:jpeg,png,gif,webp', 'max:5120'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpeg,png,gif,webp', 'max:5120'],
        ]);

        $uploadedImages = array_values(array_filter(array_merge(
            $request->file('image') ? [$request->file('image')] : [],
            $request->file('images', []) ?? [],
        )));
        $imageDirectory = base_path('uploads/tasks');
        $imageNames = [];
        $imagePaths = [];

        if ($uploadedImages !== []) {
            File::ensureDirectoryExists($imageDirectory);

            foreach ($uploadedImages as $uploadedImage) {
                $imageName = $uploadedImage->hashName();
                $imagePath = $imageDirectory.'/'.$imageName;
                $uploadedImage->move($imageDirectory, $imageName);
                $imageNames[] = $imageName;
                $imagePaths[] = $imagePath;
            }
        }

        // Kolom image lama berisi gambar pertama agar fitur lama tetap berfungsi.
        $imageName = $imageNames[0] ?? null;

        $recurringType = $data['recurring_type'] ?? 'none';

        // Tugas berulang menggunakan hari ini sebagai tanggal awal.
        // Tugas biasa boleh tidak memiliki tenggat.
        $deadline = $recurringType !== 'none'
            ? today()->toDateString()
            : ($usesDeadline ? $data['deadline'] : null);

        try {
            DB::table('tugas')->insert([
                'nama_tugas' => $data['nama_tugas'],
                'deadline' => $deadline,
                'reminder_at' => $request->boolean('reminder_enabled')
                    ? Carbon::parse($data['reminder_at'])->format('Y-m-d H:i:s')
                    : null,
                'reminder_repeat_type' => $request->boolean('reminder_enabled')
                    ? $data['reminder_repeat_type']
                    : 'once',
                'reminder_sent_at' => null,
                'user_id' => $request->attributes->get('currentUser')->id,
                'recurring_type' => $recurringType,
                'kategori' => $data['kategori'],
                'image' => $imageName,
                'images' => $imageNames !== [] ? json_encode($imageNames, JSON_THROW_ON_ERROR) : null,
            ]);
        } catch (\Throwable $error) {
            foreach ($imagePaths as $imagePath) {
                if (File::exists($imagePath) && !File::delete($imagePath)) {
                    throw new \RuntimeException(
                        'Unable to remove task images after a failed task save.',
                        0,
                        $error
                    );
                }
            }

            throw $error;
        }

        return redirect()->route('tasks.index')
            ->with('status', 'Tugas berhasil ditambahkan.');
    }


    public function image(Request $request, int $task): BinaryFileResponse
    {
        $record = DB::table('tugas')
            ->where('id', $task)
            ->where('user_id', $request->attributes->get('currentUser')->id)
            ->first(['image', 'images']);
        abort_unless($record, 404);

        $imageNames = is_array($record->images)
            ? $record->images
            : json_decode((string) ($record->images ?? ''), true);

        // Tugas lama hanya mempunyai kolom image.
        if (!is_array($imageNames) || $imageNames === []) {
            $imageNames = $record->image ? [$record->image] : [];
        }

        $imageIndex = max(0, (int) $request->query('image_index', 0));
        $imageName = $imageNames[$imageIndex] ?? null;
        abort_unless(is_string($imageName) && $imageName !== '', 404);

        $path = base_path('uploads/tasks/'.basename($imageName));
        abort_unless(File::isFile($path), 404);
        abort_unless(in_array(File::mimeType($path), ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true), 404);

        return response()->file($path, ['X-Content-Type-Options' => 'nosniff']);
    }


    public function update(Request $request, int $task): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;

        $currentTask = DB::table('tugas')
            ->where('id', $task)
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->first([
                'kategori',
                'deadline',
                'reminder_at',
                'reminder_sent_at',
                'reminder_repeat_type',
                'image',
                'images',
            ]);

        abort_unless($currentTask, 404);

        $currentCategory = $currentTask->kategori ?? 'daily';
        $recurringType = $request->input('recurring_type', 'none');
        $removeDeadline = $request->boolean('remove_deadline');

        $usesDeadline = $recurringType === 'none'
            && $request->boolean('deadline_enabled');

        $data = $request->validate([
            'nama_tugas' => ['required', 'string', 'max:100'],
            'remove_deadline' => ['required', 'boolean'],
            'deadline_enabled' => ['required', 'boolean'],
            'deadline' => $usesDeadline
                ? ['required', 'date']
                : ['nullable', 'date'],
            'reminder_enabled' => ['required', 'boolean'],
            'reminder_at' => ['nullable', 'required_if:reminder_enabled,1', 'date'],
            'reminder_repeat_type' => [
                'nullable',
                'required_if:reminder_enabled,1',
                Rule::in(['once', 'every_minute', 'hourly', 'daily', 'weekly']),
            ],
            'recurring_type' => [
                'nullable',
                Rule::in(['none', 'daily', 'weekly', 'monthly', 'yearly']),
            ],
            'kategori' => [
                'required',
                Rule::in(array_values(array_unique([
                    ...array_keys(self::TASK_CATEGORIES),
                    $currentCategory,
                ]))),
            ],
            'remove_images' => ['sometimes', 'array'],
            'remove_images.*' => ['required', 'string', 'max:255'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpeg,png,gif,webp', 'max:5120'],
        ]);

        $recurringType = $data['recurring_type'] ?? 'none';
        $currentImageNames = is_array($currentTask->images)
            ? $currentTask->images
            : json_decode((string) ($currentTask->images ?? ''), true);
        if (!is_array($currentImageNames) || $currentImageNames === []) {
            $currentImageNames = $currentTask->image ? [$currentTask->image] : [];
        }
        $removeImages = array_values(array_intersect(
            $currentImageNames,
            $data['remove_images'] ?? [],
        ));
        $remainingImageNames = array_values(array_diff($currentImageNames, $removeImages));
        $uploadedImages = array_values($request->file('images', []) ?? []);
        $imageDirectory = base_path('uploads/tasks');
        $newImageNames = [];
        $newImagePaths = [];

        if ($uploadedImages !== []) {
            File::ensureDirectoryExists($imageDirectory);
            foreach ($uploadedImages as $uploadedImage) {
                $imageName = $uploadedImage->hashName();
                $imagePath = $imageDirectory.'/'.$imageName;
                $uploadedImage->move($imageDirectory, $imageName);
                $newImageNames[] = $imageName;
                $newImagePaths[] = $imagePath;
            }
        }
        $allImageNames = [...$remainingImageNames, ...$newImageNames];
        if (count($allImageNames) > 10) {
            foreach ($newImagePaths as $imagePath) {
                if (File::exists($imagePath)) File::delete($imagePath);
            }
            return back()->withErrors(['images' => 'Maksimal 10 gambar per tugas.'])->withInput();
        }

        $deadline = $removeDeadline
            ? null
            : ($recurringType !== 'none'
                ? today()->toDateString()
                : ($usesDeadline ? $data['deadline'] : null));

        $reminderEnabled = $request->boolean('reminder_enabled');

        $reminderAt = $reminderEnabled
            ? Carbon::parse($data['reminder_at'])->format('Y-m-d H:i:s')
            : null;

        $reminderRepeatType = $reminderEnabled
            ? $data['reminder_repeat_type']
            : 'once';

        try {
            $updated = DB::table('tugas')
                ->where('id', $task)
                ->where('user_id', $userId)
                ->whereNull('parent_id')
                ->update([
                    'nama_tugas' => $data['nama_tugas'],
                    'deadline' => $deadline,
                    'reminder_at' => $reminderAt,
                    'reminder_repeat_type' => $reminderRepeatType,
                    'reminder_sent_at' => $reminderEnabled
                        && $currentTask->reminder_at === $reminderAt
                        && ($currentTask->reminder_repeat_type ?? 'once') === $reminderRepeatType
                            ? $currentTask->reminder_sent_at
                            : null,
                    'recurring_type' => $recurringType,
                    'kategori' => $data['kategori'],
                    'image' => $allImageNames[0] ?? null,
                    'images' => $allImageNames !== [] ? json_encode($allImageNames, JSON_THROW_ON_ERROR) : null,
                ]);
        } catch (\Throwable $error) {
            foreach ($newImagePaths as $imagePath) {
                if (File::exists($imagePath)) File::delete($imagePath);
            }
            throw $error;
        }

        abort_unless($updated, 404);
        foreach ($removeImages as $removeImage) {
            $removePath = $imageDirectory.'/'.basename($removeImage);
            if (File::exists($removePath)) File::delete($removePath);
        }

        return redirect()->route('tasks.index')
            ->with('status', 'Tugas berhasil diperbarui.');
    }

    public function destroy(Request $request, int $task): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;

        DB::transaction(function () use ($task, $userId): void {
            $owned = DB::table('tugas')->where('id', $task)->where('user_id', $userId)->whereNull('parent_id')->exists();
            abort_unless($owned, 404);

            DB::table('tugas')->where('parent_id', $task)->where('user_id', $userId)->delete();
            DB::table('tugas')->where('id', $task)->where('user_id', $userId)->delete();
        });

        return redirect()->route('tasks.index')->with('status', 'Tugas berhasil dihapus.');
    }

    public function toggle(Request $request, int $task): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['selesai' => ['required', 'boolean']]);
        $userId = $request->attributes->get('currentUser')->id;
        $done = (bool) $data['selesai'];
        app(TaskCompletionService::class)->setCompleted($userId, $task, $done);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'updated', 'selesai' => $done]);
        }

        return redirect()->route('tasks.index')->with('status', 'Status tugas diperbarui.');
    }

    public function copy(Request $request, int $task): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;

        DB::transaction(function () use ($task, $userId): void {
            $source = DB::table('tugas')->where('id', $task)->where('user_id', $userId)->whereNull('parent_id')->first();
            abort_unless($source, 404);

            $newId = DB::table('tugas')->insertGetId([
                'nama_tugas' => $source->nama_tugas,
                'deadline' => today()->toDateString(),
                'user_id' => $userId,
                'recurring_type' => 'none',
                'kategori' => $source->kategori,
                'image' => $source->image,
            ]);

            $children = DB::table('tugas')->where('parent_id', $task)->where('user_id', $userId)->get();
            foreach ($children as $child) {
                DB::table('tugas')->insert([
                    'nama_tugas' => $child->nama_tugas,
                    'deadline' => today()->toDateString(),
                    'user_id' => $userId,
                    'parent_id' => $newId,
                ]);
            }
        });

        return redirect()->route('tasks.index')->with('status', 'Tugas berhasil disalin.');
    }

    public function storeSubtask(Request $request, int $task): RedirectResponse
    {
        $data = $request->validate([
            'nama_subtask' => ['required', 'string', 'max:100'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,gif,webp', 'max:5120'],
        ]);
        $userId = $request->attributes->get('currentUser')->id;
        $parent = DB::table('tugas')->where('id', $task)->where('user_id', $userId)->whereNull('parent_id')->first();
        abort_unless($parent, 404);

        $imageName = $request->file('image')?->hashName();
        $imagePath = null;
        if ($imageName) {
            $imageDirectory = base_path('uploads/tasks');
            File::ensureDirectoryExists($imageDirectory);
            $imagePath = $imageDirectory.'/'.$imageName;
            $request->file('image')->move($imageDirectory, $imageName);
        }

        try {
            DB::table('tugas')->insert([
                'nama_tugas' => $data['nama_subtask'],
                'deadline' => $parent->deadline,
                'user_id' => $userId,
                'parent_id' => $task,
                'kategori' => $parent->kategori,
                'image' => $imageName,
            ]);
        } catch (\Throwable $error) {
            if ($imagePath && File::exists($imagePath) && !File::delete($imagePath)) {
                throw new \RuntimeException('Unable to remove the subtask image after a failed task save.', 0, $error);
            }

            throw $error;
        }

        $redirect = $request->boolean('return_to_detail')
            ? redirect()->route('tasks.show', $task)
            : redirect()->route('tasks.index');

        return $redirect->with('status', 'Subtugas berhasil ditambahkan.');
    }

    public function updateSubtask(Request $request, int $task): RedirectResponse
    {
        $data = $request->validate([
            'nama_tugas' => ['required', 'string', 'max:100'],
            'selesai' => ['sometimes', 'boolean'],
        ]);
        $userId = $request->attributes->get('currentUser')->id;
        $subtask = DB::table('tugas')->where('id', $task)->where('user_id', $userId)->whereNotNull('parent_id')->first();
        abort_unless($subtask, 404);

        $done = (bool) ($data['selesai'] ?? $subtask->selesai);
        DB::transaction(function () use ($data, $subtask, $task, $userId, $done): void {
            DB::table('tugas')->where('id', $task)->update([
                'nama_tugas' => $data['nama_tugas'],
                'selesai' => $done,
                'selesai_at' => $done ? now() : null,
            ]);

            $remaining = DB::table('tugas')->where('parent_id', $subtask->parent_id)->where('user_id', $userId)->where('selesai', 0)->count();
            DB::table('tugas')->where('id', $subtask->parent_id)->where('user_id', $userId)->update([
                'selesai' => $remaining === 0,
                'selesai_at' => $remaining === 0 ? now() : null,
            ]);
        });

        $redirect = $request->boolean('return_to_detail')
            ? redirect()->route('tasks.show', $subtask->parent_id)
            : redirect()->route('tasks.index');

        return $redirect->with('status', 'Subtugas diperbarui.');
    }

    public function destroySubtask(Request $request, int $task): RedirectResponse
    {
        $userId = $request->attributes->get('currentUser')->id;

        $subtask = DB::table('tugas')
            ->where('id', $task)
            ->where('user_id', $userId)
            ->whereNotNull('parent_id')
            ->first();

        abort_unless($subtask, 404);

        // Simpan ID tugas induk sebelum subtugas dihapus.
        $parentId = $subtask->parent_id;

        DB::table('tugas')
            ->where('id', $subtask->id)
            ->where('user_id', $userId)
            ->delete();

        $redirect = $request->boolean('return_to_detail')
            ? redirect()->route('tasks.show', $parentId)
            : redirect()->route('tasks.index');

        return $redirect->with('status', 'Subtugas berhasil dihapus.');
    }

    public function destroySubtasks(Request $request, int $task): RedirectResponse
    {
        $data = $request->validate([
            'subtask_ids' => ['required', 'array', 'min:1'],
            'subtask_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $userId = $request->attributes->get('currentUser')->id;
        $parentExists = DB::table('tugas')
            ->where('id', $task)
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->exists();
        abort_unless($parentExists, 404);

        $selectedIds = $data['subtask_ids'];
        $ownedSubtaskIds = DB::table('tugas')
            ->where('user_id', $userId)
            ->where('parent_id', $task)
            ->whereIn('id', $selectedIds)
            ->pluck('id');
        abort_unless($ownedSubtaskIds->count() === count($selectedIds), 404);

        DB::table('tugas')
            ->where('user_id', $userId)
            ->where('parent_id', $task)
            ->whereIn('id', $selectedIds)
            ->delete();

        return redirect()->route('tasks.index')->with('status', 'Subtugas terpilih berhasil dihapus.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate(['task_ids' => ['required', 'array'], 'task_ids.*' => ['integer']]);
        $userId = $request->attributes->get('currentUser')->id;

        DB::transaction(function () use ($data, $userId): void {
            foreach ($data['task_ids'] as $order => $id) {
                DB::table('tugas')->where('id', $id)->where('user_id', $userId)->whereNull('parent_id')->update(['urutan' => $order]);
            }
        });

        return back()->with('status', 'Urutan tugas diperbarui.');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file_excel' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240']]);
        $userId = $request->attributes->get('currentUser')->id;
        $sheet = IOFactory::load($request->file('file_excel')->getRealPath())->getActiveSheet();
        $rows = [];

        for ($row = 2; $row <= $sheet->getHighestRow(); $row++) {
            $title = trim((string) $sheet->getCell("A{$row}")->getValue());
            if ($title === '') {
                continue;
            }

            $rawDate = $sheet->getCell("B{$row}")->getValue();
            if (is_numeric($rawDate)) {
                $deadline = ExcelDate::excelToDateTimeObject((float) $rawDate)->format('Y-m-d');
            } else {
                $parsed = false;
                foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'm/d/Y'] as $format) {
                    $date = \DateTime::createFromFormat($format, (string) $rawDate);
                    if ($date !== false) {
                        $deadline = $date->format('Y-m-d');
                        $parsed = true;
                        break;
                    }
                }
                if (!$parsed) {
                    $deadline = today()->toDateString();
                }
            }

            $rows[] = [
                'nama_tugas' => $title,
                'deadline' => $deadline,
                'parent_name' => trim((string) $sheet->getCell("C{$row}")->getValue()),
            ];
        }

        DB::transaction(function () use ($rows, $userId): void {
            $idsByTitle = [];
            foreach ($rows as $row) {
                $idsByTitle[$row['nama_tugas']] = DB::table('tugas')->insertGetId([
                    'nama_tugas' => mb_substr($row['nama_tugas'], 0, 100),
                    'deadline' => $row['deadline'],
                    'user_id' => $userId,
                    'kategori' => 'work',
                ]);
            }

            foreach ($rows as $row) {
                $parentId = $idsByTitle[$row['parent_name']] ?? null;
                $id = $idsByTitle[$row['nama_tugas']] ?? null;
                if ($parentId && $id && $parentId !== $id) {
                    DB::table('tugas')->where('id', $id)->where('user_id', $userId)->update(['parent_id' => $parentId]);
                }
            }
        });

        return redirect()->route('tasks.index')->with('status', 'Import tugas selesai.');
    }

    public function notificationCount(Request $request)
    {
        $userId = $request->attributes->get('currentUser')->id;
        $todayDate = today()->toDateString();
        DailyTodoController::materializeRecurring($userId, $todayDate);
        $mainTasks = DB::table('tugas')
            ->select('id as task_id')
            ->where('user_id', $userId)
            ->whereNull('parent_id')
            ->where('selesai', 0);
        $unfinishedParents = DB::table('tugas as child')
            ->join('tugas as parent', 'child.parent_id', '=', 'parent.id')
            ->select('parent.id as task_id')
            ->where('child.user_id', $userId)
            ->where('child.selesai', 0)
            ->where('parent.selesai', 0)
            ->union($mainTasks);
        $count = DB::query()->fromSub($unfinishedParents, 'notifications')->count();
        $taskIds = DB::query()->fromSub($unfinishedParents, 'notifications')->select('task_id');
        $taskNotifications = DB::table('tugas')
            ->select('id', 'nama_tugas', 'deadline')
            ->where('user_id', $userId)
            ->whereIn('id', $taskIds)
            ->orderBy('deadline')
            ->orderBy('id')
            ->get()
            ->map(fn ($task): array => [
                'type' => 'task',
                'id' => $task->id,
                'title' => $task->nama_tugas,
                'date' => $task->deadline,
                'url' => route('tasks.index', absolute: false).'#task-'.$task->id,
            ]);
        $todoNotifications = DB::table('daily_todos')
            ->where('user_id', $userId)
            ->whereDate('todo_date', $todayDate)
            ->where('is_completed', false)
            ->where('is_deleted', false)
            ->orderBy('id')
            ->get(['id', 'title', 'todo_date'])
            ->map(fn ($todo): array => [
                'type' => 'todo',
                'id' => $todo->id,
                'title' => $todo->title,
                'date' => $todo->todo_date,
                'url' => route('tasks.index', [
                    'view' => 'todos',
                    'todo_date' => $todayDate,
                    'todo_week' => Carbon::parse($todayDate)->startOfWeek(Carbon::MONDAY)->toDateString(),
                ], absolute: false).'#todo-item-'.$todo->id,
            ]);
        $count += $todoNotifications->count();
        $notifications = $taskNotifications->concat($todoNotifications)
            ->sortBy('date')
            ->take(6)
            ->values();

        return response()->json([
            'count' => $count,
            'notifications' => $notifications,
        ]);
    }

    public function compatibilityAction(Request $request): RedirectResponse
    {
        if ($request->filled('delete_task')) {
            return $this->destroy($request, (int) $request->input('delete_task'));
        }

        if ($request->filled('copy_task')) {
            return $this->copy($request, (int) $request->input('copy_task'));
        }

        if ($request->filled('nama_tugas') && $request->filled('deadline')) {
            return $this->store($request);
        }

        if ($request->filled('parent_id') && $request->filled('nama_subtask')) {
            return $this->storeSubtask($request, $request->integer('parent_id'));
        }

        if ($request->filled('main_task_id')) {
            $request->merge(['selesai' => $request->boolean('selesai')]);

            return $this->toggle($request, $request->integer('main_task_id'));
        }

        return redirect()->route('tasks.index');
    }
}

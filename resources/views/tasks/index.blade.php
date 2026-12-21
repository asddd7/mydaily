@extends('layouts.app')

@section('title', 'Tugas - MyDaily')

@push('styles')
    @vite(['resources/css/tasks.css', 'resources/css/daily-todos.css'])
@endpush

@section('content')
<div class="tasks-page" data-preserve-scroll>
    <div class="tasks-heading">
        <div>
            <p class="tasks-eyebrow">Perencanaan harian</p>
            <h1>Tugas &amp; To-do</h1>
            <p class="tasks-intro">Atur prioritas, tenggat, dan subtugasmu di satu tempat.</p>
        </div>
        <div class="tasks-total" aria-label="{{ $tasks->count() }} tugas">
            <strong>{{ $tasks->count() }}</strong>
            <span>tugas</span>
        </div>
    </div>

    <nav class="tasks-view-tabs" role="tablist" aria-label="Pilih daftar">
        <a
            id="daily-todos-tab"
            class="tasks-view-tab"
            data-view="todos"
            href="{{ route('tasks.index', ['view' => 'todos', 'todo_date' => $todoDate, 'todo_week' => $selectedWeekStart->toDateString()]) }}"
            role="tab"
            aria-controls="daily-todos-panel"
            aria-selected="{{ $activeView === 'todos' ? 'true' : 'false' }}"
            @if ($activeView === 'todos') aria-current="page" @endif
        >
            <i class="fa-regular fa-circle-check" aria-hidden="true"></i>
            Daily To-do
            <span>{{ $dailyTodos->count() }}</span>
        </a>
        <a
            id="tasks-tab"
            class="tasks-view-tab"
            data-view="tasks"
            href="{{ route('tasks.index', ['view' => 'tasks']) }}"
            role="tab"
            aria-controls="tasks-panel"
            aria-selected="{{ $activeView === 'tasks' ? 'true' : 'false' }}"
            @if ($activeView === 'tasks') aria-current="page" @endif
        >
            <i class="fa-solid fa-list-check" aria-hidden="true"></i>
            Tugas
            <span>{{ $tasks->count() }}</span>
        </a>
    </nav>

    <section
        id="daily-todos-panel"
        class="daily-todos-page daily-todos-integrated tasks-view-panel"
        role="tabpanel"
        aria-labelledby="daily-todos-tab"
        tabindex="0"
        @if ($activeView !== 'todos') hidden @endif
    >
        @if (!$weekSelected)
        <div class="daily-todos-integrated-heading">
            <div>
                <p class="daily-todos-eyebrow">DAFTAR HARIAN</p>
                <h2 id="dailyPlanTitle">Kalender to-do</h2>
                <p>Pilih minggu untuk melihat seluruh to-do selama tujuh hari.</p>
            </div>
        </div>

        <nav class="daily-todos-calendar" aria-label="Pilih minggu">
            @foreach ($calendarWeeks as $calendarWeek)
                @php($calendarWeekStart = $calendarWeek['start'])
                @php($calendarWeekEnd = $calendarWeekStart->copy()->addDays(6))
                @php($calendarWeekDates = $calendarWeek['dates']->map(fn ($date) => $date->toDateString()))
                @php($calendarWeekCount = $todosByDate->only($calendarWeekDates->all())->flatten(1)->count())
                <a class="daily-todos-calendar-row" href="{{ route('tasks.index', ['view' => 'todos', 'todo_week' => $calendarWeekStart->toDateString()]) }}" @if ($selectedWeekStart->isSameDay($calendarWeekStart)) aria-current="true" @endif>
                    <span class="daily-todos-calendar-icon"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
                    <span class="daily-todos-calendar-label"><strong>Minggu {{ $loop->iteration }}</strong><small>{{ $calendarWeekStart->translatedFormat('d M') }} – {{ $calendarWeekEnd->translatedFormat('d M Y') }}</small></span>
                    <span class="daily-todos-calendar-days" aria-hidden="true">
                        @foreach ($calendarWeek['dates'] as $calendarDate)
                            <span @class(['is-today' => $calendarDate->isToday()])>{{ $calendarDate->translatedFormat('d') }}</span>
                        @endforeach
                    </span>
                    <span class="daily-todos-calendar-count">{{ $calendarWeekCount }} to-do</span>
                    <i class="fa-solid fa-chevron-right daily-todos-calendar-chevron" aria-hidden="true"></i>
                </a>
            @endforeach
        </nav>
        @else
        <div class="daily-todos-week-view-heading">
            <a class="daily-todos-back-link" href="{{ route('tasks.index', ['view' => 'todos', 'todo_calendar' => 1]) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kalender</a>
            <div class="daily-todos-expanded-heading">
                <div><p class="daily-todos-eyebrow">MINGGU TERPILIH</p><h2>{{ $selectedWeekStart->translatedFormat('d M') }} – {{ $selectedWeekStart->copy()->addDays(6)->translatedFormat('d M Y') }}</h2></div>
                <span>{{ $dailyTodos->count() }} to-do</span>
            </div>
        </div>
        <form method="get" action="{{ route('tasks.index') }}" class="daily-todos-relation-filter">
            <input type="hidden" name="view" value="todos">
            <input type="hidden" name="todo_week" value="{{ $selectedWeekStart->toDateString() }}">
            <input type="hidden" name="todo_date" value="{{ $todoDate }}">
            <label>
                <span>Relasi Task</span>
                <select name="todo_relation" aria-label="Filter relasi task pada to-do">
                    <option value="">Semua to-do</option>
                    <option value="related" @selected($todoRelation === 'related')>Terkait Task</option>
                    <option value="standalone" @selected($todoRelation === 'standalone')>Tanpa Task</option>
                </select>
            </label>
            <button class="task-secondary-button" type="submit">Filter</button>
            @if ($todoRelation !== '')
                <a class="task-search-clear" href="{{ route('tasks.index', ['view' => 'todos', 'todo_week' => $selectedWeekStart->toDateString(), 'todo_date' => $todoDate]) }}">Hapus filter</a>
            @endif
        </form>
        <div class="daily-todos-expanded-week">
            <div class="daily-todos-day-grid">
                @foreach ($weekDates as $weekDate)
                    @php($weekDateString = $weekDate->toDateString())
                    @php($dateTodos = $todosByDate->get($weekDateString, collect()))
                    <section class="daily-todos-day-card" @if ($weekDate->isToday()) aria-current="date" @endif>
                        <h4><span>{{ $weekDate->translatedFormat('l') }}</span><strong>{{ $weekDate->translatedFormat('d M') }}</strong></h4>
                        @if ($dateTodos->isEmpty())
                            <p class="daily-todos-day-empty">Belum ada to-do</p>
                        @else
                            <ul class="daily-todos-list">
                                @foreach ($dateTodos as $todo)
                                    <li id="todo-item-{{ $todo->id }}" @class(['daily-todos-item', 'is-completed' => $todo->is_completed])>
                                        <form method="post" action="{{ route('daily-todos.toggle', $todo->id) }}">@csrf @method('patch')<input type="hidden" name="date" value="{{ $weekDateString }}"><button class="daily-todos-check" type="submit" aria-label="{{ $todo->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}: {{ $todo->title }}"><i class="fa-solid fa-check" aria-hidden="true"></i></button></form>
                                        <span class="daily-todos-item-title">{{ $todo->title }}</span>
                                        @if (($todo->series_recurring_type ?? 'none') !== 'none')<span class="daily-todos-item-type"><i class="fa-solid fa-repeat" aria-hidden="true"></i> {{ $todo->series_recurring_type === 'weekly_custom' ? $todo->series_recurring_days_label : (['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan'][$todo->series_recurring_type] ?? '') }}</span>@endif
                                        @if ($todo->task_name)<span class="daily-todos-item-task"><i class="fa-solid fa-list-check" aria-hidden="true"></i> {{ $todo->task_name }}</span>@endif
                                        <button class="daily-todos-edit" type="button" data-edit-daily-todo data-todo-id="{{ $todo->id }}" data-todo-title="{{ $todo->title }}" data-task-id="{{ $todo->task_id ?? '' }}" data-recurring-type="{{ $todo->series_recurring_type ?? 'none' }}" data-recurring-days="{{ $todo->series_recurring_days ?? '' }}" data-todo-date="{{ $weekDateString }}" data-update-url="{{ route('daily-todos.update', $todo->id) }}" aria-label="Edit to-do: {{ $todo->title }}"><i class="fa-regular fa-pen-to-square" aria-hidden="true"></i></button>
                                        @if (($todo->series_recurring_type ?? 'none') !== 'none')
                                            <button class="daily-todos-delete" type="button" data-delete-daily-todo data-todo-id="{{ $todo->id }}" data-todo-date="{{ $weekDateString }}" data-delete-url="{{ route('daily-todos.destroy', $todo->id) }}" aria-label="Hapus to-do: {{ $todo->title }}"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                                        @else
                                            <form method="post" action="{{ route('daily-todos.destroy', $todo->id) }}">@csrf @method('delete')<input type="hidden" name="date" value="{{ $weekDateString }}"><button class="daily-todos-delete" type="submit" aria-label="Hapus to-do: {{ $todo->title }}"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button></form>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endforeach
            </div>
        </div>
        @endif

        <div class="daily-todos-date-loading" data-daily-todo-date-loading role="status" aria-live="polite" hidden>
            <span class="daily-todos-date-loading-spinner" aria-hidden="true"></span>
            <span>Memuat to-do...</span>
        </div>

        <dialog
            class="daily-todos-dialog"
            data-daily-todo-dialog
            aria-labelledby="dailyTodoDialogTitle"
            @if (($errors->any() && old('_form') === 'daily_todo_create') || $requestedTodoTaskId) data-reopen @endif
        >
            <form method="post" action="{{ route('daily-todos.store') }}" class="daily-todos-dialog-form">
                @csrf
                <input type="hidden" name="_form" value="daily_todo_create">
                <div class="daily-todos-dialog-heading">
                    <div>
                        <p class="daily-todos-eyebrow">SATU LANGKAH KECIL</p>
                        <h2 id="dailyTodoDialogTitle">Tambah to-do</h2>
                    </div>
                    <button class="daily-todos-dialog-close" type="button" data-close-daily-todo-dialog aria-label="Tutup dialog">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <label for="dailyTodoWeekday">Hari to-do</label>
                <select id="dailyTodoWeekday" name="weekday_date" required>
                    @foreach ($weekDates as $weekDate)
                        @php($weekDateString = $weekDate->toDateString())
                        <option value="{{ $weekDateString }}" @selected(old('weekday_date', $todoDate) === $weekDateString)>
                            {{ $weekDate->translatedFormat('l, d F') }}
                        </option>
                    @endforeach
                </select>
                <label for="dailyTodoDate">Pilih tanggal lain <span>(opsional)</span></label>
                <input
                    id="dailyTodoDate"
                    type="date"
                    name="date"
                    min="{{ $weekDates->first()->toDateString() }}"
                    max="{{ $weekDates->last()->toDateString() }}"
                    value="{{ old('_form') === 'daily_todo_create' ? old('date') : '' }}"
                    aria-describedby="dailyTodoDateHint"
                >
                <small class="daily-todos-date-hint" id="dailyTodoDateHint">
                    Jika diisi, tanggal ini digunakan sebagai pengganti hari yang dipilih.
                </small>
                <label for="dailyTodoTitle">Apa yang ingin kamu selesaikan?</label>
                <input
                    id="dailyTodoTitle"
                    type="text"
                    name="title"
                    maxlength="255"
                    placeholder="Contoh: Membaca 10 halaman"
                    value="{{ old('_form') === 'daily_todo_create' ? old('title') : '' }}"
                    required
                >
                <label for="dailyTodoTask">Terkait dengan task <span>(opsional)</span></label>
                <select id="dailyTodoTask" name="task_id">
                    <option value="" @selected(!old('task_id', $requestedTodoTaskId))>Tidak terkait task</option>
                    @foreach ($taskOptions as $taskOption)
                        <option value="{{ $taskOption->id }}" @selected((string) old('task_id', $requestedTodoTaskId) === (string) $taskOption->id)>
                            {{ $taskOption->nama_tugas }}{{ $taskOption->selesai ? ' (selesai)' : '' }}
                        </option>
                    @endforeach
                </select>
                <label for="dailyTodoRecurrence">Ulangi</label>
                <select id="dailyTodoRecurrence" name="recurring_type" required>
                    <option value="none" @selected(old('recurring_type', 'none') === 'none')>Tidak berulang</option>
                    <option value="daily" @selected(old('recurring_type') === 'daily')>Setiap hari</option>
                    <option value="weekly_custom" @selected(old('recurring_type') === 'weekly_custom')>Setiap hari*</option>
                    <option value="weekly" @selected(old('recurring_type') === 'weekly')>Setiap minggu</option>
                    <option value="monthly" @selected(old('recurring_type') === 'monthly')>Setiap bulan</option>
                    <option value="yearly" @selected(old('recurring_type') === 'yearly')>Setiap tahun</option>
                </select>
                @php($oldRecurringDays = old('recurring_days', []))
                @php($oldRecurringDays = is_array($oldRecurringDays) ? array_map('strval', $oldRecurringDays) : [])
                <fieldset class="daily-todos-repeat-days" data-repeat-days @if (old('recurring_type', 'none') !== 'weekly_custom') hidden @endif>
                    <legend>Pilih hari yang diinginkan</legend>
                    @foreach ([['1', 'Senin'], ['2', 'Selasa'], ['3', 'Rabu'], ['4', 'Kamis'], ['5', 'Jumat'], ['6', 'Sabtu'], ['0', 'Minggu']] as [$dayValue, $dayLabel])
                        <label><input type="checkbox" name="recurring_days[]" value="{{ $dayValue }}" @checked(in_array($dayValue, $oldRecurringDays, true))>{{ $dayLabel }}</label>
                    @endforeach
                </fieldset>
                <div class="daily-todos-dialog-actions">
                    <button class="daily-todos-cancel" type="button" data-close-daily-todo-dialog>Batal</button>
                    <button class="daily-todos-submit" type="submit">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        Tambahkan
                    </button>
                </div>
            </form>
        </dialog>
        <dialog class="daily-todos-dialog" data-edit-daily-todo-dialog aria-labelledby="editDailyTodoDialogTitle" @if ($errors->any() && old('_form') === 'daily_todo_edit') data-reopen @endif>
            <form method="post" action="{{ route('daily-todos.update', old('_todo_id', 0)) }}" class="daily-todos-dialog-form" data-edit-daily-todo-form>
                @csrf
                @method('put')
                <input type="hidden" name="_form" value="daily_todo_edit">
                <input type="hidden" name="_todo_id" value="{{ old('_todo_id') }}">
                <input type="hidden" name="date" value="{{ old('date', $todoDate) }}">
                <div class="daily-todos-dialog-heading">
                    <div><p class="daily-todos-eyebrow">PERBARUI TO-DO</p><h2 id="editDailyTodoDialogTitle">Edit to-do</h2></div>
                    <button class="daily-todos-dialog-close" type="button" data-close-daily-todo-dialog aria-label="Tutup dialog"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </div>
                @if ($errors->any() && old('_form') === 'daily_todo_edit')<p class="daily-todos-edit-error" role="alert">{{ $errors->first() }}</p>@endif
                <label for="editDailyTodoTitle">Nama to-do</label>
                <input id="editDailyTodoTitle" type="text" name="title" maxlength="255" value="{{ old('_form') === 'daily_todo_edit' ? old('title') : '' }}" required>
                <label for="editDailyTodoTask">Terkait dengan task <span>(opsional)</span></label>
                <select id="editDailyTodoTask" name="task_id">
                    <option value="" @selected(old('_form') === 'daily_todo_edit' && !old('task_id'))>Tidak terkait task</option>
                    @foreach ($taskOptions as $taskOption)
                        <option value="{{ $taskOption->id }}" @selected(old('_form') === 'daily_todo_edit' && (string) old('task_id') === (string) $taskOption->id)>
                            {{ $taskOption->nama_tugas }}{{ $taskOption->selesai ? ' (selesai)' : '' }}
                        </option>
                    @endforeach
                </select>
                <label for="editDailyTodoRecurrence">Pengulangan</label>
                <select id="editDailyTodoRecurrence" name="recurring_type" required>
                    <option value="none" @selected(old('recurring_type', 'none') === 'none')>Tidak berulang</option>
                    <option value="daily" @selected(old('recurring_type') === 'daily')>Setiap hari</option>
                    <option value="weekly_custom" @selected(old('recurring_type') === 'weekly_custom')>Setiap hari*</option>
                    <option value="weekly" @selected(old('recurring_type') === 'weekly')>Setiap minggu</option>
                    <option value="monthly" @selected(old('recurring_type') === 'monthly')>Setiap bulan</option>
                    <option value="yearly" @selected(old('recurring_type') === 'yearly')>Setiap tahun</option>
                </select>
                @php($oldEditRecurringDays = old('recurring_days', []))
                @php($oldEditRecurringDays = is_array($oldEditRecurringDays) ? array_map('strval', $oldEditRecurringDays) : [])
                <fieldset class="daily-todos-repeat-days" data-repeat-days @if (old('recurring_type', 'none') !== 'weekly_custom') hidden @endif>
                    <legend>Pilih hari yang diinginkan</legend>
                    @foreach ([['1', 'Senin'], ['2', 'Selasa'], ['3', 'Rabu'], ['4', 'Kamis'], ['5', 'Jumat'], ['6', 'Sabtu'], ['0', 'Minggu']] as [$dayValue, $dayLabel])
                        <label><input type="checkbox" name="recurring_days[]" value="{{ $dayValue }}" @checked(in_array($dayValue, $oldEditRecurringDays, true))>{{ $dayLabel }}</label>
                    @endforeach
                </fieldset>
                <fieldset class="daily-todos-series-scope" data-series-scope @if (old('recurring_type', 'none') === 'none') hidden @endif>
                    <legend>Jangkauan perubahan</legend>
                    <label><input type="checkbox" name="apply_to_series" value="1" @checked(old('apply_to_series', '1'))> Aplikasikan ke semua list dalam pengulangan</label>
                    <small>Matikan pilihan ini untuk mengubah satu jadwal saja. Pola pengulangan hanya berubah jika pilihan ini aktif.</small>
                </fieldset>
                <small class="daily-todos-edit-hint">Untuk pengulangan, pilih apakah perubahan berlaku satu jadwal atau seluruh rangkaian.</small>
                <div class="daily-todos-dialog-actions">
                    <button class="daily-todos-cancel" type="button" data-close-daily-todo-dialog>Batal</button>
                    <button class="daily-todos-submit" type="submit"><i class="fa-regular fa-floppy-disk" aria-hidden="true"></i> Simpan</button>
                </div>
            </form>
        </dialog>
        <dialog class="daily-todos-dialog" data-delete-daily-todo-dialog aria-labelledby="deleteDailyTodoDialogTitle">
            <form method="post" action="{{ route('daily-todos.destroy', 0) }}" class="daily-todos-dialog-form" data-delete-daily-todo-form>
                @csrf
                @method('delete')
                <input type="hidden" name="date" value="{{ $todoDate }}">
                <div class="daily-todos-dialog-heading">
                    <div><p class="daily-todos-eyebrow">HAPUS TO-DO</p><h2 id="deleteDailyTodoDialogTitle">Hapus pengulangan?</h2></div>
                    <button class="daily-todos-dialog-close" type="button" data-close-daily-todo-dialog aria-label="Tutup dialog"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </div>
                <fieldset class="daily-todos-delete-scope">
                    <legend>Pilih yang ingin dihapus</legend>
                    <label><input type="radio" name="delete_scope" value="single" checked> To-do pada hari ini saja</label>
                    <label><input type="radio" name="delete_scope" value="series"> Semua to-do dalam pengulangan ini</label>
                </fieldset>
                <div class="daily-todos-dialog-actions">
                    <button class="daily-todos-cancel" type="button" data-close-daily-todo-dialog>Batal</button>
                    <button class="daily-todos-submit" type="submit"><i class="fa-regular fa-trash-can" aria-hidden="true"></i> Hapus</button>
                </div>
            </form>
        </dialog>
    </section>

    <section
        id="tasks-panel"
        class="tasks-view-panel"
        role="tabpanel"
        aria-labelledby="tasks-tab"
        tabindex="0"
        @if ($activeView !== 'tasks') hidden @endif
    >
    <div class="tasks-tools">
        <section class="card task-tool-card task-import-card">
            <div class="task-section-heading">
                <span class="task-section-icon task-import-icon" aria-hidden="true"><i class="fa-solid fa-file-arrow-up"></i></span>
                <div>
                    <h2>Import dari Excel</h2>
                    <p>Tambahkan banyak tugas sekaligus.</p>
                </div>
            </div>
            <div class="task-import-help">
                <p><strong>Format kolom:</strong></p>
                <ul>
                    <li>A — Nama tugas</li>
                    <li>B — Tenggat</li>
                    <li>C — Nama tugas induk (opsional)</li>
                </ul>
            </div>
            <a class="task-template-link" href="{{ asset('template_import.xlsx') }}">
                <i class="fa-solid fa-download" aria-hidden="true"></i> Download template Excel
            </a>
            <form method="post" action="{{ route('tasks.import') }}" enctype="multipart/form-data" class="task-import-form" data-loader-action="import">
                @csrf
                <label class="task-field">Pilih file Excel
                    <input type="file" name="file_excel" accept=".xlsx,.xls" required>
                </label>
                <button class="task-secondary-button" type="submit">Import tugas</button>
            </form>
        </section>
    </div>

    <dialog class="task-create-dialog" data-task-dialog aria-labelledby="task-dialog-title" aria-describedby="task-dialog-description">
        <div class="task-dialog-heading">
            <div>
                <p class="tasks-eyebrow">Tugas baru</p>
                <h2 id="task-dialog-title">Tambah tugas</h2>
                <p id="task-dialog-description">Isi detail tugas yang ingin kamu selesaikan.</p>
            </div>
            <button class="task-icon-button" type="button" data-close-task-dialog aria-label="Tutup dialog">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        @if ($errors->any() && old('_form') === 'task_create')
            <p class="task-dialog-error" role="alert">{{ $errors->first() }}</p>
        @endif
        <form method="post" action="{{ route('tasks.store') }}" class="task-form" enctype="multipart/form-data" data-loader-action="create">
            @csrf
            <input type="hidden" name="_form" value="task_create">
            <label class="task-field task-field-wide">Nama tugas
                <input name="nama_tugas" value="{{ old('nama_tugas') }}" maxlength="100" placeholder="Contoh: Selesaikan laporan" required autofocus>
            </label>
            <div class="task-field-wide" data-deadline-option>
                <label class="task-reminder-toggle">
                    <input type="hidden" name="deadline_enabled" value="0">
                    <input
                        type="checkbox"
                        name="deadline_enabled"
                        value="1"
                        data-deadline-toggle
                        @checked(old('deadline_enabled', '1') === '1')
                    >
                    <span>Gunakan tenggat tanggal</span>
                </label>
            </div>

            <label class="task-field" data-deadline-field>
                Tenggat
                <input
                    type="date"
                    name="deadline"
                    value="{{ old('deadline', today()->toDateString()) }}"
                >
            </label>

            <p
                class="task-recurring-deadline-note task-field-wide"
                data-deadline-note
                hidden
            >
                Tugas berulang akan dimulai hari ini.
            </p>
            <p class="task-recurring-deadline-note task-field-wide" data-deadline-note hidden>Tugas berulang akan dimulai hari ini.</p>
            <div class="task-reminder-field task-field-wide" data-reminder-control>
                <label class="task-reminder-toggle">
                    <input type="hidden" name="reminder_enabled" value="0">
                    <input type="checkbox" name="reminder_enabled" value="1" data-reminder-toggle @checked(old('reminder_enabled', '0') === '1')>
                    <span>Aktifkan notifikasi untuk tugas ini</span>
                </label>
                <label class="task-field" data-reminder-repeat @if (old('reminder_enabled', '0') !== '1') hidden @endif>Template pengingat
                    <select name="reminder_repeat_type" @if (old('reminder_enabled', '0') !== '1') disabled @endif>
                        @foreach (['once' => 'Custom (sekali)', 'every_minute' => 'Setiap menit', 'hourly' => 'Setiap jam', 'daily' => 'Harian', 'weekly' => 'Mingguan'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('reminder_repeat_type', 'once') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="task-field-wide task-reminder-template-note" data-reminder-template-note @if (old('reminder_enabled', '0') !== '1') hidden @endif>Untuk pengingat berulang, pilih waktu mulai pengingat pertama.</p>
                <label class="task-field" data-reminder-time @if (old('reminder_enabled', '0') !== '1') hidden @endif>Waktu mulai / pengingat pertama (WIB)
                    <input type="datetime-local" name="reminder_at" value="{{ old('reminder_at') }}" @if (old('reminder_enabled', '0') === '1') required @else disabled @endif>
                </label>
            </div>
            <label class="task-field">Kategori
                <select name="kategori" required>
                    @foreach (['work' => 'Work', 'casual' => 'Casual', 'game' => 'Game', 'urgent' => 'Urgent'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('kategori', 'work') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="task-field task-field-wide">Pengulangan
                <select name="recurring_type">
                    @foreach (['none' => 'Tidak berulang', 'daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('recurring_type', 'none') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="task-field task-field-wide">Gambar (opsional, maksimal 10 gambar)
                <input
                    type="file"
                    name="images[]"
                    accept="image/jpeg,image/png,image/gif,image/webp"
                    multiple
                >
                <small>Pilih beberapa gambar sekaligus. Maksimal 5 MB per gambar.</small>
            </label>
            <div class="task-dialog-actions task-field-wide">
                <button class="task-secondary-button" type="button" data-close-task-dialog>Batal</button>
                <button class="task-primary-button" type="submit">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah tugas
                </button>
            </div>
        </form>
    </dialog>

    <section class="task-list-section" aria-labelledby="task-list-title">

        <div class="task-list-heading">
            <div>
                <p class="tasks-eyebrow">Daftar pekerjaan</p>
                <h2 id="task-list-title">Tugas kamu</h2>
            </div>

            <div class="task-list-heading-actions">
                <span>
                    {{ $tasks->count() }}
                    {{ ($search !== '' || $category !== '') ? 'hasil' : 'item' }}
                </span>

                @if ($showAll)
                    <a
                        class="task-secondary-button"
                        href="{{ route('tasks.index', request()->except('show_all')) }}"
                    >
                        <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                        Sembunyikan tugas selesai
                    </a>
                @else
                    <a
                        class="task-secondary-button"
                        href="{{ route('tasks.index', array_merge(request()->except('show_all'), ['show_all' => 1])) }}"
                    >
                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        Tampilkan semua
                    </a>
                @endif
            </div>
        </div>

        <form method="get" action="{{ route('tasks.index') }}" class="task-search-form" role="search">
            <input type="hidden" name="view" value="tasks">
            @if ($showAll)
                <input type="hidden" name="show_all" value="1">
            @endif
            @if (request()->query('date'))
                <input type="hidden" name="date" value="{{ request()->query('date') }}">
            @endif
            <label class="task-search-field">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari tugas atau subtugas..." maxlength="100" aria-label="Cari nama tugas atau subtugas">
            </label>
            <label class="task-category-filter">
                <span>Kategori</span>
                <select name="category" aria-label="Filter kategori tugas">
                    <option value="">Semua kategori</option>
                    @foreach ($categoryOptions as $value => $label)
                        <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="task-relation-filter">
                <span>Relasi To-do</span>
                <select name="task_relation" aria-label="Filter relasi to-do pada task">
                    <option value="">Semua task</option>
                    <option value="with_todos" @selected($taskRelation === 'with_todos')>Punya to-do</option>
                    <option value="without_todos" @selected($taskRelation === 'without_todos')>Tanpa to-do</option>
                </select>
            </label>
            <button class="task-secondary-button" type="submit">Cari</button>
            @if ($search !== '' || $category !== '' || $taskRelation !== '')
                <a class="task-search-clear" href="{{ route('tasks.index', request()->query('date') ? ['date' => request()->query('date')] : []) }}">Hapus filter</a>
            @endif
        </form>

        @forelse ($tasks as $task)
            <article class="card task-card" id="task-{{ $task->id }}" tabindex="-1">
                <div class="task-card-main">
                    <form method="post" action="{{ route('tasks.toggle', $task->id) }}" class="task-check-form" data-loader-action="toggle">
                        @csrf
                        <input type="hidden" name="selesai" value="0">
                        <input
                            class="task-checkbox"
                            type="checkbox"
                            name="selesai"
                            value="1"
                            @checked($task->selesai)
                            onchange="this.form.requestSubmit()"
                            aria-label="Tandai {{ $task->nama_tugas }} sebagai {{ $task->selesai ? 'belum selesai' : 'selesai' }}"
                        >
                    </form>
                    <div class="task-card-info">
                        <h3 class="task-name {{ $task->selesai ? 'is-complete' : '' }}">{{ $task->nama_tugas }}</h3>
                        @php($taskImages = is_array($task->images ?? null) ? $task->images : json_decode((string) ($task->images ?? ''), true))
                        @php($taskImages = is_array($taskImages) && $taskImages !== [] ? $taskImages : (!empty($task->image) ? [$task->image] : []))
                        @php($todoCount = $todoCounts->get($task->id))
                        @if ($taskImages !== [])
                            <div class="task-image-gallery" role="group" aria-label="Gambar untuk tugas {{ $task->nama_tugas }}" style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.65rem;">
                                @foreach ($taskImages as $imageIndex => $imageName)
                                    <img
                                        class="task-image-preview"
                                        src="{{ route('tasks.image', [$task->id, 'image_index' => $imageIndex]) }}"
                                        alt="Gambar {{ $imageIndex + 1 }} untuk tugas {{ $task->nama_tugas }}"
                                        loading="lazy"
                                        style="width:96px;height:96px;object-fit:cover;border-radius:8px;"
                                    >
                                @endforeach
                            </div>
                        @endif
                        <div class="task-meta">
                            <span><i class="fa-regular fa-calendar" aria-hidden="true"></i> {{ $task->deadline }}</span>
                            <span class="task-category">{{ $task->kategori ?? 'daily' }}</span>
                            @if ($task->reminder_at)
                                <span class="task-reminder-badge"><i class="fa-regular fa-bell" aria-hidden="true"></i> {{ \Illuminate\Support\Carbon::parse($task->reminder_at)->format('d M Y, H:i') }}</span>
                            @endif
                            @if ($task->recurring_type && $task->recurring_type !== 'none')
                                <span><i class="fa-solid fa-repeat" aria-hidden="true"></i>
                                    {{ ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan'][$task->recurring_type] ?? 'Berulang' }}
                                </span>
                            @endif
                            @if ($todoCount)
                                <span class="task-todo-progress">
                                    <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                                    {{ (int) $todoCount->completed }} / {{ (int) $todoCount->total }} to-do selesai
                                </span>
                            @endif
                        </div>
                        <a class="task-detail-link" href="{{ route('tasks.show', $task->id) }}">
                            Detail selengkapnya <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                    <div class="task-actions">
                        <form method="post" action="{{ route('tasks.copy', $task->id) }}" data-loader-action="copy">
                            @csrf
                            <button class="task-icon-button" type="submit" aria-label="Salin tugas {{ $task->nama_tugas }}" title="Salin tugas">
                                <i class="fa-regular fa-copy" aria-hidden="true"></i>
                            </button>
                        </form>
                        <button
                            class="task-icon-button"
                            type="button"
                            data-open-task-edit
                            data-dialog-target="editTaskDialog{{ $task->id }}"
                            aria-label="Edit tugas {{ $task->nama_tugas }}"
                            title="Edit tugas"
                            aria-haspopup="dialog"
                        >
                            <i class="fa-regular fa-pen-to-square" aria-hidden="true"></i>
                        </button>
                        <form method="post" action="{{ route('tasks.destroy', $task->id) }}" data-loader-action="delete" onsubmit="return confirm('Hapus tugas dan seluruh subtugas?')">
                            @csrf
                            @method('delete')
                            <button class="task-icon-button task-delete-button" type="submit" aria-label="Hapus tugas {{ $task->nama_tugas }}" title="Hapus tugas">
                                <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                            </button>
                        </form>
                    </div>
                </div>

                @php($isEditError = $errors->any() && old('_form') === 'task_edit' && (string) old('_task_id') === (string) $task->id)
                <dialog
                    class="task-edit-dialog"
                    id="editTaskDialog{{ $task->id }}"
                    aria-labelledby="editTaskTitle{{ $task->id }}"
                    aria-describedby="editTaskDescription{{ $task->id }}"
                    @if ($isEditError) data-reopen @endif
                >
                    <div class="task-dialog-heading">
                        <div>
                            <p class="tasks-eyebrow">Edit tugas</p>
                            <h2 id="editTaskTitle{{ $task->id }}">Ubah detail tugas</h2>
                            <p id="editTaskDescription{{ $task->id }}">Perbarui nama, tenggat, kategori, atau pengulangan.</p>
                        </div>
                        <button class="task-icon-button" type="button" data-close-task-dialog aria-label="Tutup dialog">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </div>
                    @if ($isEditError)
                        <p class="task-dialog-error" role="alert">{{ $errors->first() }}</p>
                    @endif
                    <form method="post" action="{{ route('tasks.update', $task->id) }}" class="task-form" data-loader-action="update" enctype="multipart/form-data">
                        @csrf
                        @method('put')
                        <input type="hidden" name="_form" value="task_edit">
                        <input type="hidden" name="_task_id" value="{{ $task->id }}">
                        <input type="hidden" name="remove_deadline" value="{{ $isEditError ? old('remove_deadline', '0') : '0' }}" data-remove-deadline-value>
                        <label class="task-field task-field-wide">Nama tugas
                            <input name="nama_tugas" value="{{ $isEditError ? old('nama_tugas', $task->nama_tugas) : $task->nama_tugas }}" maxlength="100" required>
                        </label>
                        <div class="task-field-wide" data-deadline-option>
                            <label class="task-reminder-toggle">
                                <input type="hidden" name="deadline_enabled" value="0">
                                <input
                                    type="checkbox"
                                    name="deadline_enabled"
                                    value="1"
                                    data-deadline-toggle
                                    @checked(
                                        $isEditError
                                            ? old('deadline_enabled', $task->deadline !== null ? '1' : '0') === '1'
                                            : $task->deadline !== null
                                    )
                                >
                                <span>Gunakan tenggat tanggal</span>
                            </label>
                        </div>

                        <div class="task-field-wide task-clear-deadline-row" data-clear-deadline-row>
                            <button
                                class="task-clear-deadline"
                                type="button"
                                data-clear-deadline
                                @if ($task->deadline === null || ($isEditError && old('remove_deadline') === '1')) hidden @endif
                            >
                                <i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i>
                                Hapus tenggat
                            </button>
                        </div>

                        <label class="task-field" data-deadline-field>
                            Tenggat
                            <input
                                type="date"
                                name="deadline"
                                value="{{ $isEditError
                                    ? old('deadline', $task->deadline)
                                    : $task->deadline }}"
                            >
                        </label>

                        <p class="task-recurring-deadline-note task-field-wide" data-deadline-note hidden>Tugas berulang memakai tenggat sebagai tanggal awal. Jika tenggat dihapus, pengulangan berikutnya dihitung mulai hari ini.</p>
                        @php($reminderEnabled = $isEditError ? (bool) old('reminder_enabled', $task->reminder_at ? '1' : '0') : (bool) $task->reminder_at)
                        <div class="task-reminder-field task-field-wide" data-reminder-control>
                            <label class="task-reminder-toggle">
                                <input type="hidden" name="reminder_enabled" value="0">
                                <input type="checkbox" name="reminder_enabled" value="1" data-reminder-toggle @checked($reminderEnabled)>
                                <span>Aktifkan notifikasi untuk tugas ini</span>
                            </label>
                            @php($selectedReminderRepeat = $isEditError ? old('reminder_repeat_type', $task->reminder_repeat_type ?? 'once') : ($task->reminder_repeat_type ?? 'once'))
                            <label class="task-field" data-reminder-repeat @if (!$reminderEnabled) hidden @endif>Template pengingat
                                <select name="reminder_repeat_type" @if (!$reminderEnabled) disabled @endif>
                                    @foreach (['once' => 'Custom (sekali)', 'every_minute' => 'Setiap menit', 'hourly' => 'Setiap jam', 'daily' => 'Harian', 'weekly' => 'Mingguan'] as $value => $label)
                                        <option value="{{ $value }}" @selected($selectedReminderRepeat === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <p class="task-field-wide task-reminder-template-note" data-reminder-template-note @if (!$reminderEnabled) hidden @endif>Untuk pengingat berulang, pilih waktu mulai pengingat pertama.</p>
                            <label class="task-field" data-reminder-time @if (!$reminderEnabled) hidden @endif>Waktu mulai / pengingat pertama (WIB)
                                <input type="datetime-local" name="reminder_at" value="{{ $isEditError ? old('reminder_at', $task->reminder_at ? \Illuminate\Support\Carbon::parse($task->reminder_at)->format('Y-m-d\TH:i') : '') : ($task->reminder_at ? \Illuminate\Support\Carbon::parse($task->reminder_at)->format('Y-m-d\TH:i') : '') }}" @if ($reminderEnabled) required @else disabled @endif>
                            </label>
                        </div>
                        <label class="task-field">Kategori
                            @php($selectedCategory = $isEditError ? old('kategori', $task->kategori ?? 'daily') : ($task->kategori ?? 'daily'))
                            <select name="kategori" required>
                                @foreach (['work' => 'Work', 'casual' => 'Casual', 'game' => 'Game', 'urgent' => 'Urgent'] as $value => $label)
                                    <option value="{{ $value }}" @selected($selectedCategory === $value)>{{ $label }}</option>
                                @endforeach
                                @if (!in_array($selectedCategory, ['work', 'casual', 'game', 'urgent'], true))
                                    <option value="{{ $selectedCategory }}" selected>{{ ucfirst($selectedCategory) }} (kategori lama)</option>
                                @endif
                            </select>
                        </label>
                        <label class="task-field task-field-wide">Pengulangan
                            <select name="recurring_type">
                                @foreach (['none' => 'Tidak berulang', 'daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($isEditError ? old('recurring_type', $task->recurring_type) : $task->recurring_type) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        @php($editTaskImages = is_array($task->images ?? null) ? $task->images : json_decode((string) ($task->images ?? ''), true))
                        @php($editTaskImages = is_array($editTaskImages) && $editTaskImages !== [] ? $editTaskImages : (!empty($task->image) ? [$task->image] : []))
                        <div class="task-field task-field-wide task-edit-images">
                            <span>Gambar tugas</span>
                            @if ($editTaskImages !== [])
                                <div class="task-edit-image-list">
                                    @foreach ($editTaskImages as $imageIndex => $imageName)
                                        <label class="task-edit-image-item">
                                            <img src="{{ route('tasks.image', [$task->id, 'image_index' => $imageIndex]) }}" alt="Gambar tugas {{ $imageIndex + 1 }}">
                                            <span>
                                                <input type="checkbox" name="remove_images[]" value="{{ $imageName }}" @checked(in_array($imageName, old('remove_images', []), true))>
                                                Hapus gambar
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <small>Belum ada gambar.</small>
                            @endif
                            <input type="file" name="images[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple>
                            <small>Pilih gambar baru untuk ditambahkan. Maksimal 10 gambar, 5 MB per gambar.</small>
                        </div>
                        <div class="task-dialog-actions task-field-wide">
                            <button class="task-secondary-button" type="button" data-close-task-dialog>Batal</button>
                            <button class="task-primary-button" type="submit">Simpan perubahan</button>
                        </div>
                    </form>
                </dialog>

                <details class="task-subtasks" data-subtask-parent-id="{{ $task->id }}">
                    <summary class="task-subtasks-heading">
                        <span>Subtugas</span>
                        <span class="task-subtask-count">{{ $subtasks->get($task->id, collect())->count() }}</span>
                    </summary>
                    @if ($subtasks->get($task->id, collect())->isNotEmpty())
                        <div class="task-subtask-toolbar">
                            <label class="task-subtask-select-all">
                                <input type="checkbox" data-select-all-subtasks aria-label="Pilih semua subtugas {{ $task->nama_tugas }}">
                                <span>Pilih semua</span>
                            </label>
                            <form
                                method="post"
                                action="{{ route('tasks.subtasks.bulk-destroy', $task->id) }}"
                                id="deleteSubtasksForm{{ $task->id }}"
                                data-loader-action="subtask-delete"
                                onsubmit="return confirm('Hapus subtugas yang dipilih?')"
                            >
                                @csrf
                                @method('delete')
                                <button class="task-subtask-bulk-delete" type="submit" data-delete-selected-subtasks disabled>
                                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                    Hapus terpilih (<span data-selected-subtask-count>0</span>)
                                </button>
                            </form>
                        </div>
                        <ul class="task-subtask-list">
                            @foreach ($subtasks->get($task->id, collect()) as $subtask)
                                <li class="task-subtask">
                                    <form method="post" action="{{ route('tasks.subtasks.update', $subtask->id) }}" class="task-subtask-check" data-loader-action="subtask-update">
                                        @csrf
                                        @method('put')
                                        <input type="hidden" name="nama_tugas" value="{{ $subtask->nama_tugas }}">
                                        <input type="hidden" name="selesai" value="0">
                                        <input
                                            class="task-subtask-select"
                                            type="checkbox"
                                            name="subtask_ids[]"
                                            value="{{ $subtask->id }}"
                                            form="deleteSubtasksForm{{ $task->id }}"
                                            aria-label="Pilih subtugas {{ $subtask->nama_tugas }}"
                                        >
                                        <input
                                            class="task-checkbox"
                                            type="checkbox"
                                            name="selesai"
                                            value="1"
                                            @checked($subtask->selesai)
                                            onchange="this.form.requestSubmit()"
                                            aria-label="Tandai subtugas {{ $subtask->nama_tugas }} sebagai {{ $subtask->selesai ? 'belum selesai' : 'selesai' }}"
                                        >
                                        <span class="{{ $subtask->selesai ? 'is-complete' : '' }}">{{ $subtask->nama_tugas }}</span>
                                    </form>
                                    <form method="post" action="{{ route('tasks.subtasks.destroy', $subtask->id) }}" data-loader-action="subtask-delete" onsubmit="return confirm('Hapus subtugas ini?')">
                                        @csrf
                                        @method('delete')
                                        <button class="task-subtask-delete" type="submit" aria-label="Hapus subtugas {{ $subtask->nama_tugas }}" title="Hapus subtugas">
                                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="task-no-subtasks">Belum ada subtugas.</p>
                    @endif

                    <form method="post" action="{{ route('tasks.subtasks.store', $task->id) }}" class="task-add-subtask" data-loader-action="subtask-create">
                        @csrf
                        <label class="task-field">Tambah subtugas
                            <input name="nama_subtask" maxlength="100" placeholder="Tulis subtugas..." required>
                        </label>
                        <button class="task-secondary-button" type="submit">Tambah</button>
                    </form>
                </details>
            </article>
        @empty
            <div class="card task-empty">
@if ($search !== '' || $category !== '')
                    <span class="task-empty-icon" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <h3>Tugas tidak ditemukan</h3>
                    <p>Tidak ada tugas yang cocok dengan filter yang dipilih.</p>
                @else
                    <span class="task-empty-icon" aria-hidden="true"><i class="fa-regular fa-circle-check"></i></span>
                    <h3>Belum ada tugas</h3>
                    <p>Buat tugas pertama untuk mulai mengatur harimu.</p>
                @endif
            </div>
        @endforelse
    </section>
    </section>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const tabs = [...document.querySelectorAll('.tasks-view-tab')];
    const panels = [...document.querySelectorAll('.tasks-view-panel')];

    const showView = (view, updateHistory = true) => {
        const selectedTab = tabs.find(tab => tab.dataset.view === view);
        if (!selectedTab) return;

        tabs.forEach(tab => {
            const selected = tab === selectedTab;
            tab.setAttribute('aria-selected', String(selected));
            if (selected) {
                tab.setAttribute('aria-current', 'page');
            } else {
                tab.removeAttribute('aria-current');
            }
        });

        panels.forEach(panel => {
            const selected = panel.id === selectedTab.getAttribute('aria-controls');
            panel.hidden = !selected;
            if (selected) {
                panel.classList.remove('is-entering');
                void panel.offsetWidth;
                panel.classList.add('is-entering');
            } else {
                panel.classList.remove('is-entering');
            }
        });

        if (updateHistory) {
            const url = new URL(window.location.href);
            url.searchParams.set('view', view);
            window.history.pushState({ view }, '', url);
        }

        document.dispatchEvent(new CustomEvent('tasks:view-change', { detail: { view } }));
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', event => {
            event.preventDefault();
            showView(tab.dataset.view);
        });
        tab.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            const direction = event.key === 'ArrowRight' ? 1 : -1;
            const nextTab = tabs[(index + direction + tabs.length) % tabs.length];
            nextTab.focus();
            showView(nextTab.dataset.view);
        });
    });

    window.addEventListener('popstate', () => {
        const view = new URL(window.location.href).searchParams.get('view');
        showView(view === 'todos' ? 'todos' : 'tasks', false);
    });

    panels.forEach(panel => {
        let touchStart = null;

        panel.addEventListener('pointerdown', event => {
            if (event.pointerType !== 'touch') return;
            if (event.target instanceof Element && event.target.closest('a, button, input, textarea, select, form, details, summary')) {
                touchStart = null;
                return;
            }
            touchStart = { x: event.clientX, y: event.clientY };
        });
        panel.addEventListener('pointerup', event => {
            if (!touchStart) return;
            const deltaX = event.clientX - touchStart.x;
            const deltaY = event.clientY - touchStart.y;
            touchStart = null;
            if (Math.abs(deltaX) < 70 || Math.abs(deltaX) < Math.abs(deltaY) * 1.3) return;

            const targetTab = document.querySelector(deltaX < 0 ? '#tasks-tab' : '#daily-todos-tab');
            if (targetTab instanceof HTMLAnchorElement) showView(targetTab.dataset.view);
        });
        panel.addEventListener('pointercancel', () => { touchStart = null; });
    });

    const dailyTodoDialog = document.querySelector('[data-daily-todo-dialog]');
    const setTodoRepeatDays = (form, recurrenceType, selectedDays = null) => {
        const selector = form.querySelector('[name="recurring_type"]');
        const dayGroup = form.querySelector('[data-repeat-days]');
        if (!(selector instanceof HTMLSelectElement) || !(dayGroup instanceof HTMLElement)) return;

        const showDays = recurrenceType === 'weekly_custom';
        dayGroup.hidden = !showDays;
        dayGroup.querySelectorAll('input[name="recurring_days[]"]').forEach(input => {
            if (!(input instanceof HTMLInputElement)) return;
            input.disabled = !showDays;
            if (selectedDays !== null) input.checked = selectedDays.includes(input.value);
        });
    };

    if (dailyTodoDialog instanceof HTMLDialogElement) {
        const createTodoForm = dailyTodoDialog.querySelector('form');
        const createRecurrence = createTodoForm?.querySelector('[name="recurring_type"]');
        if (createTodoForm instanceof HTMLFormElement && createRecurrence instanceof HTMLSelectElement) {
            createRecurrence.addEventListener('change', () => setTodoRepeatDays(createTodoForm, createRecurrence.value));
            setTodoRepeatDays(createTodoForm, createRecurrence.value);
        }

        const openDailyTodoDialog = () => {
            if (!dailyTodoDialog.open) dailyTodoDialog.showModal();
            dailyTodoDialog.querySelector('[name="title"]')?.focus();
        };

        document.addEventListener('todo:open-create', openDailyTodoDialog);
        dailyTodoDialog.querySelectorAll('[data-close-daily-todo-dialog]').forEach(button => {
            button.addEventListener('click', () => dailyTodoDialog.close());
        });
        dailyTodoDialog.addEventListener('click', event => {
            if (event.target === dailyTodoDialog) dailyTodoDialog.close();
        });
        if (dailyTodoDialog.hasAttribute('data-reopen')) openDailyTodoDialog();
    }

    const editTodoDialog = document.querySelector('[data-edit-daily-todo-dialog]');
    const editTodoForm = editTodoDialog?.querySelector('[data-edit-daily-todo-form]');
    if (editTodoDialog instanceof HTMLDialogElement && editTodoForm instanceof HTMLFormElement) {
        const titleInput = editTodoForm.querySelector('[name="title"]');
        const taskInput = editTodoForm.querySelector('[name="task_id"]');
        const repeatInput = editTodoForm.querySelector('[name="recurring_type"]');
        const idInput = editTodoForm.querySelector('[name="_todo_id"]');
        const dateInput = editTodoForm.querySelector('[name="date"]');
        const scopeGroup = editTodoForm.querySelector('[data-series-scope]');
        const scopeCheckbox = editTodoForm.querySelector('[name="apply_to_series"]');
        if (repeatInput instanceof HTMLSelectElement) {
            repeatInput.addEventListener('change', () => setTodoRepeatDays(editTodoForm, repeatInput.value));
            setTodoRepeatDays(editTodoForm, repeatInput.value);
        }

        document.querySelectorAll('[data-edit-daily-todo]').forEach(button => {
            button.addEventListener('click', () => {
                if (!(titleInput instanceof HTMLInputElement) || !(taskInput instanceof HTMLSelectElement) || !(repeatInput instanceof HTMLSelectElement) || !(idInput instanceof HTMLInputElement) || !(dateInput instanceof HTMLInputElement)) return;
                idInput.value = button.dataset.todoId || '';
                dateInput.value = button.dataset.todoDate || '';
                titleInput.value = button.dataset.todoTitle || '';
                taskInput.value = button.dataset.taskId || '';
                repeatInput.value = button.dataset.recurringType || 'none';
                setTodoRepeatDays(editTodoForm, repeatInput.value, (button.dataset.recurringDays || '').split(',').filter(Boolean));
                if (scopeGroup instanceof HTMLElement) scopeGroup.hidden = repeatInput.value === 'none';
                if (scopeCheckbox instanceof HTMLInputElement) scopeCheckbox.checked = repeatInput.value !== 'none';
                editTodoForm.action = button.dataset.updateUrl || editTodoForm.action;
                if (!editTodoDialog.open) editTodoDialog.showModal();
                titleInput.focus();
                titleInput.select();
            });
        });

        editTodoDialog.querySelectorAll('[data-close-daily-todo-dialog]').forEach(button => {
            button.addEventListener('click', () => editTodoDialog.close());
        });
        editTodoDialog.addEventListener('click', event => {
            if (event.target === editTodoDialog) editTodoDialog.close();
        });
        if (editTodoDialog.hasAttribute('data-reopen')) {
            if (idInput instanceof HTMLInputElement) editTodoForm.action = editTodoForm.action.replace(/\/0$/, `/${idInput.value}`);
            if (repeatInput instanceof HTMLSelectElement) setTodoRepeatDays(editTodoForm, repeatInput.value);
            if (scopeGroup instanceof HTMLElement && repeatInput instanceof HTMLSelectElement) scopeGroup.hidden = repeatInput.value === 'none';
            if (!editTodoDialog.open) editTodoDialog.showModal();
            titleInput?.focus();
        }
    }

    const deleteTodoDialog = document.querySelector('[data-delete-daily-todo-dialog]');
    const deleteTodoForm = deleteTodoDialog?.querySelector('[data-delete-daily-todo-form]');
    if (deleteTodoDialog instanceof HTMLDialogElement && deleteTodoForm instanceof HTMLFormElement) {
        const deleteDate = deleteTodoForm.querySelector('[name="date"]');
        document.querySelectorAll('[data-delete-daily-todo]').forEach(button => {
            button.addEventListener('click', () => {
                if (!(deleteDate instanceof HTMLInputElement)) return;
                deleteTodoForm.action = button.dataset.deleteUrl || deleteTodoForm.action;
                deleteDate.value = button.dataset.todoDate || '';
                const singleOption = deleteTodoForm.querySelector('[name="delete_scope"][value="single"]');
                if (singleOption instanceof HTMLInputElement) singleOption.checked = true;
                if (!deleteTodoDialog.open) deleteTodoDialog.showModal();
            });
        });
        deleteTodoDialog.querySelectorAll('[data-close-daily-todo-dialog]').forEach(button => {
            button.addEventListener('click', () => deleteTodoDialog.close());
        });
        deleteTodoDialog.addEventListener('click', event => {
            if (event.target === deleteTodoDialog) deleteTodoDialog.close();
        });
    }

    document.querySelectorAll('.task-form').forEach(form => {
        const reminderToggle = form.querySelector('[data-reminder-toggle]');
        const reminderTime = form.querySelector('[data-reminder-time]');
        const reminderInput = reminderTime?.querySelector('[name="reminder_at"]');
        const reminderRepeat = form.querySelector('[data-reminder-repeat]');
        const reminderRepeatInput = reminderRepeat?.querySelector('[name="reminder_repeat_type"]');
        const reminderTemplateNote = form.querySelector('[data-reminder-template-note]');
        if (reminderToggle instanceof HTMLInputElement && reminderTime instanceof HTMLElement && reminderInput instanceof HTMLInputElement) {
            const updateReminderVisibility = () => {
                reminderTime.hidden = !reminderToggle.checked;
                reminderInput.disabled = !reminderToggle.checked;
                reminderInput.required = reminderToggle.checked;
                if (reminderRepeat instanceof HTMLElement) reminderRepeat.hidden = !reminderToggle.checked;
                if (reminderRepeatInput instanceof HTMLSelectElement) reminderRepeatInput.disabled = !reminderToggle.checked;
                if (reminderTemplateNote instanceof HTMLElement) reminderTemplateNote.hidden = !reminderToggle.checked;
            };
            reminderToggle.addEventListener('change', updateReminderVisibility);
            updateReminderVisibility();
        }

        const recurrence = form.querySelector('[name="recurring_type"]');
        const deadlineOption = form.querySelector('[data-deadline-option]');
        const deadlineToggle = form.querySelector('[data-deadline-toggle]');
        const clearDeadlineButton = form.querySelector('[data-clear-deadline]');
        const removeDeadlineValue = form.querySelector('[data-remove-deadline-value]');
        const deadlineField = form.querySelector('[data-deadline-field]');
        const deadlineInput = deadlineField?.querySelector('[name="deadline"]');
        const deadlineNote = form.querySelector('[data-deadline-note]');
        const clearDeadlineRow = form.querySelector('[data-clear-deadline-row]');

        if (
            !(recurrence instanceof HTMLSelectElement) ||
            !(deadlineField instanceof HTMLElement) ||
            !(deadlineInput instanceof HTMLInputElement) ||
            !(deadlineToggle instanceof HTMLInputElement)
        ) {
            return;
        }

        const updateDeadlineVisibility = () => {
            const recurring = recurrence.value !== 'none';
            const useDeadline = deadlineToggle.checked && !recurring;

            if (deadlineOption instanceof HTMLElement) {
                deadlineOption.hidden = recurring;
            }

            deadlineToggle.disabled = recurring;
            deadlineField.hidden = !useDeadline;
            deadlineInput.disabled = !useDeadline;
            deadlineInput.required = useDeadline;

            if (deadlineNote instanceof HTMLElement) {
                deadlineNote.hidden = !recurring;
            }

            if (clearDeadlineButton instanceof HTMLButtonElement) clearDeadlineButton.hidden = !deadlineInput.value;
            if (clearDeadlineRow instanceof HTMLElement) clearDeadlineRow.hidden = !deadlineInput.value;
        };

        recurrence.addEventListener('change', updateDeadlineVisibility);
        deadlineToggle.addEventListener('change', updateDeadlineVisibility);

        clearDeadlineButton?.addEventListener('click', () => {
            deadlineInput.value = '';
            if (removeDeadlineValue instanceof HTMLInputElement) removeDeadlineValue.value = '1';
            deadlineToggle.checked = false;
            deadlineToggle.dispatchEvent(new Event('change', { bubbles: true }));
        });
        deadlineToggle.addEventListener('change', () => {
            if (deadlineToggle.checked && removeDeadlineValue instanceof HTMLInputElement) removeDeadlineValue.value = '0';
        });

        if (removeDeadlineValue instanceof HTMLInputElement && removeDeadlineValue.value === '1') {
            deadlineInput.value = '';
            if (clearDeadlineButton instanceof HTMLButtonElement) clearDeadlineButton.hidden = true;
        }

        updateDeadlineVisibility();
    });

    const dialog = document.querySelector('[data-task-dialog]');
    const openDialog = (targetDialog) => {
        if (!targetDialog.open) targetDialog.showModal();
        targetDialog.querySelector('[name="nama_tugas"]')?.focus();
    };

    if (dialog instanceof HTMLDialogElement) {
        document.addEventListener('task:open-create', () => openDialog(dialog));
        document.querySelectorAll('[data-open-task-dialog]').forEach(openButton => {
            openButton.addEventListener('click', () => openDialog(dialog));
        });
        if (dialog.querySelector('.task-dialog-error')) openDialog(dialog);
    }

    document.querySelectorAll('[data-open-task-edit]').forEach(button => {
        if (!(button instanceof HTMLButtonElement)) return;

        button.addEventListener('click', () => {
            const targetId = button.dataset.dialogTarget;
            const editDialog = targetId ? document.getElementById(targetId) : null;
            if (editDialog instanceof HTMLDialogElement) openDialog(editDialog);
        });
    });

    document.querySelectorAll('.task-create-dialog, .task-edit-dialog').forEach(taskDialog => {
        if (!(taskDialog instanceof HTMLDialogElement)) return;

        taskDialog.querySelectorAll('[data-close-task-dialog]').forEach(button => {
            button.addEventListener('click', () => taskDialog.close());
        });
        taskDialog.addEventListener('click', event => {
            if (event.target === taskDialog) taskDialog.close();
        });
        if (taskDialog.hasAttribute('data-reopen')) openDialog(taskDialog);
    });

    document.querySelectorAll('.task-subtasks').forEach(details => {
        const selectAll = details.querySelector('[data-select-all-subtasks]');
        const selections = [...details.querySelectorAll('.task-subtask-select')];
        const deleteButton = details.querySelector('[data-delete-selected-subtasks]');
        const selectedCount = details.querySelector('[data-selected-subtask-count]');

        if (!(selectAll instanceof HTMLInputElement) || !(deleteButton instanceof HTMLButtonElement)) return;

        const updateSelection = () => {
            const selected = selections.filter(checkbox => checkbox.checked).length;
            selectAll.checked = selected === selections.length;
            selectAll.indeterminate = selected > 0 && selected < selections.length;
            deleteButton.disabled = selected === 0;
            if (selectedCount) selectedCount.textContent = String(selected);
        };

        selectAll.addEventListener('change', () => {
            selections.forEach(checkbox => { checkbox.checked = selectAll.checked; });
            updateSelection();
        });
        selections.forEach(checkbox => checkbox.addEventListener('change', updateSelection));
    });
})();
</script>
@endpush

@php
    $fabContext = match (request()->route()?->getName()) {
        'tasks.index' => request()->query('view') === 'todos'
            ? ['label' => 'Quick add to-do', 'icon' => 'fa-circle-plus', 'action' => 'todo']
            : ['label' => 'Tambah tugas', 'icon' => 'fa-list-check', 'action' => 'task'],
        'tasks.show' => ['label' => 'Tambah subtugas', 'icon' => 'fa-list-check', 'action' => 'subtask'],
        'money.index' => ['label' => 'Tambah transaksi', 'icon' => 'fa-wallet', 'action' => 'money'],
        'notes.index' => ['label' => 'Tambah catatan', 'icon' => 'fa-note-sticky', 'action' => 'note'],
        'files.index' => ['label' => 'Upload file', 'icon' => 'fa-folder-plus', 'action' => 'file'],
        'calendar.index' => ['label' => 'Tambah penanda', 'icon' => 'fa-calendar-plus', 'action' => 'calendar'],
        default => null,
    };
@endphp

<div @class(['fab-container', 'fab-container-hidden' => request()->routeIs('admin.telegram-commands.*', 'whatsapp.settings')])>
    <button
        class="fab-main{{ $fabContext ? ' fab-main--action' : '' }}"
        id="fabToggle"
        type="button"
        @if ($fabContext)
            data-fab-action="{{ $fabContext['action'] }}"
            aria-label="{{ $fabContext['label'] }}"
        @else
            aria-label="Buka akses cepat"
        @endif
    >
        <i class="fa-solid {{ $fabContext ? $fabContext['icon'] : 'fa-plus' }}" aria-hidden="true"></i>
        @if ($fabContext)
            <span>{{ $fabContext['label'] }}</span>
        @endif
    </button>
    @unless ($fabContext)
        <nav class="fab-menu" id="fabMenu" aria-label="Akses cepat">
            <a href="{{ route('tasks.index') }}" class="fab-item"><i class="fa-solid fa-list-check"></i><span>Tugas</span></a>
            <a href="{{ route('money.index') }}" class="fab-item"><i class="fa-solid fa-wallet"></i><span>Keuangan</span></a>
            <a href="{{ route('notes.index') }}" class="fab-item"><i class="fa-solid fa-note-sticky"></i><span>Catatan</span></a>
            <a href="{{ route('files.index') }}" class="fab-item"><i class="fa-solid fa-folder"></i><span>File</span></a>
        </nav>
    @endunless
</div>

<script>
(() => {
    const toggle = document.getElementById('fabToggle');
    const menu = document.getElementById('fabMenu');
    if (toggle.dataset.fabAction) {
        toggle.addEventListener('click', () => {
            if (toggle.dataset.fabAction === 'task') {
                document.dispatchEvent(new CustomEvent('task:open-create'));
            } else if (toggle.dataset.fabAction === 'todo') {
                document.dispatchEvent(new CustomEvent('todo:open-create'));
            } else if (toggle.dataset.fabAction === 'subtask') {
                document.dispatchEvent(new CustomEvent('task:open-subtask'));
            } else if (toggle.dataset.fabAction === 'money') {
                const dialog = document.querySelector('[data-money-dialog]');
                if (dialog instanceof HTMLDialogElement && !dialog.open) {
                    dialog.showModal();
                    dialog.querySelector('[name="type"]')?.focus();
                }
            } else if (toggle.dataset.fabAction === 'note') {
                document.dispatchEvent(new CustomEvent('note:open-create'));
            } else if (toggle.dataset.fabAction === 'file') {
                const dialog = document.querySelector('[data-file-upload-dialog]');
                if (dialog instanceof HTMLDialogElement && !dialog.open) {
                    dialog.showModal();
                    dialog.querySelector('[data-file-name-input]')?.focus();
                }
            } else if (toggle.dataset.fabAction === 'calendar') {
                document.dispatchEvent(new CustomEvent('calendar:open-create'));
            }
        });
    } else {
        toggle.addEventListener('click', event => {
            event.stopPropagation();
            menu.classList.toggle('show');
        });
        document.addEventListener('click', () => menu.classList.remove('show'));
    }

    const updateTaskFab = view => {
        if (toggle.dataset.fabAction !== 'task' && toggle.dataset.fabAction !== 'todo') return;

        const isTodoView = view === 'todos';
        const action = isTodoView ? 'todo' : 'task';
        const label = isTodoView ? 'Quick add to-do' : 'Tambah tugas';
        const icon = isTodoView ? 'fa-circle-plus' : 'fa-list-check';
        toggle.dataset.fabAction = action;
        toggle.setAttribute('aria-label', label);
        toggle.querySelector('i')?.classList.replace(
            isTodoView ? 'fa-list-check' : 'fa-circle-plus',
            icon,
        );
        const labelElement = toggle.querySelector('span');
        if (labelElement) labelElement.textContent = label;
    };

    document.addEventListener('tasks:view-change', event => {
        updateTaskFab(event.detail?.view);
    });

    const clock = document.getElementById('floatingClock');
    const mode = @json(request()->attributes->get('currentUser')->clock_mode ?: 'clock');
    const countdownSeconds = Number(@json((int) request()->attributes->get('currentUser')->countdown_seconds));
    const workSeconds = Number(@json((int) (request()->attributes->get('currentUser')->pomodoro_work ?: 25) * 60));
    const breakSeconds = Number(@json((int) (request()->attributes->get('currentUser')->pomodoro_break ?: 5) * 60));
    const pad = value => String(value).padStart(2, '0');
    let startTime = Number(localStorage.getItem('mydaily.stopwatchStart')) || Date.now();
    let countdownEnd = Number(localStorage.getItem('mydaily.countdownEnd'));
    let pomodoroType = localStorage.getItem('mydaily.pomodoroType') || 'work';
    let pomodoroEnd = Number(localStorage.getItem('mydaily.pomodoroEnd'));
    if (mode === 'countdown' && !countdownEnd) {
        countdownEnd = Date.now() + countdownSeconds * 1000;
        localStorage.setItem('mydaily.countdownEnd', String(countdownEnd));
    }
    if (mode === 'pomodoro' && !pomodoroEnd) {
        pomodoroEnd = Date.now() + workSeconds * 1000;
        localStorage.setItem('mydaily.pomodoroEnd', String(pomodoroEnd));
    }
    const format = seconds => {
        seconds = Math.max(0, seconds);
        return `${pad(Math.floor(seconds / 3600))}:${pad(Math.floor((seconds % 3600) / 60))}:${pad(seconds % 60)}`;
    };
    const updateClock = () => {
        const now = Date.now();
        if (mode === 'clock') {
            clock.textContent = new Date().toLocaleTimeString('id-ID', { hour12: false });
        } else if (mode === 'stopwatch') {
            clock.textContent = format(Math.floor((now - startTime) / 1000));
            localStorage.setItem('mydaily.stopwatchStart', String(startTime));
        } else if (mode === 'countdown') {
            const remaining = Math.ceil((countdownEnd - now) / 1000);
            clock.textContent = format(remaining);
            if (remaining <= 0) {
                localStorage.removeItem('mydaily.countdownEnd');
                countdownEnd = 0;
            }
        } else if (mode === 'pomodoro') {
            let remaining = Math.ceil((pomodoroEnd - now) / 1000);
            if (remaining <= 0) {
                pomodoroType = pomodoroType === 'work' ? 'break' : 'work';
                pomodoroEnd = now + (pomodoroType === 'work' ? workSeconds : breakSeconds) * 1000;
                localStorage.setItem('mydaily.pomodoroType', pomodoroType);
                localStorage.setItem('mydaily.pomodoroEnd', String(pomodoroEnd));
                remaining = Math.ceil((pomodoroEnd - now) / 1000);
            }
            clock.textContent = `${pomodoroType === 'work' ? '🍅' : '☕'} ${format(remaining)}`;
        }
    };
    updateClock();
    window.setInterval(updateClock, 1000);
})();
</script>

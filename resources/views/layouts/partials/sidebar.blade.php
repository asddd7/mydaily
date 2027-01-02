<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <span class="logo-icon"><i class="fa-solid fa-calendar-check"></i></span>
        <span class="logo-full">MYDAILY</span>
    </div>
    <div class="sidebar-section">MENU UTAMA</div>
    <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>
        <i class="fa-solid fa-house"></i><span>Dashboard</span>
    </a>
    <a href="{{ route('tasks.index') }}" @class(['active' => request()->routeIs('tasks.*')])>
        <i class="fa-solid fa-list-check"></i><span>Tugas &amp; To-do</span>
    </a>
    <div class="sidebar-games-group">
        <a href="{{ route('games.index') }}" @class(['active' => request()->routeIs('games.*') && !request()->query('game')])>
            <i class="fa-solid fa-gamepad"></i><span>Semua Game</span>
        </a>
        <nav class="sidebar-games-submenu" aria-label="Pilih game">
            @foreach ([
                'arknights' => 'Arknights',
                'endfield' => 'Arknights: Endfield',
                'starrail' => 'Honkai: Star Rail',
                'fgo-na' => 'Fate/Grand Order NA',
                'silver-palace' => 'Silver Palace',
            ] as $gameKey => $gameName)
                <a href="{{ route('games.index', ['game' => $gameKey]) }}" @class(['active' => request()->routeIs('games.*') && request()->query('game') === $gameKey])>
                    <span>{{ $gameName }}</span>
                </a>
            @endforeach
        </nav>
    </div>
    <a href="{{ route('money.index') }}" @class(['active' => request()->routeIs('money.*')])>
        <i class="fa-solid fa-wallet"></i><span>Pengatur Keuangan</span>
    </a>
    <a href="{{ route('notes.index') }}" @class(['active' => request()->routeIs('notes.*')])>
        <i class="fa-solid fa-note-sticky"></i><span>Catatan</span>
    </a>
    <a href="{{ route('profile.show') }}" @class(['active' => request()->routeIs('profile.*')])>
        <i class="fa-solid fa-user"></i><span>Profil</span>
    </a>
    <a href="{{ route('files.index') }}" @class(['active' => request()->routeIs('files.*')])>
        <i class="fa-solid fa-folder"></i><span>File Manager</span>
    </a>
    <div class="sidebar-section">PENGATURAN</div>
    <a href="{{ route('clock.edit') }}" @class(['active' => request()->routeIs('clock.*')])>
        <i class="fa-solid fa-clock"></i><span>Pengaturan Jam</span>
    </a>
    <a href="{{ route('whatsapp.settings') }}" @class(['active' => request()->routeIs('whatsapp.*')])>
        <i class="fa-brands fa-whatsapp"></i><span>WhatsApp Bot</span>
    </a>
    <a href="{{ route('telegram.settings') }}" @class(['active' => request()->routeIs('telegram.*')])>
        <i class="fa-brands fa-telegram"></i><span>Telegram Bot</span>
    </a>
    @if (request()->attributes->get('currentUser')->role === 'admin')
        <a href="{{ route('admin.database-structure') }}" @class(['active' => request()->routeIs('admin.database-structure')])>
            <i class="fa-solid fa-table"></i><span>Struktur DB</span>
        </a>
        <a href="{{ route('admin.telegram-commands.index') }}" @class(['active' => request()->routeIs('admin.telegram-commands.*')])>
            <i class="fa-solid fa-sliders"></i><span>Command Telegram</span>
        </a>
    @endif
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

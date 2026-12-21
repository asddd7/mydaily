@extends('layouts.app')

@section('title', 'Game - MyDaily')

@push('styles')
    @vite('resources/css/games.css')
    <style>
        .content .games-page .games-grid { display: flex !important; flex-direction: column !important; min-width: 0; }
        .content .games-page .games-card { width: 100%; min-width: 0; }
        .content .games-page .games-card:hover,
        .content .games-page .games-filter-button:hover { transform: none !important; }
        .content .games-page .games-card-items { display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)) !important; min-width: 0; }
        @media (max-width: 980px) {
            .content .games-page .games-card-items { grid-template-columns: 1fr !important; }
            .content .games-page .games-heading { align-items: flex-start; flex-direction: column; }
            .content .games-page .games-filter { max-width: 100%; flex-wrap: nowrap; overflow-x: auto; }
        }
    </style>
@endpush

@section('content')
<div class="games-page">
    <section class="card games-heading">
        <div>
            <p class="games-eyebrow">Jadwal aktivitas game</p>
            <h1>Game</h1>
            <p>Pantau event dan misi yang sedang berjalan dari satu halaman.</p>
        </div>
        <span class="games-demo-badge"><i class="fa-solid fa-flask" aria-hidden="true"></i> Arknights: API resmi</span>
    </section>

    <p class="card games-api-note">
        Arknights mengambil data dari API resmi melalui Cloudflare Worker. Game lain masih memakai data contoh.
    </p>

    <div class="card games-filter" role="group" aria-label="Filter game">
        <button type="button" class="games-filter-button is-active" data-game-filter="all">Semua game</button>
        @foreach ($games as $game)
            <button type="button" class="games-filter-button" data-game-filter="{{ $game['key'] }}">
                {{ $game['name'] }}
            </button>
        @endforeach
    </div>

    <div class="games-grid">
        @foreach ($games as $game)
            <article
                class="card games-card"
                data-game-card="{{ $game['key'] }}"
                @if ($game['key'] === 'arknights') data-game-api-url="{{ $arknightsApiUrl }}" @endif
                style="--game-accent: {{ $game['accent'] }}"
            >
                <header class="games-card-header">
                    <span class="games-card-logo" aria-hidden="true">{{ $game['short_name'] }}</span>
                    <div>
                        <h2>{{ $game['name'] }}</h2>
                        <p>{{ $game['description'] }}</p>
                        @if ($game['key'] === 'arknights')
                            <span class="games-source-badge" data-game-source-badge>Menunggu API</span>
                        @endif
                    </div>
                </header>

                <p class="games-api-status" data-game-api-status @if ($game['key'] !== 'arknights') hidden @endif>
                    @if ($arknightsApiUrl)
                        Mengambil event Arknights...
                    @else
                        Worker belum dikonfigurasi; data contoh ditampilkan.
                    @endif
                </p>

                <div class="games-card-items" data-game-items>
                    @foreach ($game['items'] as $item)
                        <section class="games-item">
                            <div class="games-item-heading">
                                <span class="games-item-type games-item-type-{{ $item['type'] }}">
                                    {{ $item['type'] === 'event' ? 'Event' : 'Misi' }}
                                </span>
                                <span class="games-countdown" data-game-countdown="{{ $item['ends_at'] }}" aria-live="polite">
                                    Menghitung...
                                </span>
                            </div>
                            <h3>{{ $item['title'] }}</h3>
                            <p>{{ $item['description'] }}</p>
                            <time datetime="{{ $item['ends_at'] }}">
                                Berakhir {{ \Illuminate\Support\Carbon::parse($item['ends_at'])->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                            </time>
                        </section>
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const filterButtons = document.querySelectorAll('[data-game-filter]');
    const gameCards = document.querySelectorAll('[data-game-card]');

    const formatCountdown = milliseconds => {
        if (milliseconds <= 0) return 'Sudah berakhir';
        const seconds = Math.floor(milliseconds / 1000);
        const days = Math.floor(seconds / 86400);
        const hours = Math.floor((seconds % 86400) / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const remainingSeconds = seconds % 60;
        if (days > 0) return `${days}h ${hours}j ${minutes}m`;
        if (hours > 0) return `${hours}j ${minutes}m ${remainingSeconds}d`;
        return `${minutes}m ${remainingSeconds}d`;
    };

    const updateCountdowns = () => {
        const now = Date.now();
        document.querySelectorAll('[data-game-countdown]').forEach(element => {
            const endAt = Date.parse(element.dataset.gameCountdown || '');
            element.textContent = Number.isFinite(endAt)
                ? formatCountdown(endAt - now)
                : 'Tanggal tidak valid';
        });
    };

    const formatDateTime = isoString => {
        const date = new Date(isoString);
        if (!Number.isFinite(date.getTime())) return 'Tanggal tidak tersedia';
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }).format(date)+' WIB';
    };

    const createItem = item => {
        const section = document.createElement('section');
        section.className = 'games-item';
        const heading = document.createElement('div');
        heading.className = 'games-item-heading';
        const type = document.createElement('span');
        type.className = `games-item-type games-item-type-${item.type === 'mission' ? 'mission' : 'event'}`;
        type.textContent = item.type === 'mission' ? 'Misi' : 'Event';
        const countdown = document.createElement('span');
        countdown.className = 'games-countdown';
        countdown.dataset.gameCountdown = item.ends_at;
        countdown.setAttribute('aria-live', 'polite');
        const title = document.createElement('h3');
        title.textContent = item.title;
        const description = document.createElement('p');
        description.textContent = item.description;
        const time = document.createElement('time');
        time.dateTime = item.ends_at;
        time.textContent = `Berakhir ${formatDateTime(item.ends_at)}`;
        heading.append(type, countdown);
        section.append(heading, title, description, time);
        return section;
    };

    const renderArknights = (card, items) => {
        const container = card.querySelector('[data-game-items]');
        if (!container) return;
        container.replaceChildren();
        if (!Array.isArray(items) || items.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'games-api-status';
            empty.textContent = 'Tidak ada event aktif yang ditemukan.';
            container.append(empty);
            return;
        }
        items.forEach(item => container.append(createItem(item)));
    };

    const loadArknights = async card => {
        const apiUrl = card.dataset.gameApiUrl;
        const status = card.querySelector('[data-game-api-status]');
        const sourceBadge = card.querySelector('[data-game-source-badge]');
        if (!apiUrl) {
            if (sourceBadge) sourceBadge.textContent = 'Data contoh';
            if (status) {
                status.dataset.state = 'error';
                status.textContent = 'Worker belum dikonfigurasi; data contoh ditampilkan.';
            }
            return;
        }
        try {
            const response = await fetch(apiUrl, {
                method: 'GET',
                mode: 'cors',
                credentials: 'omit',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (!response.ok || !Array.isArray(data.items)) {
                throw new Error(data.error || `API Arknights gagal (${response.status}).`);
            }
            renderArknights(card, data.items);
            if (sourceBadge) sourceBadge.textContent = data.stale ? 'Cache Arknights' : 'API Arknights';
            if (status) {
                status.dataset.state = data.stale ? 'stale' : 'live';
                status.textContent = data.stale
                    ? 'API sementara gagal; cache Arknights terakhir ditampilkan.'
                    : 'Event Arknights diperbarui dari API resmi.';
            }
        } catch (error) {
            console.error('Arknights API failed:', error);
            if (sourceBadge) sourceBadge.textContent = 'Data contoh';
            if (status) {
                status.dataset.state = 'error';
                status.textContent = 'API gagal; data contoh Arknights ditampilkan.';
            }
        }
    };

    filterButtons.forEach(button => {
        button.addEventListener('click', () => {
            const selected = button.dataset.gameFilter || 'all';
            filterButtons.forEach(item => item.classList.toggle('is-active', item === button));
            gameCards.forEach(card => {
                card.hidden = selected !== 'all' && card.dataset.gameCard !== selected;
            });
        });
    });

    updateCountdowns();
    document.querySelectorAll('[data-game-api-url]').forEach(card => void loadArknights(card));
    window.setInterval(updateCountdowns, 1000);
})();
</script>
@endpush

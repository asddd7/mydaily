@extends('layouts.app')

@section('title', 'Kelola Misi & Event Lokal - MyDaily')

@push('styles')
    @vite('resources/css/games.css')
@endpush

@section('content')
<div class="games-page games-activities-page">
    <section class="card games-heading games-activities-heading">
        <div>
            <p class="games-eyebrow">Database checklist pribadi</p>
            <h1>Kelola Misi &amp; Event</h1>
            <p>Atur target lokalmu, tandai yang selesai, dan pisahkan dari timeline berita game.</p>
        </div>
        <a href="{{ route('games.index', $selectedGameKey ? ['game' => $selectedGameKey] : []) }}" class="games-back-link">
            <span aria-hidden="true">←</span> Kembali ke Game
        </a>
    </section>

    <section class="card games-local-manager games-crud-form-panel" id="game-local-form">
        <div class="games-local-manager-heading">
            <div>
                <p class="games-eyebrow">Tambah baru</p>
                <h2>Tambah misi atau event</h2>
                <p>Data tersimpan di akunmu dan muncul di checklist game terkait.</p>
            </div>
        </div>

        @if (session('status'))
            <p class="games-local-feedback" role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <p class="games-local-error" role="alert">Periksa kembali isian form di bawah ini.</p>
        @endif

        <form action="{{ route('games.activities.store') }}" method="POST" class="games-local-form games-crud-create-form">
            @csrf
            <label>
                Game
                <select name="game_key" id="activity-game-select" required>
                    @foreach ($allGames as $option)
                        @php
                            $optionApiUrl = $option['key'] === 'arknights'
                                ? ($arknightsApiUrl ?? '')
                                : ($option['activity_api_url'] ?? '');
                        @endphp
                        <option
                            value="{{ $option['key'] }}"
                            data-api-url="{{ $optionApiUrl }}"
                            @selected(old('game_key', $selectedGameKey ?? $allGames[0]['key']) === $option['key'])
                        >
                            {{ $option['name'] }}
                        </option>
                    @endforeach
                </select>
                @error('game_key') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label>
                Jenis
                <select name="type" id="activity-type-select" required>
                    <option value="event" @selected(old('type', 'event') === 'event')>Event</option>
                    <option value="mission" @selected(old('type') === 'mission')>Misi</option>
                </select>
                @error('type') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label class="games-local-form-wide">
                Ambil dari timeline/news <span>(opsional — otomatis mengisi form)</span>
                <select id="activity-news-picker" disabled>
                    <option value="">Memuat daftar event/misi...</option>
                </select>
                <span id="activity-news-status" style="font-size:11px;color:#64748b;font-weight:500;"></span>
            </label>
            <label class="games-local-form-wide">
                Nama misi/event
                <input type="text" name="title" id="activity-title-input" value="{{ old('title') }}" maxlength="255" required placeholder="Contoh: Selesaikan stage event 6 kali">
                @error('title') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label class="games-local-form-wide">
                Catatan <span>(opsional)</span>
                <textarea name="description" id="activity-description-input" rows="2" maxlength="2000" placeholder="Catatan atau target tambahan">{{ old('description') }}</textarea>
                @error('description') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label>
                Tenggat <span>(opsional)</span>
                <input type="datetime-local" name="due_at" id="activity-due-input" value="{{ old('due_at') }}">
                @error('due_at') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <button type="submit" class="games-local-submit">Simpan ke database</button>
        </form>
    </section>

    <section class="card games-local-manager games-crud-list-panel">
        <div class="games-crud-list-header">
            <div>
                <p class="games-eyebrow">Daftar tersimpan</p>
                <h2>Misi &amp; event lokal</h2>
                <p>
                    @if ($selectedGameKey && isset($gameOptions[$selectedGameKey]))
                        {{ $gameOptions[$selectedGameKey] }}
                    @else
                        Semua game
                    @endif
                </p>
            </div>
            <span class="games-crud-total" aria-label="{{ $activities->count() }} item">{{ $activities->count() }}</span>
        </div>

        <nav class="games-crud-filters" aria-label="Filter daftar berdasarkan game">
            <a
                href="{{ route('games.activities.index') }}"
                class="games-crud-filter {{ !$selectedGameKey ? 'is-active' : '' }}"
                @if (!$selectedGameKey) aria-current="page" @endif
            >
                Semua <span>{{ $counts->sum('total') }}</span>
            </a>
            @foreach ($allGames as $option)
                @php
                    $gameCount = (int) ($counts->get($option['key'])->total ?? 0);
                    $isActive = $selectedGameKey === $option['key'];
                @endphp
                <a
                    href="{{ route('games.activities.index', ['game' => $option['key']]) }}"
                    class="games-crud-filter {{ $isActive ? 'is-active' : '' }}"
                    style="--filter-accent: {{ $option['accent'] }}"
                    @if ($isActive) aria-current="page" @endif
                >
                    {{ $option['short_name'] }} <span>{{ $gameCount }}</span>
                </a>
            @endforeach
        </nav>

        @if ($activities->isNotEmpty())
            <div class="games-crud-items">
                @foreach ($activities as $localItem)
                    @php
                        $dueInput = $localItem->due_at
                            ? \Illuminate\Support\Carbon::parse($localItem->due_at)->format('Y-m-d\TH:i')
                            : '';
                    @endphp
                    <article class="games-local-item games-crud-item {{ $localItem->is_completed ? 'is-completed' : '' }}">
                        <form action="{{ route('games.activities.toggle', $localItem->id) }}" method="POST" class="games-local-toggle">
                            @csrf
                            @method('PATCH')
                            <label class="games-local-check-control" title="{{ $localItem->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}">
                                <input type="checkbox" @checked($localItem->is_completed) onchange="this.form.requestSubmit()" aria-label="{{ $localItem->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}: {{ $localItem->title }}">
                                <span aria-hidden="true"></span>
                            </label>
                        </form>

                        <div class="games-local-item-copy">
                            <div class="games-local-item-meta">
                                <span class="games-crud-game-badge">{{ $gameOptions[$localItem->game_key] ?? $localItem->game_key }}</span>
                                <span class="games-item-type games-item-type-{{ $localItem->type }}">{{ $localItem->type === 'event' ? 'Event' : 'Misi' }}</span>
                                @if ($localItem->due_at)
                                    <time datetime="{{ $localItem->due_at }}">{{ \Illuminate\Support\Carbon::parse($localItem->due_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</time>
                                @endif
                            </div>
                            <h3>{{ $localItem->title }}</h3>
                            @if ($localItem->description)
                                <p>{{ $localItem->description }}</p>
                            @endif
                            <details class="games-crud-edit">
                                <summary>Edit</summary>
                                <form action="{{ route('games.activities.update', $localItem->id) }}" method="POST" class="games-local-form games-crud-edit-form">
                                    @csrf
                                    @method('PUT')
                                    <label>
                                        Game
                                        <select name="game_key" required>
                                            @foreach ($allGames as $option)
                                                <option value="{{ $option['key'] }}" @selected($localItem->game_key === $option['key'])>{{ $option['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>
                                        Jenis
                                        <select name="type" required>
                                            <option value="event" @selected($localItem->type === 'event')>Event</option>
                                            <option value="mission" @selected($localItem->type === 'mission')>Misi</option>
                                        </select>
                                    </label>
                                    <label class="games-local-form-wide">
                                        Nama misi/event
                                        <input type="text" name="title" value="{{ $localItem->title }}" maxlength="255" required>
                                    </label>
                                    <label class="games-local-form-wide">
                                        Catatan <span>(opsional)</span>
                                        <textarea name="description" rows="2" maxlength="2000">{{ $localItem->description }}</textarea>
                                    </label>
                                    <label>
                                        Tenggat <span>(opsional)</span>
                                        <input type="datetime-local" name="due_at" value="{{ $dueInput }}">
                                    </label>
                                    <button type="submit" class="games-local-submit">Simpan perubahan</button>
                                </form>
                            </details>
                        </div>

                        <div class="games-crud-actions">
                            <form action="{{ route('games.activities.destroy', $localItem->id) }}" method="POST" onsubmit="return confirm('Hapus item lokal ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="games-crud-delete" aria-label="Hapus {{ $localItem->title }}" title="Hapus">Hapus</button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="games-crud-empty">
                <span class="games-crud-empty-icon" aria-hidden="true">✓</span>
                <h3>Belum ada misi atau event</h3>
                <p>Tambahkan target lewat form di atas. Daftar yang kamu buat akan muncul di sini.</p>
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const gameSelect = document.getElementById('activity-game-select');
    const picker = document.getElementById('activity-news-picker');
    const statusEl = document.getElementById('activity-news-status');
    const typeSelect = document.getElementById('activity-type-select');
    const titleInput = document.getElementById('activity-title-input');
    const descInput = document.getElementById('activity-description-input');
    const dueInput = document.getElementById('activity-due-input');
    if (!gameSelect || !picker) return;

    const CACHE_PREFIX = 'mydaily_news_picker_v1_';
    const CACHE_TTL_MS = 5 * 60 * 1000;
    const memoryItems = new Map();
    let currentItems = [];

    const readCache = key => {
        try {
            const raw = window.localStorage.getItem(CACHE_PREFIX + key);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || Date.now() > parsed.expiresAt) {
                window.localStorage.removeItem(CACHE_PREFIX + key);
                return null;
            }
            return parsed.data;
        } catch {
            return null;
        }
    };

    const writeCache = (key, data) => {
        try {
            window.localStorage.setItem(CACHE_PREFIX + key, JSON.stringify({
                expiresAt: Date.now() + CACHE_TTL_MS,
                data,
            }));
        } catch {}
    };

    const normalizeApiDate = value => {
        if (typeof value !== 'string' || !value.trim()) return null;
        const sourceDate = value.trim();
        const hasTimezone = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(sourceDate);
        const timestamp = Date.parse(hasTimezone ? sourceDate : `${sourceDate}+08:00`);
        return Number.isFinite(timestamp) ? new Date(timestamp).toISOString() : null;
    };

    const formatDueAtJakarta = isoString => {
        if (!isoString) return '';
        const date = new Date(isoString);
        if (!Number.isFinite(date.getTime())) return '';
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        }).formatToParts(date);
        const map = Object.fromEntries(parts.map(p => [p.type, p.value]));
        const hour = map.hour === '24' ? '00' : map.hour;
        return `${map.year}-${map.month}-${map.day}T${hour}:${map.minute}`;
    };

    const formatShortDate = isoString => {
        if (!isoString) return '';
        const date = new Date(isoString);
        if (!Number.isFinite(date.getTime())) return '';
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            day: '2-digit',
            month: 'short',
        }).format(date);
    };

    const localizeSilverPalaceActivity = activity => {
        const translations = [
            [/开幕签到/, 'Login Pembukaan (Opening Sign In)'],
            [/短途旅行指南/, 'Panduan Perjalanan Singkat (Handbook to Short Jaunts)'],
            [/日常筹措/, 'Persediaan Harian (Daily Procurement)'],
            [/头脑风暴.*第一期/, 'Brainstorm: Fase 1'],
            [/头脑风暴.*第二期/, 'Brainstorm: Fase 2'],
            [/头脑风暴.*认知清扫/, 'Brainstorm: Pembersihan Kognitif'],
            [/血色圣像.*枝头的玫瑰/, 'The Rose Upon the Rood of Blood (Banner Red Rose)'],
        ];
        const originalTitle = String(activity.title || activity.name || '');
        const matchedTitle = translations.find(([pattern]) => pattern.test(originalTitle));
        const title = matchedTitle?.[1] || (/[\u3400-\u9fff]/.test(originalTitle) ? 'Aktivitas Silver Palace' : originalTitle);
        const description = activity.is_gacha
            ? 'Jadwal banner Silver Palace. Buka game untuk melihat detail dan karakter rate-up.'
            : 'Jadwal aktivitas Silver Palace. Buka game untuk melihat detail dan hadiah.';
        return { title, description };
    };

    const parseItems = (gameKey, data) => {
        if (gameKey === 'arknights') {
            return (Array.isArray(data?.items) ? data.items : []).map(item => ({
                type: item.type === 'mission' ? 'mission' : 'event',
                title: String(item.title || '').trim(),
                description: String(item.description || '').trim(),
                ends_at: normalizeApiDate(item.ends_at || item.endTime || item.end_time),
            })).filter(i => i.title);
        }

        const payload = data && typeof data === 'object' && 'data' in data ? data.data : data;
        const rawList = Array.isArray(payload)
            ? payload
            : Array.isArray(payload?.activities)
                ? payload.activities
                : Array.isArray(payload?.events)
                    ? payload.events
                    : Array.isArray(payload?.items)
                        ? payload.items
                        : [];

        return rawList
            .map(activity => {
                const localized = gameKey === 'silver-palace' ? localizeSilverPalaceActivity(activity) : null;
                const title = String(localized?.title || activity.name || activity.title || '').trim();
                const kind = typeof (activity.kind || activity.type || activity.category) === 'string'
                    ? (activity.kind || activity.type || activity.category).trim()
                    : '';
                const rawDesc = localized?.description || (typeof activity.description === 'string'
                    ? activity.description.trim()
                    : typeof activity.content === 'string'
                        ? activity.content.trim()
                        : '');
                const description = [kind, rawDesc].filter(Boolean).join(' · ');
                const endsAt = normalizeApiDate(activity.endTime || activity.end_time || activity.ends_at);
                if (!title || activity.is_livestream) return null;
                if (endsAt && Date.parse(endsAt) < Date.now()) return null;
                return {
                    type: /mission|daily task/i.test(kind) ? 'mission' : 'event',
                    title,
                    description,
                    ends_at: endsAt,
                };
            })
            .filter(Boolean);
    };

    const renderOptions = items => {
        currentItems = items;
        picker.replaceChildren();
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = items.length
            ? '— Pilih dari berita/timeline (atau ketik manual) —'
            : 'Tidak ada event/misi aktif dari API';
        picker.append(placeholder);

        items.forEach((item, index) => {
            const option = document.createElement('option');
            option.value = String(index);
            const tag = item.type === 'mission' ? '[Misi]' : '[Event]';
            const endLabel = item.ends_at ? ` · s/d ${formatShortDate(item.ends_at)}` : '';
            option.textContent = `${tag} ${item.title}${endLabel}`;
            picker.append(option);
        });
        picker.disabled = items.length === 0;
    };

    const loadNewsForSelectedGame = async () => {
        const selectedOption = gameSelect.selectedOptions[0];
        const gameKey = gameSelect.value;
        const apiUrl = selectedOption?.dataset.apiUrl || '';

        if (!apiUrl) {
            renderOptions([]);
            if (statusEl) statusEl.textContent = 'API untuk game ini belum dikonfigurasi; silakan isi manual.';
            return;
        }

        if (memoryItems.has(gameKey)) {
            const items = memoryItems.get(gameKey);
            renderOptions(items);
            if (statusEl) statusEl.textContent = `${items.length} event/misi siap dipilih.`;
            return;
        }

        const cached = readCache(gameKey);
        if (cached) {
            memoryItems.set(gameKey, cached);
            renderOptions(cached);
            if (statusEl) statusEl.textContent = `${cached.length} event/misi siap dipilih.`;
            return;
        }

        picker.disabled = true;
        picker.replaceChildren();
        const loadingOpt = document.createElement('option');
        loadingOpt.value = '';
        loadingOpt.textContent = 'Memuat daftar event/misi...';
        picker.append(loadingOpt);
        if (statusEl) statusEl.textContent = '';

        try {
            const response = await fetch(apiUrl, {
                method: 'GET',
                mode: 'cors',
                credentials: gameKey === 'silver-palace' ? 'same-origin' : 'omit',
                cache: 'default',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            const items = parseItems(gameKey, data);
            memoryItems.set(gameKey, items);
            writeCache(gameKey, items);
            if (gameSelect.value === gameKey) {
                renderOptions(items);
                if (statusEl) statusEl.textContent = items.length
                    ? `${items.length} event/misi aktif siap dipilih.`
                    : 'Tidak ada event/misi aktif; silakan isi manual.';
            }
        } catch (error) {
            console.warn('Gagal memuat daftar news untuk picker:', gameKey, error);
            if (gameSelect.value === gameKey) {
                renderOptions([]);
                if (statusEl) statusEl.textContent = 'Gagal memuat news dari API; Anda tetap bisa mengisi manual.';
            }
        }
    };

    picker.addEventListener('change', () => {
        if (picker.value === '') return;
        const item = currentItems[Number(picker.value)];
        if (!item) return;
        if (typeSelect) typeSelect.value = item.type === 'mission' ? 'mission' : 'event';
        if (titleInput) titleInput.value = item.title;
        if (descInput) descInput.value = item.description || '';
        if (dueInput) dueInput.value = formatDueAtJakarta(item.ends_at);
        if (statusEl) statusEl.textContent = 'Form diisi otomatis dari news — silakan ubah jika perlu lalu klik Simpan.';
    });

    gameSelect.addEventListener('change', () => {
        void loadNewsForSelectedGame();
    });

    void loadNewsForSelectedGame();
})();
</script>
@endpush
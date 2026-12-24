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
                            data-covers-api-url="{{ $option['covers_api_url'] ?? '' }}"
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
            <label class="games-local-form-wide">
                Foto event <span>(diambil otomatis dari berita jika tersedia; bisa diganti dengan URL gambar HTTPS)</span>
                <input type="url" name="image_url" id="activity-image-input" value="{{ old('image_url') }}" maxlength="2048" placeholder="https://...">
                @error('image_url') <span class="games-local-error">{{ $message }}</span> @enderror
                <img id="activity-image-preview" class="games-crud-image-preview" alt="Pratinjau foto event" referrerpolicy="no-referrer" @if (!old('image_url')) hidden @else src="{{ old('image_url') }}" @endif>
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
            <div class="games-crud-header-actions">
                <button type="button" class="games-blur-toggle" id="activities-blur-toggle" aria-pressed="false" title="Aktifkan atau nonaktifkan blur gambar">
                    Blur gambar: <span data-blur-state>Off</span>
                </button>
                <span class="games-crud-total" aria-label="{{ $activities->count() }} item">{{ $activities->count() }}</span>
            </div>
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
                            @if (!empty($localItem->image_url))
                                <div class="games-crud-image-wrap" data-image-wrap>
                                    <img class="games-crud-item-image" src="{{ $localItem->image_url }}" alt="Foto {{ $localItem->title }}" loading="lazy" referrerpolicy="no-referrer">
                                    <button type="button" class="games-crud-image-reveal" data-image-reveal aria-label="Tampilkan atau blurkan gambar {{ $localItem->title }}">Lihat gambar</button>
                                </div>
                            @endif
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
                                    <label class="games-local-form-wide">
                                        URL foto event <span>(opsional, HTTPS)</span>
                                        <input type="url" name="image_url" value="{{ $localItem->image_url }}" maxlength="2048" placeholder="https://...">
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
    const imageInput = document.getElementById('activity-image-input');
    const imagePreview = document.getElementById('activity-image-preview');
    const dueInput = document.getElementById('activity-due-input');
    if (!gameSelect || !picker) return;

    const CACHE_PREFIX = 'mydaily_news_picker_v2_';
    const WIKI_CACHE_PREFIX = 'mydaily_games_v1_';
    const CACHE_TTL_MS = 5 * 60 * 1000;
    const WIKI_CACHE_TTL_MS = 30 * 60 * 1000;
    const memoryItems = new Map();
    let currentItems = [];

    const readJsonCache = (prefix, key) => {
        try {
            const raw = window.localStorage.getItem(prefix + key);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || Date.now() > parsed.expiresAt) {
                window.localStorage.removeItem(prefix + key);
                return null;
            }
            return parsed.data;
        } catch {
            return null;
        }
    };

    const writeJsonCache = (prefix, key, data, ttlMs) => {
        try {
            window.localStorage.setItem(prefix + key, JSON.stringify({
                expiresAt: Date.now() + ttlMs,
                data,
            }));
        } catch {}
    };

    const readCache = key => readJsonCache(CACHE_PREFIX, key);
    const writeCache = (key, data) => writeJsonCache(CACHE_PREFIX, key, data, CACHE_TTL_MS);

    const fetchWikiJson = async (apiUrl, paramsObj, ttlMs = WIKI_CACHE_TTL_MS) => {
        const params = new URLSearchParams({ format: 'json', origin: '*', ...paramsObj });
        const fullUrl = `${apiUrl}?${params}`;
        const cached = readJsonCache(WIKI_CACHE_PREFIX, fullUrl);
        if (cached) return cached;
        const response = await fetch(fullUrl, {
            method: 'GET',
            mode: 'cors',
            credentials: 'omit',
            cache: 'default',
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const data = await response.json();
        writeJsonCache(WIKI_CACHE_PREFIX, fullUrl, data, ttlMs);
        return data;
    };

    const normalizeApiDate = value => {
        if (typeof value !== 'string' || !value.trim()) return null;
        const sourceDate = value.trim();
        const hasTimezone = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(sourceDate);
        const timestamp = Date.parse(hasTimezone ? sourceDate : `${sourceDate}+08:00`);
        return Number.isFinite(timestamp) ? new Date(timestamp).toISOString() : null;
    };

    const normalizeText = value => String(value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

    const normalizeFileName = name => String(name || '')
        .replace(/^(?:file|image):/i, '')
        .replace(/_/g, ' ')
        .trim()
        .toLowerCase();

    const pickHttpsUrl = url => (typeof url === 'string' && url.startsWith('https://') ? url : '');

    const resolveWikiFiles = async (apiUrl, fileNames) => {
        const unique = [...new Set(fileNames.map(n => String(n || '').replace(/^(?:file|image):/i, '').trim()).filter(Boolean))];
        if (!unique.length) return new Map();
        const fileData = await fetchWikiJson(apiUrl, {
            action: 'query',
            prop: 'imageinfo',
            iiprop: 'url',
            iiurlwidth: '600',
            titles: unique.slice(0, 50).map(n => `File:${n}`).join('|'),
        });
        return new Map(Object.values(fileData.query?.pages || {}).map(page => [
            normalizeFileName(page.title),
            pickHttpsUrl(page.imageinfo?.[0]?.thumburl || page.imageinfo?.[0]?.url),
        ]));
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

    const loadArknightsNewsImages = async (items, apiUrl) => {
        if (!apiUrl || !items.length) return items;
        try {
            const cargoData = await fetchWikiJson(apiUrl, {
                action: 'cargoquery',
                tables: 'EventServerDetails',
                fields: 'event,server,image,startTime,endTime',
                where: "server='Global'",
                limit: '500',
            });
            const covers = (Array.isArray(cargoData.cargoquery) ? cargoData.cargoquery : [])
                .map(row => row.title || {})
                .map(entry => ({
                    name: String(entry.event || '').trim(),
                    image: String(entry.image || '').replace(/^(?:file|image):/i, '').trim(),
                    start: Date.parse(normalizeApiDate(entry.startTime || entry.start_time) || ''),
                    end: Date.parse(normalizeApiDate(entry.endTime || entry.end_time) || ''),
                }))
                .filter(entry => entry.name && entry.image && Number.isFinite(entry.end));
            const ignored = new Set(['new', 'story', 'collection', 'side', 'event', 'rerun', 'season', 'battleplan', 'open', 'the']);
            const maxDistanceMs = 36 * 60 * 60 * 1000;
            const matches = items.map(item => {
                if (item.image || item.type === 'mission') return null;
                const title = normalizeText(item.title);
                const start = Date.parse(item.starts_at || '');
                const end = Date.parse(item.ends_at || '');
                if (!Number.isFinite(end)) return null;
                const best = covers.map(cover => {
                    const words = normalizeText(cover.name).split(/[^a-z0-9]+/).filter(w => w.length > 2 && !ignored.has(w));
                    return {
                        ...cover,
                        score: words.filter(w => title.includes(w)).length,
                        distance: Math.abs(end - cover.end),
                        startDistance: Number.isFinite(start) && Number.isFinite(cover.start) ? Math.abs(start - cover.start) : 0,
                    };
                }).filter(c => c.score > 0 && c.distance <= maxDistanceMs && c.startDistance <= maxDistanceMs)
                    .sort((a, b) => b.score - a.score || a.distance - b.distance)[0];
                return best ? { item, image: best.image } : null;
            }).filter(Boolean);
            if (!matches.length) return items;

            const urls = await resolveWikiFiles(apiUrl, matches.map(m => m.image));
            matches.forEach(match => {
                const url = urls.get(normalizeFileName(match.image));
                if (url) match.item.image = url;
            });
        } catch (error) {
            console.info('Foto event Arknights tidak tersedia di pemilih aktivitas.', error);
        }
        return items;
    };

    const cleanEndfieldTitle = rawTitle => String(rawTitle || '')
        .replace(/^\[[^\]]+\]\s*/g, '')
        .replace(/\((?:event|banner|rerun|phase\s*\d+|v?\d+\.\d+)\)/gi, '')
        .replace(/\b(?:narrative|operator|trial|limited|time|sign[\s-]?in|chartered|headhunting|re-?factor)\b/gi, '')
        .replace(/[:\-–—]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    const loadEndfieldNewsImages = async (items, apiUrl) => {
        if (!apiUrl || !items.length) return items;
        try {
            const [eventsData, bannersData] = await Promise.all([
                fetchWikiJson(apiUrl, {
                    action: 'cargoquery',
                    tables: 'Events',
                    fields: 'Event,Type,Image,AsiaStartTime,AsiaEndTime,AmeuStartTime,AmeuEndTime',
                    limit: '500',
                }),
                fetchWikiJson(apiUrl, {
                    action: 'cargoquery',
                    tables: 'Banners',
                    fields: 'Banner,Image,AsiaStartTime,AsiaEndTime,AmeuStartTime,AmeuEndTime',
                    limit: '500',
                }),
            ]);
            const toEntry = (row, nameField) => {
                const entry = row?.title || {};
                const name = String(entry[nameField] || '').trim();
                const image = String(entry.Image || '').replace(/^(?:file|image):/i, '').trim();
                if (!name || !image) return null;
                const pairs = [
                    { start: Date.parse(normalizeApiDate(entry.AsiaStartTime) || ''), end: Date.parse(normalizeApiDate(entry.AsiaEndTime) || '') },
                    { start: Date.parse(normalizeApiDate(entry.AmeuStartTime) || ''), end: Date.parse(normalizeApiDate(entry.AmeuEndTime) || '') },
                ].filter(p => Number.isFinite(p.end));
                return { name, normalizedName: normalizeText(name), image, pairs };
            };
            const covers = [
                ...(Array.isArray(eventsData?.cargoquery) ? eventsData.cargoquery : []).map(r => toEntry(r, 'Event')),
                ...(Array.isArray(bannersData?.cargoquery) ? bannersData.cargoquery : []).map(r => toEntry(r, 'Banner')),
            ].filter(Boolean);
            const ignored = new Set(['new', 'event', 'banner', 'rerun', 'season', 'phase', 'version', 'update', 'limited', 'time', 'sign', 'in', 'narrative', 'operator', 'trial', 'headhunting', 'chartered', 're', 'factor', 'the', 'and', 'for', 'of', 'is']);
            const maxDistanceMs = 36 * 60 * 60 * 1000;
            const matches = items.map(item => {
                if (item.image || item.type === 'mission') return null;
                const rawTitle = normalizeText(item.title);
                const cleaned = normalizeText(cleanEndfieldTitle(item.title));
                const end = Date.parse(item.ends_at || '');
                const start = Date.parse(item.starts_at || '');
                const best = covers.map(cover => {
                    const words = cover.normalizedName.split(/[^a-z0-9]+/).filter(w => w.length > 2 && !ignored.has(w));
                    const exactHit = cleaned && cover.normalizedName && (cover.normalizedName.includes(cleaned) || cleaned.includes(cover.normalizedName));
                    const score = (exactHit ? 10 : 0) + words.filter(w => rawTitle.includes(w) || cleaned.includes(w)).length;
                    const bestDistance = Number.isFinite(end)
                        ? Math.min(...cover.pairs.map(p => Math.abs(end - p.end)), Infinity)
                        : Infinity;
                    const startOk = !Number.isFinite(start) || cover.pairs.some(p => !Number.isFinite(p.start) || Math.abs(start - p.start) <= maxDistanceMs);
                    return { ...cover, score, bestDistance, startOk };
                }).filter(c => c.score > 0 && (c.bestDistance <= maxDistanceMs || c.score >= 10) && c.startOk)
                    .sort((a, b) => b.score - a.score || a.bestDistance - b.bestDistance)[0];
                return best ? { item, image: best.image } : null;
            }).filter(Boolean);
            if (!matches.length) return items;

            const urls = await resolveWikiFiles(apiUrl, matches.map(m => m.image));
            matches.forEach(match => {
                const url = urls.get(normalizeFileName(match.image));
                if (url) match.item.image = url;
            });
        } catch (error) {
            console.info('Foto event Endfield tidak tersedia di pemilih aktivitas.', error);
        }
        return items;
    };

    const cleanStarRailTitle = rawTitle => String(rawTitle || '')
        .replace(/["'“”‘’]/g, '')
        .replace(/\((?:event|warp|rerun|phase\s*\d+|v?\d+\.\d+)\)/gi, '')
        .replace(/\b(?:version|ver\.?)\s*\d+\.\d+\b/gi, '')
        .replace(/\b(?:character event warp|light cone event warp|collaboration warp|event warp|double drops|planar fissure|realm of the strange|garden of plenty)\b/gi, '')
        .replace(/[:\-–—]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    const cleanSilverPalaceTitle = rawTitle => {
        const source = String(rawTitle || '').trim();
        const parenMatch = source.match(/\(([^)]+)\)/);
        if (parenMatch) {
            const inside = parenMatch[1].replace(/^banner\s+/i, '').trim();
            const before = source.replace(/\([^)]*\)/g, '').trim();
            if (inside.length >= 4 && !/^fase\s*\d+$/i.test(inside) && /^[a-z0-9\s:'\-]+$/i.test(inside)) {
                return /^banner\s+/i.test(parenMatch[1].trim()) && before.length >= 4 ? before : inside;
            }
            return before;
        }
        return source
            .replace(/[:\-–—]\s*(?:fase|phase)\s*\d+/gi, '')
            .replace(/\b(?:aktivitas|event|banner)\b/gi, '')
            .replace(/\s+/g, ' ')
            .trim();
    };

    const pickBestFandomImage = (imageTitles = [], query = '') => {
        const ignored = /(?:icon|logo|badge|button|arrow|avatar|sticker|emoji|currency|stellar[\s_]jade|credit|pass|tooltip|frame|border|rank|element|path|star|rating|\.svg$)/i;
        const preferred = /(?:event|warp|banner|splash|key[\s_-]?art|promo|poster|notice|cover|header)/i;
        const words = query.toLowerCase().split(/[^a-z0-9]+/).filter(w => w.length > 2);
        const candidates = imageTitles
            .map(name => String(name || '').trim())
            .filter(name => /^File:/i.test(name) && /\.(?:png|jpe?g|webp)$/i.test(name) && !ignored.test(name));
        if (!candidates.length) return null;
        return candidates
            .map(name => {
                const lower = name.toLowerCase();
                const wordHits = words.filter(w => lower.includes(w)).length;
                const bonus = preferred.test(lower) ? 10 : 0;
                return { name, score: bonus + wordHits * 3 };
            })
            .sort((a, b) => b.score - a.score)[0].name;
    };

    const loadFandomNewsImages = async (gameKey, items, apiUrl) => {
        if (!apiUrl || !items.length) return items;
        const targets = items.filter(item => !item.image && item.type !== 'mission');
        if (!targets.length) return items;
        try {
            const matchedPages = await Promise.all(targets.map(async item => {
                const query = gameKey === 'silver-palace'
                    ? cleanSilverPalaceTitle(item.title)
                    : cleanStarRailTitle(item.title);
                if (!query) return null;
                try {
                    const data = await fetchWikiJson(apiUrl, {
                        action: 'query',
                        list: 'search',
                        srsearch: query,
                        srlimit: '5',
                    });
                    const results = Array.isArray(data?.query?.search) ? data.query.search : [];
                    const pattern = gameKey === 'silver-palace' ? /event|banner|revelation|sign/i : /event|warp/i;
                    const best = results.find(r => pattern.test(r.title)) || results[0];
                    return best ? { item, query, pageTitle: best.title } : null;
                } catch {
                    return null;
                }
            }));
            const validMatches = matchedPages.filter(Boolean);
            if (!validMatches.length) return items;

            const uniqueTitles = [...new Set(validMatches.map(m => m.pageTitle))];
            const pageData = await fetchWikiJson(apiUrl, {
                action: 'query',
                prop: 'pageimages|images',
                piprop: 'thumbnail',
                pithumbsize: '480',
                imlimit: '50',
                redirects: '1',
                titles: uniqueTitles.slice(0, 50).join('|'),
            });
            const redirects = new Map((pageData?.query?.redirects || []).map(r => [normalizeFileName(r.from), normalizeFileName(r.to)]));
            const pagesByTitle = new Map();
            Object.values(pageData?.query?.pages || {}).forEach(page => {
                pagesByTitle.set(normalizeFileName(page.title), page);
            });

            const fallbackFiles = [];
            validMatches.forEach(match => {
                const key = normalizeFileName(match.pageTitle);
                const resolvedKey = redirects.get(key) || key;
                const page = pagesByTitle.get(resolvedKey) || pagesByTitle.get(key);
                const thumb = pickHttpsUrl(page?.thumbnail?.source);
                if (thumb) {
                    match.item.image = thumb;
                    return;
                }
                const picked = pickBestFandomImage((page?.images || []).map(img => img.title), match.query);
                if (picked) fallbackFiles.push({ item: match.item, fileTitle: picked });
            });

            if (fallbackFiles.length) {
                const urls = await resolveWikiFiles(apiUrl, fallbackFiles.map(f => f.fileTitle));
                fallbackFiles.forEach(f => {
                    const url = urls.get(normalizeFileName(f.fileTitle));
                    if (url) f.item.image = url;
                });
            }
        } catch (error) {
            console.info('Foto event Fandom tidak tersedia di pemilih aktivitas.', gameKey, error);
        }
        return items;
    };

    const loadWikiImagesForGame = async (gameKey, items, coversApiUrl) => {
        if (!coversApiUrl || !items.length) return items;
        if (gameKey === 'arknights') return loadArknightsNewsImages(items, coversApiUrl);
        if (gameKey === 'endfield') return loadEndfieldNewsImages(items, coversApiUrl);
        if (gameKey === 'starrail' || gameKey === 'silver-palace') {
            return loadFandomNewsImages(gameKey, items, coversApiUrl);
        }
        return items;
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
                image: pickHttpsUrl(item.image || item.cover || item.banner || item.image_url || item.imageUrl),
                starts_at: normalizeApiDate(item.starts_at || item.startTime || item.start_time),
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
                const startsAt = normalizeApiDate(activity.startTime || activity.start_time || activity.starts_at);
                const endsAt = normalizeApiDate(activity.endTime || activity.end_time || activity.ends_at);
                const image = pickHttpsUrl(activity.image || activity.cover || activity.banner || activity.image_url || activity.imageUrl);
                if (!title || activity.is_livestream) return null;
                if (endsAt && Date.parse(endsAt) < Date.now()) return null;
                return {
                    type: /mission|daily task/i.test(kind) ? 'mission' : 'event',
                    title,
                    description,
                    image,
                    starts_at: startsAt,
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
            const photoLabel = item.image ? ' [Foto]' : '';
            option.textContent = `${tag} ${item.title}${endLabel}${photoLabel}`;
            picker.append(option);
        });
        picker.disabled = items.length === 0;
    };

    const loadNewsForSelectedGame = async () => {
        const selectedOption = gameSelect.selectedOptions[0];
        const gameKey = gameSelect.value;
        const apiUrl = selectedOption?.dataset.apiUrl || '';
        const coversApiUrl = selectedOption?.dataset.coversApiUrl || '';

        if (!apiUrl) {
            renderOptions([]);
            if (statusEl) statusEl.textContent = 'API untuk game ini belum dikonfigurasi; silakan isi manual.';
            return;
        }

        if (memoryItems.has(gameKey)) {
            const items = memoryItems.get(gameKey);
            renderOptions(items);
            const withPhoto = items.filter(i => i.image).length;
            if (statusEl) statusEl.textContent = `${items.length} event/misi siap dipilih (${withPhoto} ada foto).`;
            return;
        }

        const cached = readCache(gameKey);
        if (cached) {
            memoryItems.set(gameKey, cached);
            renderOptions(cached);
            const withPhoto = cached.filter(i => i.image).length;
            if (statusEl) statusEl.textContent = `${cached.length} event/misi siap dipilih (${withPhoto} ada foto).`;
            return;
        }

        picker.disabled = true;
        picker.replaceChildren();
        const loadingOpt = document.createElement('option');
        loadingOpt.value = '';
        loadingOpt.textContent = 'Memuat daftar event/misi & foto...';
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
            let items = parseItems(gameKey, data);
            items = await loadWikiImagesForGame(gameKey, items, coversApiUrl);
            memoryItems.set(gameKey, items);
            writeCache(gameKey, items);
            if (gameSelect.value === gameKey) {
                renderOptions(items);
                const withPhoto = items.filter(i => i.image).length;
                if (statusEl) statusEl.textContent = items.length
                    ? `${items.length} event/misi aktif siap dipilih (${withPhoto} ada foto).`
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
        if (imageInput) {
            imageInput.value = item.image || '';
            imageInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (dueInput) dueInput.value = formatDueAtJakarta(item.ends_at);
        if (statusEl) {
            statusEl.textContent = item.image
                ? 'Form & foto event diisi otomatis dari news — silakan ubah jika perlu lalu klik Simpan.'
                : 'Form diisi otomatis, tapi foto belum ditemukan untuk item ini (bisa tempel URL HTTPS manual).';
        }
    });

    if (imageInput && imagePreview) {
        const syncImagePreview = () => {
            const value = imageInput.value.trim();
            if (value && value.startsWith('https://')) {
                imagePreview.src = value;
                imagePreview.hidden = false;
            } else {
                imagePreview.hidden = true;
                imagePreview.removeAttribute('src');
            }
        };
        imageInput.addEventListener('input', syncImagePreview);
        imagePreview.addEventListener('error', () => { imagePreview.hidden = true; });
        syncImagePreview();
    }

    gameSelect.addEventListener('change', () => {
        void loadNewsForSelectedGame();
    });

    void loadNewsForSelectedGame();
})();

(() => {
    const page = document.querySelector('.games-activities-page');
    const toggleBtn = document.getElementById('activities-blur-toggle');
    if (!page || !toggleBtn) return;

    const BLUR_KEY = 'mydaily_activities_blur_images';
    const stateLabel = toggleBtn.querySelector('[data-blur-state]');

    const applyBlurState = enabled => {
        page.classList.toggle('is-images-blurred', enabled);
        toggleBtn.classList.toggle('is-active', enabled);
        toggleBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        if (stateLabel) stateLabel.textContent = enabled ? 'On' : 'Off';
        if (!enabled) {
            page.querySelectorAll('[data-image-wrap].is-revealed').forEach(el => {
                el.classList.remove('is-revealed');
                const btn = el.querySelector('[data-image-reveal]');
                if (btn) btn.textContent = 'Lihat gambar';
            });
        }
    };

    let isBlurred = false;
    try {
        isBlurred = window.localStorage.getItem(BLUR_KEY) === '1';
    } catch {}
    applyBlurState(isBlurred);

    toggleBtn.addEventListener('click', () => {
        isBlurred = !isBlurred;
        try {
            window.localStorage.setItem(BLUR_KEY, isBlurred ? '1' : '0');
        } catch {}
        applyBlurState(isBlurred);
    });

    page.addEventListener('click', event => {
        if (!isBlurred) return;
        const wrap = event.target.closest('[data-image-wrap]');
        if (!wrap) return;
        const isRevealed = wrap.classList.toggle('is-revealed');
        const btn = wrap.querySelector('[data-image-reveal]');
        if (btn) btn.textContent = isRevealed ? 'Blurkan' : 'Lihat gambar';
    });
})();
</script>
@endpush
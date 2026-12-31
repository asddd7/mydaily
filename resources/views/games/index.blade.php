@extends('layouts.app')

@section('title', 'Game - MyDaily')

@push('styles')
    @vite('resources/css/games.css')
@endpush

@section('content')
<div class="games-page" data-csrf-token="{{ csrf_token() }}" data-game-store-url="{{ route('games.activities.store') }}">
    <section class="card games-heading">
        <div>
            <p class="games-eyebrow">Jadwal aktivitas game</p>
            <h1>Game</h1>
            <p>Pantau event dan misi yang sedang berjalan dari satu halaman.</p>
        </div>
        <a
            href="{{ route('games.activities.index', $selectedGameKey ? ['game' => $selectedGameKey] : []) }}"
            class="games-manage-link"
        >
            <span>Kelola misi/event lokal</span>
            <span aria-hidden="true">&rarr;</span>
        </a>
    </section>

    <div class="games-grid">
        @foreach ($games as $game)
                <article
                    class="card games-card"
                    data-game-card="{{ $game['key'] }}"
                    @if ($game['key'] === 'arknights') data-game-api-url="{{ $arknightsApiUrl }}" @endif
                    @if ($game['key'] === 'arknights')
                        data-game-covers-api-url="https://arknights.wiki.gg/api.php"
                    @elseif (!empty($game['covers_api_url']))
                        data-game-covers-api-url="{{ $game['covers_api_url'] }}"
                    @endif
                    @if (!empty($game['activity_api_url'])) data-game-activity-api-url="{{ $game['activity_api_url'] }}" @endif
                    data-game-name="{{ $game['name'] }}"
                    data-game-saved-titles="{{ json_encode($game['local_items']->pluck('title')->values()->all()) }}"
                    style="--game-accent: {{ $game['accent'] }}"
                >
                <header class="games-card-header">
                    <span class="games-card-logo" data-game-logo aria-hidden="true">{{ $game['short_name'] }}</span>
                    <div>
                        <h2>{{ $game['name'] }}</h2>
                        <p>{{ $game['description'] }}</p>
                    </div>
                </header>

                <div class="games-api-status" data-game-api-status @if ($game['key'] !== 'arknights' && empty($game['activity_api_url'])) hidden @endif>
                    <span class="games-api-status-message" data-game-api-status-message>
                        @if ($arknightsApiUrl)
                            @if ($game['key'] === 'arknights') Mengambil event Arknights... @else Mengambil aktivitas dari API... @endif
                        @else
                            @if ($game['key'] === 'arknights') Worker belum dikonfigurasi; data contoh ditampilkan. @else Mengambil aktivitas dari API... @endif
                        @endif
                    </span>
                    @if ($game['key'] === 'arknights' || !empty($game['activity_api_url']))
                        <span class="games-source-badge" data-game-source-badge>
                            {{ $game['key'] === 'arknights' ? 'Menunggu API' : 'API komunitas' }}
                        </span>
                    @endif
                </div>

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

                <section class="games-local-list" id="local-activities-{{ $game['key'] }}">
                    <div class="games-local-list-heading">
                        <div>
                            <h3>Misi/event lokal</h3>
                            <p>Checklist pribadi untuk {{ $game['name'] }}</p>
                        </div>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <a href="{{ route('games.activities.index', ['game' => $game['key']]) }}" style="font-size:.82rem;font-weight:600;color:var(--game-accent);text-decoration:none;">Kelola</a>
                            <span>{{ $game['local_items']->count() }}</span>
                        </div>
                    </div>
                    @if ($game['local_items']->isNotEmpty())
                        <div class="games-local-items">
                            @foreach ($game['local_items'] as $localItem)
                                <article class="games-local-item {{ $localItem->is_completed ? 'is-completed' : '' }}">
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
                                            <span class="games-item-type games-item-type-{{ $localItem->type }}">{{ $localItem->type === 'event' ? 'Event' : 'Misi' }}</span>
                                            @if ($localItem->due_at)
                                                <time datetime="{{ $localItem->due_at }}">{{ \Illuminate\Support\Carbon::parse($localItem->due_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</time>
                                            @endif
                                        </div>
                                        <h4>{{ $localItem->title }}</h4>
                                        @if (!empty($localItem->image_url))
                                            <img class="games-local-item-image" src="{{ $localItem->image_url }}" alt="Foto {{ $localItem->title }}" loading="lazy" referrerpolicy="no-referrer">
                                        @endif
                                        @if ($localItem->description)
                                            <p>{{ $localItem->description }}</p>
                                        @endif
                                    </div>
                                    <form action="{{ route('games.activities.destroy', $localItem->id) }}" method="POST" class="games-local-delete" onsubmit="return confirm('Hapus item lokal ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" aria-label="Hapus {{ $localItem->title }}" title="Hapus">&times;</button>
                                    </form>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <p class="games-local-empty">Belum ada misi atau event lokal untuk game ini. <a href="{{ route('games.activities.index', ['game' => $game['key']]) }}">Tambah di halaman kelola misi/event</a>.</p>
                    @endif
                </section>
            </article>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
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

    const CACHE_PREFIX = 'mydaily_games_v1_';
    const WIKI_CACHE_TTL_MS = 30 * 60 * 1000;

    const getCachedJson = key => {
        try {
            const raw = window.localStorage.getItem(CACHE_PREFIX + key);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object' || Date.now() > parsed.expiresAt) {
                window.localStorage.removeItem(CACHE_PREFIX + key);
                return null;
            }
            return parsed.data;
        } catch {
            return null;
        }
    };

    const setCachedJson = (key, data, ttlMs = WIKI_CACHE_TTL_MS) => {
        try {
            window.localStorage.setItem(CACHE_PREFIX + key, JSON.stringify({
                expiresAt: Date.now() + ttlMs,
                data,
            }));
        } catch {
            // Abaikan jika storage penuh atau mode privat
        }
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

    const normalizeApiDate = value => {
        if (typeof value !== 'string' || !value.trim()) return null;
        const sourceDate = value.trim();
        const hasTimezone = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(sourceDate);
        const timestamp = Date.parse(hasTimezone ? sourceDate : `${sourceDate}+08:00`);
        return Number.isFinite(timestamp) ? new Date(timestamp).toISOString() : null;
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

    const pageRoot = document.querySelector('.games-page');
    const csrfToken = pageRoot?.dataset.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const storeActivityUrl = pageRoot?.dataset.gameStoreUrl || '';

    const normalizeSavedTitle = value => String(value || '').trim().toLowerCase();

    const getSavedTitleSet = card => {
        if (!card) return new Set();
        if (!card._savedTitleSet) {
            try {
                const parsed = JSON.parse(card.dataset.gameSavedTitles || '[]');
                card._savedTitleSet = new Set(Array.isArray(parsed) ? parsed.map(normalizeSavedTitle) : []);
            } catch {
                card._savedTitleSet = new Set();
            }
        }
        return card._savedTitleSet;
    };

    const formatDueAtInputJakarta = isoString => {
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

    const appendLocalActivityRow = (card, savedItem) => {
        if (!card || !savedItem) return;
        const localSection = card.querySelector('.games-local-list');
        if (!localSection) return;

        localSection.querySelector('.games-local-empty')?.remove();

        let list = localSection.querySelector('.games-local-items');
        if (!list) {
            list = document.createElement('div');
            list.className = 'games-local-items';
            localSection.append(list);
        }

        if (list.querySelector(`[data-local-activity-id="${savedItem.id}"]`)) return;

        const article = document.createElement('article');
        article.className = `games-local-item${savedItem.is_completed ? ' is-completed' : ''}`;
        article.dataset.localActivityId = String(savedItem.id);

        const toggleForm = document.createElement('form');
        toggleForm.action = savedItem.toggle_url;
        toggleForm.method = 'POST';
        toggleForm.className = 'games-local-toggle';
        const toggleToken = document.createElement('input');
        toggleToken.type = 'hidden';
        toggleToken.name = '_token';
        toggleToken.value = csrfToken;
        const toggleMethod = document.createElement('input');
        toggleMethod.type = 'hidden';
        toggleMethod.name = '_method';
        toggleMethod.value = 'PATCH';
        const label = document.createElement('label');
        label.className = 'games-local-check-control';
        label.title = savedItem.is_completed ? 'Tandai belum selesai' : 'Tandai selesai';
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.checked = Boolean(savedItem.is_completed);
        checkbox.setAttribute('aria-label', `${label.title}: ${savedItem.title}`);
        checkbox.addEventListener('change', () => toggleForm.requestSubmit());
        const box = document.createElement('span');
        box.setAttribute('aria-hidden', 'true');
        label.append(checkbox, box);
        toggleForm.append(toggleToken, toggleMethod, label);

        const copy = document.createElement('div');
        copy.className = 'games-local-item-copy';
        const meta = document.createElement('div');
        meta.className = 'games-local-item-meta';
        const badge = document.createElement('span');
        badge.className = `games-item-type games-item-type-${savedItem.type === 'mission' ? 'mission' : 'event'}`;
        badge.textContent = savedItem.type === 'mission' ? 'Misi' : 'Event';
        meta.append(badge);
        if (savedItem.due_at && savedItem.due_at_label) {
            const time = document.createElement('time');
            time.dateTime = savedItem.due_at;
            time.textContent = savedItem.due_at_label;
            meta.append(time);
        }
        const h4 = document.createElement('h4');
        h4.textContent = savedItem.title;
        copy.append(meta, h4);
        if (savedItem.image_url) {
            const image = document.createElement('img');
            image.className = 'games-local-item-image';
            image.src = savedItem.image_url;
            image.alt = `Foto ${savedItem.title}`;
            image.loading = 'lazy';
            image.referrerPolicy = 'no-referrer';
            image.addEventListener('error', () => image.remove(), { once: true });
            copy.append(image);
        }
        if (savedItem.description) {
            const p = document.createElement('p');
            p.textContent = savedItem.description;
            copy.append(p);
        }

        const deleteForm = document.createElement('form');
        deleteForm.action = savedItem.delete_url;
        deleteForm.method = 'POST';
        deleteForm.className = 'games-local-delete';
        deleteForm.addEventListener('submit', event => {
            if (!window.confirm('Hapus item lokal ini?')) event.preventDefault();
        });
        const delToken = document.createElement('input');
        delToken.type = 'hidden';
        delToken.name = '_token';
        delToken.value = csrfToken;
        const delMethod = document.createElement('input');
        delMethod.type = 'hidden';
        delMethod.name = '_method';
        delMethod.value = 'DELETE';
        const delBtn = document.createElement('button');
        delBtn.type = 'submit';
        delBtn.setAttribute('aria-label', `Hapus ${savedItem.title}`);
        delBtn.title = 'Hapus';
        delBtn.textContent = '×';
        deleteForm.append(delToken, delMethod, delBtn);

        article.append(toggleForm, copy, deleteForm);
        list.prepend(article);

        const counter = localSection.querySelector('.games-local-list-heading span:last-child');
        if (counter) {
            const current = parseInt(counter.textContent || '0', 10);
            if (Number.isFinite(current)) counter.textContent = String(current + 1);
        }
    };

    const createAdoptButton = (item, card) => {
        if (!card || !storeActivityUrl || !item?.title) return null;
        const gameKey = card.dataset.gameCard;
        if (!gameKey) return null;

        const savedSet = getSavedTitleSet(card);
        const titleKey = normalizeSavedTitle(item.title);
        const isAlreadySaved = savedSet.has(titleKey);

        const actions = document.createElement('div');
        actions.className = 'games-item-actions';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = `games-adopt-btn${isAlreadySaved ? ' is-saved' : ''}`;
        button.textContent = isAlreadySaved ? '✓ Di aktivitas' : '+ Ambil ke aktivitas';
        button.disabled = isAlreadySaved;

        button.addEventListener('click', async () => {
            if (button.disabled) return;
            button.disabled = true;
            button.textContent = 'Menyimpan...';

            try {
                const response = await fetch(storeActivityUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify((() => {
                        const liveImgEl = actions.closest('.games-item')?.querySelector('.games-item-image');
                        const liveImage = liveImgEl?.currentSrc || liveImgEl?.src || item.image || null;
                        const safeImageUrl = typeof liveImage === 'string' && liveImage.startsWith('https://')
                            ? liveImage.slice(0, 2048)
                            : null;
                        return {
                            game_key: gameKey,
                            type: item.type === 'mission' ? 'mission' : 'event',
                            title: String(item.title).slice(0, 255),
                            description: item.description ? String(item.description).slice(0, 2000) : null,
                            image_url: safeImageUrl,
                            due_at: formatDueAtInputJakarta(item.ends_at) || null,
                        };
                    })()),
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload?.message || `Gagal menyimpan (${response.status}).`);
                }

                savedSet.add(titleKey);
                button.classList.add('is-saved');
                button.textContent = '✓ Di aktivitas';
                if (!payload.already_exists && payload.item) {
                    appendLocalActivityRow(card, payload.item);
                }
            } catch (error) {
                console.error('Gagal mengambil misi/event ke aktivitas:', error);
                button.disabled = false;
                button.textContent = 'Coba lagi';
            }
        });

        actions.append(button);
        return actions;
    };

    const createItem = (item, card = null) => {
        const section = document.createElement('section');
        section.className = 'games-item';
        if (item.image) {
            const image = document.createElement('img');
            image.className = 'games-item-image';
            image.src = item.image;
            image.alt = '';
            image.loading = 'lazy';
            image.decoding = 'async';
            image.referrerPolicy = 'no-referrer';
            image.fetchPriority = 'low';
            image.addEventListener('error', () => image.remove(), { once: true });
            section.append(image);
        }
        const heading = document.createElement('div');
        heading.className = 'games-item-heading';
        const type = document.createElement('span');
        type.className = `games-item-type games-item-type-${item.type === 'mission' ? 'mission' : 'event'}`;
        type.textContent = item.type === 'mission' ? 'Misi' : 'Event';
        const headingChildren = [type];
        if (item.ends_at) {
            const countdown = document.createElement('span');
            countdown.className = 'games-countdown';
            countdown.dataset.gameCountdown = item.ends_at;
            countdown.setAttribute('aria-live', 'polite');
            headingChildren.push(countdown);
        }
        const title = document.createElement('h3');
        title.textContent = item.title;
        const description = document.createElement('p');
        description.textContent = item.description;
        heading.append(...headingChildren);
        section.append(heading, title, description);
        if (item.ends_at) {
            const time = document.createElement('time');
            time.dateTime = item.ends_at;
            time.textContent = `Berakhir ${formatDateTime(item.ends_at)}`;
            section.append(time);
        } else if (item.end_time_text) {
            const time = document.createElement('time');
            time.textContent = item.end_time_text;
            section.append(time);
        }
        const adoptAction = createAdoptButton(item, card);
        if (adoptAction) section.append(adoptAction);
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
        items.forEach(item => {
            const imageUrl = item.cover || item.image || item.image_url || item.imageUrl || item.banner || item.bannerUrl;
            let image = null;
            if (typeof imageUrl === 'string') {
                try {
                    const parsedUrl = new URL(imageUrl, window.location.origin);
                    if (parsedUrl.protocol === 'https:') image = parsedUrl.href;
                } catch {}
            }
            container.append(createItem({ ...item, image }, card));
        });
    };

    const loadArknightsCovers = async (card, items) => {
        const coversUrl = card.dataset.gameCoversApiUrl;
        const container = card.querySelector('[data-game-items]');
        if (!coversUrl || !container) return;

        try {
            const params = new URLSearchParams({
                action: 'cargoquery',
                format: 'json',
                tables: 'EventServerDetails',
                fields: 'event,server,image,startTime,endTime',
                where: "server='Global'",
                limit: '500',
                origin: '*',
            });
            const akCargoUrl = `${coversUrl}?${params}`;
            let data = getCachedJson(akCargoUrl);
            if (!data) {
                const response = await fetch(akCargoUrl, {
                    method: 'GET',
                    mode: 'cors',
                    credentials: 'omit',
                    cache: 'default',
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error(`API event Global Arknights gagal (${response.status}).`);
                data = await response.json();
                setCachedJson(akCargoUrl, data, WIKI_CACHE_TTL_MS);
            }
            const eventRows = Array.isArray(data.cargoquery) ? data.cargoquery : [];
            if (!eventRows.length) throw new Error('API Arknights tidak mengirim daftar event Global.');

            const datedCovers = eventRows
                .map(row => row.title || {})
                .map(activity => {
                    const imageName = String(activity.image || '').replace(/^(?:file|image):/i, '').trim();
                    return {
                        name: String(activity.event || '').trim(),
                        startsAt: Date.parse(normalizeApiDate(activity.startTime || activity.start_time) || ''),
                        endsAt: Date.parse(normalizeApiDate(activity.endTime || activity.end_time) || ''),
                        imageName: imageName || null,
                    };
                })
                .filter(activity => activity.name && Number.isFinite(activity.endsAt) && activity.imageName);

            const ignoredWords = new Set(['new', 'story', 'collection', 'side', 'event', 'rerun', 'season', 'battleplan', 'open', 'the']);
            const matchedEvents = [];
            container.querySelectorAll('.games-item').forEach((element, index) => {
                const item = items[index];
                if (item?.type === 'mission') return;
                const title = String(item?.title || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
                const startAt = Date.parse(normalizeApiDate(item?.starts_at || item?.startTime || item?.start_time) || '');
                const endAt = Date.parse(normalizeApiDate(item?.ends_at || item?.endTime || item?.end_time) || '');
                if (!Number.isFinite(endAt)) return;
                const match = datedCovers
                    .map(activity => {
                        const eventTitle = activity.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
                        const titleWords = eventTitle.split(/[^a-z0-9]+/).filter(word => word.length > 2 && !ignoredWords.has(word));
                        const matchedWords = titleWords.filter(word => title.includes(word)).length;
                        return {
                            ...activity,
                            matchedWords,
                            distance: Math.abs(activity.endsAt - endAt),
                            startDistance: Number.isFinite(startAt) && Number.isFinite(activity.startsAt)
                                ? Math.abs(activity.startsAt - startAt)
                                : 0,
                        };
                    })
                    .filter(activity => activity.matchedWords > 0 && activity.distance <= 36 * 60 * 60 * 1000 && activity.startDistance <= 36 * 60 * 60 * 1000)
                    .sort((a, b) => b.matchedWords - a.matchedWords || a.distance - b.distance)[0];
                if (!match || element.querySelector('.games-item-image')) return;
                matchedEvents.push({ element, imageName: match.imageName, item });
            });

            if (!matchedEvents.length) {
                const statusMessage = card.querySelector('[data-game-api-status-message]');
                if (statusMessage) statusMessage.textContent = 'API event Global terbaca, tetapi belum ada gambar yang cocok dengan nama dan jadwal event.';
                return;
            }

            const fileParams = new URLSearchParams({
                action: 'query',
                format: 'json',
                prop: 'imageinfo',
                iiprop: 'url',
                titles: [...new Set(matchedEvents.map(event => `File:${event.imageName}`))].join('|'),
                origin: '*',
            });
            const fileResponse = await fetch(`${coversUrl}?${fileParams}`, {
                method: 'GET',
                mode: 'cors',
                credentials: 'omit',
                cache: 'default',
                headers: { Accept: 'application/json' },
            });
            if (!fileResponse.ok) throw new Error(`API gambar Wiki gagal (${fileResponse.status}).`);
            const fileData = await fileResponse.json();
            const normalizeFileName = name => String(name || '').replace(/^(?:file|image):/i, '').replace(/_/g, ' ').trim().toLowerCase();
            const imageUrls = new Map(Object.values(fileData.query?.pages || {}).map(page => [
                normalizeFileName(page.title),
                page.imageinfo?.[0]?.url || null,
            ]));

            let loadedCount = 0;
            let failedCount = 0;
            const statusMessage = card.querySelector('[data-game-api-status-message]');
            const updateImageStatus = () => {
                if (!statusMessage || loadedCount + failedCount < matchedEvents.length) return;
                statusMessage.textContent = failedCount
                    ? `${loadedCount} gambar Global dimuat; ${failedCount} gambar gagal dimuat.`
                    : `${loadedCount} gambar event Global berhasil dimuat.`;
            };

            matchedEvents.forEach(({ element, imageName, item }) => {
                const imageUrl = imageUrls.get(normalizeFileName(imageName));
                if (!imageUrl || !imageUrl.startsWith('https://')) {
                    failedCount += 1;
                    updateImageStatus();
                    return;
                }
                if (item && !item.image) item.image = imageUrl;
                const image = document.createElement('img');
                image.className = 'games-item-image';
                image.src = imageUrl;
                image.alt = '';
                image.loading = 'lazy';
                image.decoding = 'async';
            image.referrerPolicy = 'no-referrer';
            image.fetchPriority = 'low';
                image.addEventListener('load', () => {
                    loadedCount += 1;
                    updateImageStatus();
                }, { once: true });
                image.addEventListener('error', () => {
                    image.remove();
                    failedCount += 1;
                    updateImageStatus();
                }, { once: true });
                element.prepend(image);
            });
        } catch (error) {
            console.warn('Arknights event covers could not be loaded:', error);
            const statusMessage = card.querySelector('[data-game-api-status-message]');
            if (statusMessage) statusMessage.textContent = 'Data gambar event Global Arknights gagal diambil.';
        }
    };

    const fetchWikiJson = async (apiUrl, paramsObj, cacheTtlMs = WIKI_CACHE_TTL_MS) => {
        const params = new URLSearchParams({
            format: 'json',
            origin: '*',
            ...paramsObj,
        });
        const fullUrl = `${apiUrl}?${params}`;
        if (cacheTtlMs > 0) {
            const cached = getCachedJson(fullUrl);
            if (cached) return cached;
        }
        const response = await fetch(fullUrl, {
            method: 'GET',
            mode: 'cors',
            credentials: 'omit',
            cache: 'default',
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error(`API Wiki gagal (${response.status}).`);
        const json = await response.json();
        if (cacheTtlMs > 0 && json && typeof json === 'object') {
            setCachedJson(fullUrl, json, cacheTtlMs);
        }
        return json;
    };

    const LOGO_CACHE_TTL_MS = 24 * 60 * 60 * 1000;

    const loadGameLogo = async card => {
        const coversUrl = card.dataset.gameCoversApiUrl;
        const logoBox = card.querySelector('[data-game-logo]');
        if (!coversUrl || !logoBox) return;

        try {
            const siteData = await fetchWikiJson(coversUrl, {
                action: 'query',
                meta: 'siteinfo',
                siprop: 'general',
            }, LOGO_CACHE_TTL_MS);

            const rawLogo = siteData?.query?.general?.logo || null;
            if (!rawLogo) return;

            let logoUrl = null;
            try {
                const parsed = new URL(rawLogo, coversUrl);
                if (parsed.protocol === 'https:') logoUrl = parsed.href;
            } catch {
                return;
            }
            if (!logoUrl) return;

            const img = document.createElement('img');
            img.src = logoUrl;
            img.alt = '';
            img.width = 40;
            img.height = 40;
            img.loading = 'eager';
            img.decoding = 'async';
            img.referrerPolicy = 'no-referrer';
            img.style.cssText = 'width:100%;height:100%;object-fit:contain;border-radius:inherit;display:block;';
            img.addEventListener('load', () => {
                logoBox.replaceChildren(img);
            }, { once: true });
        } catch (error) {
            console.warn('Game logo could not be loaded:', card.dataset.gameCard, error);
        }
    };

    const cleanEndfieldTitle = rawTitle => {
        const source = String(rawTitle || '').trim();
        const bracketMatch = source.match(/\[([^\]]+)\]/);
        if (bracketMatch && bracketMatch[1].trim().length >= 3) {
            return bracketMatch[1].trim();
        }
        return source
            .replace(/\b(?:chartered|re-factor|limited(?:-time)?)\s+(?:headhunting|sign-in)(?:\s*#\d+)?\b/gi, '')
            .replace(/\b(?:narrative|operator trial|trial|event|banner|version|update|phase\s*\d+)\b/gi, '')
            .replace(/[:\-–—]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    };

    const loadEndfieldCovers = async (card, items) => {
        const coversUrl = card.dataset.gameCoversApiUrl;
        const container = card.querySelector('[data-game-items]');
        if (!coversUrl || !container || !Array.isArray(items) || !items.length) return;

        const statusMessage = card.querySelector('[data-game-api-status-message]');
        const normalizeText = value => String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
        const normalizeFileName = name => String(name || '')
            .replace(/^(?:file|image):/i, '')
            .replace(/_/g, ' ')
            .trim()
            .toLowerCase();

        try {
            // 1. Ambil tabel Events dan Banners sekaligus dari Cargo endfield.wiki.gg
            const [eventsData, bannersData] = await Promise.all([
                fetchWikiJson(coversUrl, {
                    action: 'cargoquery',
                    tables: 'Events',
                    fields: 'Event,Type,Image,AsiaStartTime,AsiaEndTime,AmeuStartTime,AmeuEndTime',
                    limit: '500',
                }),
                fetchWikiJson(coversUrl, {
                    action: 'cargoquery',
                    tables: 'Banners',
                    fields: 'Banner,Image,AsiaStartTime,AsiaEndTime,AmeuStartTime,AmeuEndTime',
                    limit: '500',
                }),
            ]);

            const toCoverEntry = (row, nameField) => {
                const activity = row?.title || {};
                const imageName = String(activity.Image || '').replace(/^(?:file|image):/i, '').trim();
                const name = String(activity[nameField] || '').trim();
                if (!name || !imageName) return null;

                const asiaStart = Date.parse(normalizeApiDate(activity.AsiaStartTime) || '');
                const asiaEnd = Date.parse(normalizeApiDate(activity.AsiaEndTime) || '');
                const ameuStart = Date.parse(normalizeApiDate(activity.AmeuStartTime) || '');
                const ameuEnd = Date.parse(normalizeApiDate(activity.AmeuEndTime) || '');

                return {
                    name,
                    normalizedName: normalizeText(name),
                    imageName,
                    datePairs: [
                        { start: asiaStart, end: asiaEnd },
                        { start: ameuStart, end: ameuEnd },
                    ].filter(pair => Number.isFinite(pair.end)),
                };
            };

            const datedCovers = [
                ...(Array.isArray(eventsData?.cargoquery) ? eventsData.cargoquery : []).map(row => toCoverEntry(row, 'Event')),
                ...(Array.isArray(bannersData?.cargoquery) ? bannersData.cargoquery : []).map(row => toCoverEntry(row, 'Banner')),
            ].filter(Boolean);

            if (!datedCovers.length) {
                throw new Error('Tabel Events dan Banners di Endfield Wiki kosong.');
            }

            // 2. Cocokkan judul + jadwal event (toleransi selisih 36 jam untuk perbedaan zona/server)
            const ignoredWords = new Set(['new', 'event', 'banner', 'rerun', 'season', 'phase', 'version', 'update', 'limited', 'time', 'sign', 'in', 'narrative', 'operator', 'trial', 'headhunting', 'chartered', 're', 'factor', 'the', 'and', 'for', 'of', 'is']);
            const maxDistanceMs = 36 * 60 * 60 * 1000;
            const matchedEvents = [];

            container.querySelectorAll('.games-item').forEach((element, index) => {
                const item = items[index];
                if (!item || item.type === 'mission' || element.querySelector('.games-item-image')) return;

                const rawTitle = normalizeText(item.title);
                const cleanedTitle = normalizeText(cleanEndfieldTitle(item.title));
                const itemStart = Date.parse(normalizeApiDate(item.starts_at) || '');
                const itemEnd = Date.parse(normalizeApiDate(item.ends_at) || '');
                if (!cleanedTitle) return;

                const candidates = datedCovers
                    .map(cover => {
                        const coverWords = cover.normalizedName
                            .split(/[^a-z0-9]+/)
                            .filter(w => w.length > 2 && !ignoredWords.has(w));
                        const matchedWords = coverWords.filter(w => rawTitle.includes(w) || cleanedTitle.includes(w)).length;
                        const exactMatch = cover.normalizedName === cleanedTitle
                            || cover.normalizedName.includes(cleanedTitle)
                            || cleanedTitle.includes(cover.normalizedName);

                        let bestEndDistance = Infinity;
                        let bestStartDistance = 0;
                        if (Number.isFinite(itemEnd) && cover.datePairs.length) {
                            cover.datePairs.forEach(pair => {
                                const endDist = Math.abs(pair.end - itemEnd);
                                if (endDist < bestEndDistance) {
                                    bestEndDistance = endDist;
                                    bestStartDistance = Number.isFinite(itemStart) && Number.isFinite(pair.start)
                                        ? Math.abs(pair.start - itemStart)
                                        : 0;
                                }
                            });
                        }

                        const dateMatches = Number.isFinite(bestEndDistance)
                            && bestEndDistance <= maxDistanceMs
                            && bestStartDistance <= maxDistanceMs;

                        return {
                            ...cover,
                            matchedWords,
                            exactMatch,
                            dateMatches,
                            bestEndDistance,
                        };
                    })
                    .filter(c => (c.exactMatch && (c.dateMatches || !Number.isFinite(itemEnd)))
                        || (c.matchedWords > 0 && c.dateMatches)
                        || (c.exactMatch && c.bestEndDistance <= 7 * 24 * 60 * 60 * 1000))
                    .sort((a, b) =>
                        Number(b.exactMatch) - Number(a.exactMatch)
                        || Number(b.dateMatches) - Number(a.dateMatches)
                        || b.matchedWords - a.matchedWords
                        || a.bestEndDistance - b.bestEndDistance
                    );

                if (!candidates.length) {
                    console.info('Tidak ada cover Cargo cocok untuk Endfield:', item.title);
                    return;
                }
                matchedEvents.push({ element, imageName: candidates[0].imageName });
            });

            if (!matchedEvents.length) {
                if (statusMessage) statusMessage.textContent = 'Tabel Events/Banners Endfield terbaca, tetapi belum ada gambar yang cocok dengan nama dan jadwal.';
                return;
            }

            // 3. Ambil URL HTTPS asli file gambar dalam 1 batch request
            const fileData = await fetchWikiJson(coversUrl, {
                action: 'query',
                prop: 'imageinfo',
                iiprop: 'url',
                titles: [...new Set(matchedEvents.map(event => `File:${event.imageName}`))].join('|'),
            });

            const imageUrls = new Map(Object.values(fileData?.query?.pages || {}).map(page => [
                normalizeFileName(page.title),
                page.imageinfo?.[0]?.url || null,
            ]));

            let loadedCount = 0;
            let failedCount = 0;
            const updateImageStatus = () => {
                if (!statusMessage || loadedCount + failedCount < matchedEvents.length) return;
                statusMessage.textContent = failedCount
                    ? `${loadedCount} gambar Endfield dimuat; ${failedCount} gambar gagal dimuat.`
                    : `${loadedCount} gambar event Endfield berhasil dimuat.`;
            };

            matchedEvents.forEach(({ element, imageName }) => {
                const imageUrl = imageUrls.get(normalizeFileName(imageName));
                if (!imageUrl || !imageUrl.startsWith('https://')) {
                    failedCount += 1;
                    updateImageStatus();
                    return;
                }

                const image = document.createElement('img');
                image.className = 'games-item-image';
                image.src = imageUrl;
                image.alt = '';
                image.loading = 'lazy';
                image.decoding = 'async';
            image.referrerPolicy = 'no-referrer';
            image.fetchPriority = 'low';
                image.addEventListener('load', () => {
                    loadedCount += 1;
                    updateImageStatus();
                }, { once: true });
                image.addEventListener('error', () => {
                    image.remove();
                    failedCount += 1;
                    updateImageStatus();
                }, { once: true });
                element.prepend(image);
            });
        } catch (error) {
            console.warn('Endfield event covers could not be loaded:', error);
            if (statusMessage) statusMessage.textContent = 'Data gambar event Endfield gagal diambil.';
        }
    };

    const cleanStarRailTitle = rawTitle => String(rawTitle || '')
        .replace(/["'“”‘’]/g, '')
        .replace(/\((?:event|warp|rerun|phase\s*\d+|v?\d+\.\d+)\)/gi, '')
        .replace(/\b(?:version|ver\.?)\s*\d+\.\d+\b/gi, '')
        .replace(/\b(?:character event warp|light cone event warp|collaboration warp|event warp|double drops|planar fissure|realm of the strange|garden of plenty)\b/gi, '')
        .replace(/[:\-–—]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    const pickBestStarRailImage = (imageTitles = [], query = '') => {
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

    const loadStarRailCovers = async (card, items) => {
        const coversUrl = card.dataset.gameCoversApiUrl;
        const container = card.querySelector('[data-game-items]');
        if (!coversUrl || !container || !Array.isArray(items) || !items.length) return;

        const statusMessage = card.querySelector('[data-game-api-status-message]');
        const normalizeFileName = name => String(name || '')
            .replace(/^(?:file|image):/i, '')
            .replace(/_/g, ' ')
            .trim()
            .toLowerCase();

        try {
            const elements = [...container.querySelectorAll('.games-item')];
            const targetEntries = items
                .map((item, index) => ({
                    item,
                    element: elements[index],
                    query: cleanStarRailTitle(item?.title),
                    rawTitle: String(item?.title || '').trim(),
                }))
                .filter(entry => entry.element && entry.item?.type !== 'mission' && entry.query.length >= 3 && !entry.element.querySelector('.games-item-image'));

            if (!targetEntries.length) return;

            // 1. Cari halaman Event/Warp paling cocok di Honkai: Star Rail Fandom Wiki
            const matchedPages = await Promise.all(targetEntries.map(async entry => {
                try {
                    const searchData = await fetchWikiJson(coversUrl, {
                        action: 'query',
                        list: 'search',
                        srsearch: entry.query,
                        srlimit: '3',
                    });
                    const results = Array.isArray(searchData?.query?.search) ? searchData.query.search : [];
                    if (!results.length) return null;
                    const best = results.find(r => /event|warp/i.test(r.title)) || results[0];
                    return best?.title ? { ...entry, pageTitle: best.title } : null;
                } catch {
                    return null;
                }
            }));

            const validMatches = matchedPages.filter(Boolean);
            if (!validMatches.length) {
                if (statusMessage) statusMessage.textContent = 'Aktivitas HSR diperbarui; belum ada halaman Wiki yang cocok.';
                return;
            }

            // 2. Ambil pageimages + daftar file gambar di halaman (Fandom tidak memakai Cargo)
            const uniqueTitles = [...new Set(validMatches.map(m => m.pageTitle))];
            const pageData = await fetchWikiJson(coversUrl, {
                action: 'query',
                prop: 'pageimages|images',
                piprop: 'thumbnail|original',
                pithumbsize: '480',
                imlimit: '50',
                redirects: '1',
                titles: uniqueTitles.join('|'),
            });

            const pages = Object.values(pageData?.query?.pages || {});
            const redirects = new Map((pageData?.query?.redirects || []).map(r => [normalizeFileName(r.from), normalizeFileName(r.to)]));
            const directImageMap = new Map();
            const fallbackFileMap = new Map();

            pages.forEach(page => {
                const key = normalizeFileName(page.title);
                const directUrl = page?.thumbnail?.source || page?.original?.source || null;
                if (directUrl && directUrl.startsWith('https://')) {
                    directImageMap.set(key, directUrl);
                    return;
                }
                const fileList = (page?.images || []).map(img => img.title);
                if (fileList.length) fallbackFileMap.set(key, fileList);
            });

            // 3. Fallback ke prop=images -> prop=imageinfo jika pageimages kosong
            const matchWithFile = validMatches.map(match => {
                const rawKey = normalizeFileName(match.pageTitle);
                const resolvedKey = redirects.get(rawKey) || rawKey;
                const directUrl = directImageMap.get(resolvedKey);
                const pickedFile = directUrl ? null : pickBestStarRailImage(fallbackFileMap.get(resolvedKey) || [], match.query);
                return { ...match, directUrl, pickedFile };
            });

            const filesToResolve = [...new Set(matchWithFile.map(m => m.pickedFile).filter(Boolean))];
            const fileUrlMap = new Map();

            if (filesToResolve.length) {
                const fileData = await fetchWikiJson(coversUrl, {
                    action: 'query',
                    prop: 'imageinfo',
                    iiprop: 'url',
                    iiurlwidth: '600',
                    titles: filesToResolve.join('|'),
                });
                Object.values(fileData?.query?.pages || {}).forEach(page => {
                    const url = page?.imageinfo?.[0]?.thumburl || page?.imageinfo?.[0]?.url || null;
                    if (url && url.startsWith('https://')) {
                        fileUrlMap.set(normalizeFileName(page.title), url);
                    }
                });
            }

            let loadedCount = 0;
            let failedCount = 0;
            const updateImageStatus = () => {
                if (!statusMessage || loadedCount + failedCount < matchWithFile.length) return;
                statusMessage.textContent = failedCount
                    ? `${loadedCount} gambar HSR dimuat; ${failedCount} gambar gagal dimuat.`
                    : `${loadedCount} gambar event HSR berhasil dimuat.`;
            };

            matchWithFile.forEach(({ element, directUrl, pickedFile, pageTitle }) => {
                const imageUrl = directUrl || (pickedFile ? fileUrlMap.get(normalizeFileName(pickedFile)) : null);
                if (!imageUrl || !imageUrl.startsWith('https://')) {
                    console.info('Tidak ada gambar cocok untuk halaman HSR:', pageTitle);
                    failedCount += 1;
                    updateImageStatus();
                    return;
                }

                const image = document.createElement('img');
                image.className = 'games-item-image';
                image.src = imageUrl;
                image.alt = '';
                image.loading = 'lazy';
                image.decoding = 'async';
            image.referrerPolicy = 'no-referrer';
            image.fetchPriority = 'low';
                image.addEventListener('load', () => {
                    loadedCount += 1;
                    updateImageStatus();
                }, { once: true });
                image.addEventListener('error', () => {
                    image.remove();
                    failedCount += 1;
                    updateImageStatus();
                }, { once: true });
                element.prepend(image);
            });
        } catch (error) {
            console.warn('HSR event covers could not be loaded:', error);
            if (statusMessage) statusMessage.textContent = 'Data gambar event HSR gagal diambil.';
        }
    };

    const cleanSilverPalaceTitle = rawTitle => {
        const source = String(rawTitle || '').trim();
        const parenMatch = source.match(/\(([^)]+)\)/);
        if (parenMatch) {
            const inside = parenMatch[1].replace(/^banner\s+/i, '').trim();
            const before = source.replace(/\([^)]*\)/g, '').trim();
            // Gunakan judul Inggris di dalam tanda kurung jika lebih deskriptif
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

    const loadSilverPalaceCovers = async (card, items) => {
        const coversUrl = card.dataset.gameCoversApiUrl;
        const container = card.querySelector('[data-game-items]');
        if (!coversUrl || !container || !Array.isArray(items) || !items.length) return;

        const statusMessage = card.querySelector('[data-game-api-status-message]');
        const normalizeFileName = name => String(name || '')
            .replace(/^(?:file|image):/i, '')
            .replace(/_/g, ' ')
            .trim()
            .toLowerCase();

        try {
            const elements = [...container.querySelectorAll('.games-item')];
            const targetEntries = items
                .map((item, index) => ({
                    item,
                    element: elements[index],
                    query: cleanSilverPalaceTitle(item?.title),
                }))
                .filter(entry => entry.element && entry.item?.type !== 'mission' && entry.query.length >= 3 && !entry.element.querySelector('.games-item-image'));

            if (!targetEntries.length) return;

            // 1. Cari halaman Event/Banner di Silver Palace Fandom Wiki
            const matchedPages = await Promise.all(targetEntries.map(async entry => {
                try {
                    const searchData = await fetchWikiJson(coversUrl, {
                        action: 'query',
                        list: 'search',
                        srsearch: entry.query,
                        srlimit: '3',
                    });
                    const results = Array.isArray(searchData?.query?.search) ? searchData.query.search : [];
                    if (!results.length) return null;
                    const best = results.find(r => /event|banner|revelation|sign/i.test(r.title)) || results[0];
                    return best?.title ? { ...entry, pageTitle: best.title } : null;
                } catch {
                    return null;
                }
            }));

            const validMatches = matchedPages.filter(Boolean);
            if (!validMatches.length) {
                if (statusMessage) statusMessage.textContent = 'Aktivitas Silver Palace diperbarui; belum ada halaman Wiki yang cocok.';
                return;
            }

            // 2. Ambil pageimages + fallback daftar gambar di halaman
            const uniqueTitles = [...new Set(validMatches.map(m => m.pageTitle))];
            const pageData = await fetchWikiJson(coversUrl, {
                action: 'query',
                prop: 'pageimages|images',
                piprop: 'thumbnail|original',
                pithumbsize: '480',
                imlimit: '50',
                redirects: '1',
                titles: uniqueTitles.join('|'),
            });

            const pages = Object.values(pageData?.query?.pages || {});
            const redirects = new Map((pageData?.query?.redirects || []).map(r => [normalizeFileName(r.from), normalizeFileName(r.to)]));
            const directImageMap = new Map();
            const fallbackFileMap = new Map();

            pages.forEach(page => {
                const key = normalizeFileName(page.title);
                const directUrl = page?.thumbnail?.source || page?.original?.source || null;
                if (directUrl && directUrl.startsWith('https://')) {
                    directImageMap.set(key, directUrl);
                    return;
                }
                const fileList = (page?.images || []).map(img => img.title);
                if (fileList.length) fallbackFileMap.set(key, fileList);
            });

            const matchWithFile = validMatches.map(match => {
                const rawKey = normalizeFileName(match.pageTitle);
                const resolvedKey = redirects.get(rawKey) || rawKey;
                const directUrl = directImageMap.get(resolvedKey);
                const pickedFile = directUrl ? null : pickBestStarRailImage(fallbackFileMap.get(resolvedKey) || [], match.query);
                return { ...match, directUrl, pickedFile };
            });

            const filesToResolve = [...new Set(matchWithFile.map(m => m.pickedFile).filter(Boolean))];
            const fileUrlMap = new Map();

            if (filesToResolve.length) {
                const fileData = await fetchWikiJson(coversUrl, {
                    action: 'query',
                    prop: 'imageinfo',
                    iiprop: 'url',
                    iiurlwidth: '600',
                    titles: filesToResolve.join('|'),
                });
                Object.values(fileData?.query?.pages || {}).forEach(page => {
                    const url = page?.imageinfo?.[0]?.thumburl || page?.imageinfo?.[0]?.url || null;
                    if (url && url.startsWith('https://')) {
                        fileUrlMap.set(normalizeFileName(page.title), url);
                    }
                });
            }

            let loadedCount = 0;
            let failedCount = 0;
            const updateImageStatus = () => {
                if (!statusMessage || loadedCount + failedCount < matchWithFile.length) return;
                statusMessage.textContent = failedCount
                    ? `${loadedCount} gambar Silver Palace dimuat; ${failedCount} gambar gagal dimuat.`
                    : `${loadedCount} gambar event Silver Palace berhasil dimuat.`;
            };

            matchWithFile.forEach(({ element, directUrl, pickedFile, pageTitle }) => {
                const imageUrl = directUrl || (pickedFile ? fileUrlMap.get(normalizeFileName(pickedFile)) : null);
                if (!imageUrl || !imageUrl.startsWith('https://')) {
                    console.info('Tidak ada gambar cocok untuk halaman Silver Palace:', pageTitle);
                    failedCount += 1;
                    updateImageStatus();
                    return;
                }

                const image = document.createElement('img');
                image.className = 'games-item-image';
                image.src = imageUrl;
                image.alt = '';
                image.loading = 'lazy';
                image.decoding = 'async';
            image.referrerPolicy = 'no-referrer';
                image.fetchPriority = 'low';
                image.addEventListener('load', () => {
                    loadedCount += 1;
                    updateImageStatus();
                }, { once: true });
                image.addEventListener('error', () => {
                    image.remove();
                    failedCount += 1;
                    updateImageStatus();
                }, { once: true });
                element.prepend(image);
            });
        } catch (error) {
            console.warn('Silver Palace event covers could not be loaded:', error);
            if (statusMessage) statusMessage.textContent = 'Data gambar event Silver Palace gagal diambil.';
        }
    };

    const loadCommunityActivityApi = async card => {
        const apiUrl = card.dataset.gameActivityApiUrl;
        const status = card.querySelector('[data-game-api-status]');
        const statusMessage = status?.querySelector('[data-game-api-status-message]');
        const sourceBadge = card.querySelector('[data-game-source-badge]');
        const container = card.querySelector('[data-game-items]');
        if (!apiUrl || !container) return;

        try {
            const response = await fetch(apiUrl, {
                method: 'GET',
                mode: 'cors',
                credentials: 'same-origin',
                cache: 'default',
                signal: AbortSignal.timeout(15000),
                headers: { Accept: 'application/json' },
            });
            const contentType = response.headers.get('content-type') || '';
            if (!contentType.toLowerCase().includes('application/json')) {
                throw new Error(`Server tidak mengirim JSON (HTTP ${response.status}). Periksa URL API dan konfigurasi proxy.`);
            }
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || `API aktivitas gagal (${response.status}).`);
            const payload = data && typeof data === 'object' && 'data' in data ? data.data : data;
            const activities = Array.isArray(payload)
                ? payload
                : Array.isArray(payload?.activities)
                    ? payload.activities
                    : Array.isArray(payload?.events)
                        ? payload.events
                        : Array.isArray(payload?.items)
                            ? payload.items
                            : null;
            if (!activities) throw new Error('Format data aktivitas tidak valid.');

            const items = activities
                .map(activity => {
                    const localized = card.dataset.gameCard === 'silver-palace'
                        ? localizeSilverPalaceActivity(activity)
                        : null;
                    const title = localized?.title || activity.name || activity.title;
                    const startsAt = normalizeApiDate(activity.startTime || activity.start_time || activity.starts_at || activity.startedAt || activity.openedAt || activity.started_at);
                    const endsAt = normalizeApiDate(activity.endTime || activity.end_time || activity.ends_at || activity.endedAt || activity.closedAt || activity.ended_at);
                    if (!title) return null;
                    const kindValue = activity.kind || activity.type || activity.category || '';
                    const kind = typeof kindValue === 'string' ? kindValue.trim() : '';
                    const descriptionValue = localized?.description || (typeof activity.description === 'string'
                        ? activity.description.trim()
                        : typeof activity.content === 'string'
                            ? activity.content.trim()
                            : '');
                    const description = [kind, descriptionValue].filter(Boolean).join(' · ');
                    const rawImage = activity.image || activity.cover || activity.banner || activity.image_url || activity.imageUrl || activity.bannerUrl || activity.bannerImage || null;
                    const image = typeof rawImage === 'string' && rawImage.startsWith('https://') ? rawImage : null;
                    return {
                        type: /mission|daily task/i.test(kind) ? 'mission' : 'event',
                        title,
                        description: description || 'Aktivitas dalam game.',
                        starts_at: startsAt,
                        ends_at: endsAt,
                        end_time_text: activity.end_time_text || activity.endTimeText || null,
                        image,
                    };
                })
                .filter((item, index) => item && !activities[index]?.is_livestream && (!item.ends_at || Date.parse(item.ends_at) >= Date.now()))
                .sort((a, b) => Date.parse(a.starts_at || a.ends_at || 0) - Date.parse(b.starts_at || b.ends_at || 0));

            container.replaceChildren();
            if (!items.length) {
                const empty = document.createElement('p');
                empty.className = 'games-api-status';
                empty.textContent = 'Tidak ada aktivitas aktif atau yang akan datang.';
                container.append(empty);
            } else {
                items.forEach(item => container.append(createItem(item, card)));
                updateCountdowns();
                if (card.dataset.gameCard === 'endfield' && card.dataset.gameCoversApiUrl) {
                    void loadEndfieldCovers(card, items);
                } else if (card.dataset.gameCard === 'starrail' && card.dataset.gameCoversApiUrl) {
                    void loadStarRailCovers(card, items);
                } else if (card.dataset.gameCard === 'silver-palace' && card.dataset.gameCoversApiUrl) {
                    void loadSilverPalaceCovers(card, items);
                }
            }

            const version = data.version || payload?.version;
            if (sourceBadge) sourceBadge.textContent = `API komunitas${version ? ` · v${version}` : ''}`;
            if (status) {
                status.dataset.state = 'live';
                (statusMessage || status).textContent = `Aktivitas ${card.dataset.gameName || 'game'} diperbarui dari API komunitas.`;
            }
        } catch (error) {
            console.error(`Community game activity API failed (${card.dataset.gameCard}):`, error);
            if (sourceBadge) sourceBadge.textContent = 'Data contoh';
            if (status) {
                status.dataset.state = 'error';
                const reason = error.name === 'TimeoutError'
                    ? 'API terlalu lama merespons.'
                    : (error.message || 'API tidak dapat diakses.');
                (statusMessage || status).textContent = `${reason} Data contoh ditampilkan.`;
            }
        }
    };

    const loadArknights = async card => {
        const apiUrl = card.dataset.gameApiUrl;
        const status = card.querySelector('[data-game-api-status]');
        const statusMessage = status?.querySelector('[data-game-api-status-message]');
        const sourceBadge = card.querySelector('[data-game-source-badge]');
        if (!apiUrl) {
            if (sourceBadge) sourceBadge.textContent = 'Data contoh';
            if (status) {
                status.dataset.state = 'error';
                (statusMessage || status).textContent = 'Worker belum dikonfigurasi; data contoh ditampilkan.';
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
            void loadArknightsCovers(card, data.items);
            if (sourceBadge) sourceBadge.textContent = data.stale ? 'Cache Arknights' : 'API Arknights';
            if (status) {
                status.dataset.state = data.stale ? 'stale' : 'live';
                (statusMessage || status).textContent = data.stale
                    ? 'API sementara gagal; cache Arknights terakhir ditampilkan.'
                    : 'Event Arknights diperbarui dari API resmi.';
            }
        } catch (error) {
            console.error('Arknights API failed:', error);
            if (sourceBadge) sourceBadge.textContent = 'Data contoh';
            if (status) {
                status.dataset.state = 'error';
                (statusMessage || status).textContent = 'API gagal; data contoh Arknights ditampilkan.';
            }
        }
    };

    updateCountdowns();
    document.querySelectorAll('[data-game-covers-api-url]').forEach(card => void loadGameLogo(card));
    document.querySelectorAll('[data-game-api-url]').forEach(card => void loadArknights(card));
    document.querySelectorAll('[data-game-activity-api-url]').forEach(card => void loadCommunityActivityApi(card));
    let countdownTimer = window.setInterval(updateCountdowns, 1000);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            if (countdownTimer) {
                window.clearInterval(countdownTimer);
                countdownTimer = null;
            }
        } else {
            updateCountdowns();
            if (!countdownTimer) {
                countdownTimer = window.setInterval(updateCountdowns, 1000);
            }
        }
    });
})();
</script>
@endpush

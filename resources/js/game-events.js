const filterButtons = document.querySelectorAll('[data-game-filter]');
const gameCards = document.query.querySelectorAll('[data-game-card]');

const formatCountdown = milliseconds => {
    if (milliseconds <= 0) return 'Sudah berakhir';

    const totalSeconds = Math.floor(milliseconds / 1000);
    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;

    if (days > 0) return `${days}h ${hours}j ${minutes}m`;
    if (hours > 0) return `${hours}j ${minutes}m ${seconds}d`;

    return `${minutes}m ${seconds}d`;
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

const createItemElement = item => {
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

const renderArknightsItems = (card, items) => {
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

    items.forEach(item => container.append(createItemElement(item)));
};

const loadArknightsApi = async card => {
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

        renderArknightsItems(card, data.items);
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
document.querySelectorAll('[data-game-api-url]').forEach(card => {
    void loadArknightsApi(card);
});
window.setInterval(updateCountdowns, 1000);

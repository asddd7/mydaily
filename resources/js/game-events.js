const countdownElements = document.querySelectorAll('[data-game-countdown]');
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
    countdownElements.forEach(element => {
        const endAt = Date.parse(element.dataset.gameCountdown || '');
        element.textContent = Number.isFinite(endAt)
            ? formatCountdown(endAt - now)
            : 'Tanggal tidak valid';
    });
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
window.setInterval(updateCountdowns, 1000);

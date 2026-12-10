(() => {
    const button = document.querySelector('[data-telegram-test-button]');
    const status = document.querySelector('[data-telegram-test-status]');
    if (!(button instanceof HTMLButtonElement) || !(status instanceof HTMLElement)) return;

    const contextUrl = button.dataset.contextUrl;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!contextUrl || !csrfToken) return;

    button.addEventListener('click', async () => {
        button.disabled = true;
        status.textContent = 'Mengirim notifikasi uji...';
        try {
            const contextResponse = await fetch(contextUrl, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({}),
            });
            const context = await contextResponse.json().catch(() => ({}));
            if (!contextResponse.ok) throw new Error(context.message || 'Tidak dapat menyiapkan pengiriman uji.');

            const response = await fetch(`${context.worker_url}/telegram/test-notification`, {
                method: 'POST',
                mode: 'cors',
                credentials: 'omit',
                headers: {
                    Accept: 'application/json',
                    Authorization: `Bearer ${context.ticket}`,
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({}),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || !result.sent) throw new Error(result.error || 'Telegram belum berhasil mengirim notifikasi uji.');
            status.textContent = 'Notifikasi uji berhasil dikirim ke Telegram.';
        } catch (error) {
            status.textContent = error.message || 'Notifikasi uji gagal dikirim.';
        } finally {
            button.disabled = false;
        }
    });
})();

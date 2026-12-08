const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
const contextUrl = document.querySelector('meta[name="telegram-sync-context-url"]')?.content;
const processUrl = document.querySelector('meta[name="telegram-process-update-url"]')?.content;
const acknowledgeUrl = document.querySelector('meta[name="telegram-acknowledge-update-url"]')?.content;
let syncing = false;

async function postToMyDaily(url, payload) {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify(payload),
    });
    const data = await response.json();
    if (!response.ok) {
        throw new Error(data.message || `MyDaily request failed (${response.status}).`);
    }

    return data;
}

async function syncTelegramUpdates() {
    if (syncing || !csrfToken || !contextUrl || !processUrl || !acknowledgeUrl) return;
    syncing = true;
    let reloadAfterLink = false;

    try {
        for (let pass = 0; pass < 5; pass++) {
            const context = await postToMyDaily(contextUrl, {});
            if (!context.enabled) return;

            const response = await fetch(`${context.worker_url}/telegram/pending`, {
                method: 'GET',
                mode: 'cors',
                credentials: 'omit',
                headers: {
                    Accept: 'application/json',
                    Authorization: `Bearer ${context.ticket}`,
                },
            });
            const pending = await response.json();
            if (!response.ok) {
                throw new Error(pending.error || `Telegram queue request failed (${response.status}).`);
            }
            if (!Array.isArray(pending.updates) || pending.updates.length === 0) return;

            for (const update of pending.updates) {
                const processed = typeof update.reply_text === 'string'
                    ? { reply: update.reply_text, linked: false }
                    : await postToMyDaily(processUrl, {
                        update_id: update.update_id,
                        chat_id: update.chat_id,
                        username: update.username,
                        text: update.text,
                        claim_token: update.claim_token,
                        delivery_ticket: update.delivery_ticket,
                    });
                const completionResponse = await fetch(`${context.worker_url}/telegram/complete`, {
                    method: 'POST',
                    mode: 'cors',
                    credentials: 'omit',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        Authorization: `Bearer ${context.ticket}`,
                    },
                    body: JSON.stringify({
                        update_id: update.update_id,
                        claim_token: update.claim_token,
                        reply: processed.reply ?? null,
                    }),
                });
                const completion = await completionResponse.json();
                if (!completionResponse.ok) {
                    throw new Error(completion.error || `Telegram reply failed (${completionResponse.status}).`);
                }

                await postToMyDaily(acknowledgeUrl, { update_id: update.update_id });
                reloadAfterLink = reloadAfterLink || Boolean(processed.linked);
            }
        }
    } catch (error) {
        console.error('Telegram queue sync failed:', error);
    } finally {
        syncing = false;
        if (reloadAfterLink) window.location.reload();
    }
}

void syncTelegramUpdates();
window.addEventListener('focus', syncTelegramUpdates);
window.addEventListener('pageshow', syncTelegramUpdates);

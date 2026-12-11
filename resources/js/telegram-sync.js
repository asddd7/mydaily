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

async function processTelegramUpdate(context, update) {
    const payload = {
        update_id: update.update_id,
        chat_id: update.chat_id,
        username: update.username,
        text: update.text,
        media_json: update.media_json,
        claim_token: update.claim_token,
        delivery_ticket: update.delivery_ticket,
    };

    if (typeof update.media_json !== 'string' || update.media_json === '') {
        return postToMyDaily(processUrl, payload);
    }

    let media;
    try {
        media = JSON.parse(update.media_json);
    } catch {
        throw new Error('Data file Telegram tidak valid.');
    }
    const downloadResponse = await fetch(`${context.worker_url}/telegram/file`, {
        method: 'POST',
        mode: 'cors',
        credentials: 'omit',
        headers: {
            Accept: 'application/octet-stream, application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${context.ticket}`,
        },
        body: JSON.stringify({ update_id: update.update_id, claim_token: update.claim_token }),
    });
    if (!downloadResponse.ok) {
        const error = await downloadResponse.json().catch(() => ({}));
        throw new Error(error.error || `Telegram file download failed (${downloadResponse.status}).`);
    }

    const file = new File([await downloadResponse.blob()], media.file_name || 'telegram-upload', {
        type: downloadResponse.headers.get('content-type') || media.mime_type || 'application/octet-stream',
    });
    const form = new FormData();
    for (const [key, value] of Object.entries(payload)) {
        if (value !== undefined && value !== null) form.append(key, String(value));
    }
    form.append('media_file', file, file.name);

    const response = await fetch(processUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: form,
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.message || `MyDaily upload failed (${response.status}).`);
    return result;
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
                    : await processTelegramUpdate(context, update);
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

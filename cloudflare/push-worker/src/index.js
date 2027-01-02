import {
  handleWhatsAppRelay,
  cleanupWhatsAppMessages,
  queueWhatsAppDailyDigest,
  queueWhatsAppTaskReminder,
} from './whatsappRelay.js';

import {
  handleWhatsAppCloudWebhook,
  sendWhatsAppCloudText,
} from './whatsappCloud.js';
const encoder = new TextEncoder();
const appOrigin = 'https://mydaily.ethiodeploy.app';
let cachedAccessToken = null;
let cachedTokenExpiry = 0;

function allowedOrigins(env) {
    return new Set([
        appOrigin,
        ...(env.ALLOWED_ORIGINS || '')
            .split(',')
            .map(origin => origin.trim().replace(/\/$/, ''))
            .filter(Boolean),
    ]);
}

function json(data, status = 200, origin = appOrigin) {
    return new Response(JSON.stringify(data), {
        status,
        headers: {
            'content-type': 'application/json; charset=utf-8',
            'cache-control': 'no-store',
            'access-control-allow-origin': origin,
            'access-control-allow-methods': 'GET, POST, DELETE, OPTIONS',
            'access-control-allow-headers': 'Authorization, Content-Type',
            'access-control-max-age': '86400',
            vary: 'Origin',
        },
    });
}

function base64Url(bytes) {
    let binary = '';
    for (const byte of bytes) binary += String.fromCharCode(byte);
    return btoa(binary).replace(/=/g, '').replace(/\+/g, '-').replace(/\//g, '_');
}

function base64UrlText(value) {
    return base64Url(encoder.encode(value));
}

function decodeBase64UrlText(value) {
    const normalized = value.replace(/-/g, '+').replace(/_/g, '/');
    const binary = atob(normalized + '='.repeat((4 - normalized.length % 4) % 4));
    return new TextDecoder().decode(Uint8Array.from(binary, character => character.charCodeAt(0)));
}

function pemToBytes(pem) {
    const content = pem.replace(/-----BEGIN PRIVATE KEY-----|-----END PRIVATE KEY-----|\s/g, '');
    const binary = atob(content);
    return Uint8Array.from(binary, character => character.charCodeAt(0));
}

async function getFcmAccessToken(env) {
    if (cachedAccessToken && cachedTokenExpiry > Date.now() + 60_000) {
        return cachedAccessToken;
    }

    const serviceAccount = JSON.parse(env.FIREBASE_SERVICE_ACCOUNT_JSON);
    const issuedAt = Math.floor(Date.now() / 1000);
    const header = base64UrlText(JSON.stringify({ alg: 'RS256', typ: 'JWT' }));
    const claim = base64UrlText(JSON.stringify({
        iss: serviceAccount.client_email,
        scope: 'https://www.googleapis.com/auth/firebase.messaging',
        aud: 'https://oauth2.googleapis.com/token',
        iat: issuedAt,
        exp: issuedAt + 3600,
    }));
    const unsignedJwt = `${header}.${claim}`;
    const privateKey = await crypto.subtle.importKey(
        'pkcs8',
        pemToBytes(serviceAccount.private_key),
        { name: 'RSASSA-PKCS1-v1_5', hash: 'SHA-256' },
        false,
        ['sign'],
    );
    const signature = await crypto.subtle.sign(
        'RSASSA-PKCS1-v1_5',
        privateKey,
        encoder.encode(unsignedJwt),
    );
    const assertion = `${unsignedJwt}.${base64Url(new Uint8Array(signature))}`;
    const tokenResponse = await fetch('https://oauth2.googleapis.com/token', {
        method: 'POST',
        headers: { 'content-type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            grant_type: 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            assertion,
        }),
    });
    const tokenData = await tokenResponse.json();
    if (!tokenResponse.ok || !tokenData.access_token) {
        throw new Error(`Google OAuth failed (${tokenResponse.status}).`);
    }

    cachedAccessToken = tokenData.access_token;
    cachedTokenExpiry = Date.now() + Number(tokenData.expires_in || 3600) * 1000;
    return cachedAccessToken;
}

async function authorize(request, env) {
    const secret = env.SYNC_SECRET || '';
    const supplied = request.headers.get('authorization') || '';
    return secret.length >= 32 && supplied === `Bearer ${secret}`;
}

async function verifyBrowserTicket(request, env, expectedUserId, expectedTelegramChatId) {
    const authorization = request.headers.get('authorization') || '';
    const ticket = authorization.startsWith('Bearer ') ? authorization.slice(7) : '';
    const parts = ticket.split('.');
    if (parts.length !== 3) return false;

    try {
        const secret = env.SYNC_SECRET || '';
        if (secret.length < 32) return false;
        const key = await crypto.subtle.importKey(
            'raw', encoder.encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['verify'],
        );
        const signature = Uint8Array.from(
            atob(parts[2].replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - parts[2].length % 4) % 4)),
            character => character.charCodeAt(0),
        );
        const valid = await crypto.subtle.verify(
            'HMAC', key, signature, encoder.encode(`${parts[0]}.${parts[1]}`),
        );
        if (!valid) return false;

        const header = JSON.parse(decodeBase64UrlText(parts[0]));
        const claims = JSON.parse(decodeBase64UrlText(parts[1]));
        return header.alg === 'HS256'
            && claims.aud === 'mydaily-push-sync'
            && Number(claims.exp) > Math.floor(Date.now() / 1000)
            && String(claims.sub) === String(expectedUserId)
            && (claims.telegram_chat_id ?? null) === expectedTelegramChatId;
    } catch {
        return false;
    }
}

async function syncTask(request, env, taskId = null, origin = appOrigin) {
    if (!await authorize(request, env)) return json({ error: 'Unauthorized' }, 401, origin);

    if (request.method === 'DELETE') {
        if (!taskId) return json({ error: 'Task ID is required' }, 400, origin);
        await env.DB.batch([
            env.DB.prepare('DELETE FROM task_reminder_deliveries WHERE task_id = ?').bind(taskId),
            env.DB.prepare('DELETE FROM task_reminders WHERE task_id = ?').bind(taskId),
        ]);
        return json({ synced: true, removed: true }, 200, origin);
    }

    const data = await request.json();
    if (!data.task_id || !data.user_id || !data.title || !data.reminder_at || !data.target_url) {
        return json({ error: 'Invalid reminder payload' }, 422, origin);
    }
    const repeatType = ['once', 'every_minute', 'hourly', 'daily', 'weekly'].includes(data.repeat_type)
        ? data.repeat_type : 'once';

    const taskKey = String(data.task_id);
    await env.DB.prepare(`
        INSERT INTO task_reminders (task_id, user_id, title, reminder_at, repeat_type, target_url, completed_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, NULL, ?)
        ON CONFLICT(task_id) DO UPDATE SET
            user_id = excluded.user_id,
            title = excluded.title,
            reminder_at = excluded.reminder_at,
            repeat_type = excluded.repeat_type,
            target_url = excluded.target_url,
            completed_at = CASE
                WHEN task_reminders.reminder_at != excluded.reminder_at OR task_reminders.repeat_type != excluded.repeat_type THEN NULL
                ELSE task_reminders.completed_at
            END,
            updated_at = excluded.updated_at
    `).bind(
        taskKey, String(data.user_id), String(data.title),
        String(data.reminder_at), repeatType, String(data.target_url), new Date().toISOString(),
    ).run();
    return json({ synced: true }, 200, origin);
}

async function syncDevice(request, env, tokenHash = null, origin = appOrigin) {
    if (!await authorize(request, env)) return json({ error: 'Unauthorized' }, 401, origin);

    if (request.method === 'DELETE') {
        if (!tokenHash) return json({ error: 'Token hash is required' }, 400, origin);
        await env.DB.batch([
            env.DB.prepare('DELETE FROM task_reminder_deliveries WHERE token_hash = ?').bind(tokenHash),
            env.DB.prepare('DELETE FROM daily_digest_deliveries WHERE token_hash = ?').bind(tokenHash),
            env.DB.prepare('DELETE FROM push_devices WHERE token_hash = ?').bind(tokenHash),
        ]);
        return json({ synced: true, removed: true }, 200, origin);
    }

    const data = await request.json();
    if (!data.user_id || !data.token || !data.token_hash) {
        return json({ error: 'Invalid device payload' }, 422, origin);
    }

    await env.DB.prepare(`
        INSERT INTO push_devices (token_hash, user_id, token, updated_at)
        VALUES (?, ?, ?, ?)
        ON CONFLICT(token_hash) DO UPDATE SET
            user_id = excluded.user_id,
            token = excluded.token,
            updated_at = excluded.updated_at
    `).bind(
        String(data.token_hash), String(data.user_id), String(data.token), new Date().toISOString(),
    ).run();
    return json({ synced: true }, 200, origin);
}

async function syncSnapshot(request, env, corsOrigin = appOrigin) {
    const requestOrigin = request.headers.get('origin');
    if (!allowedOrigins(env).has(requestOrigin)) return json({ error: 'Origin not allowed' }, 403, corsOrigin);
    const data = await request.json();
    if (!data.user_id || !Array.isArray(data.reminders) || !Array.isArray(data.devices)
        || (data.daily_items !== undefined && !Array.isArray(data.daily_items))) {
        return json({ error: 'Invalid snapshot payload' }, 422, corsOrigin);
    }

    const userId = String(data.user_id);
    const telegramChatId = typeof data.telegram_chat_id === 'string'
        && /^-?\d{1,32}$/.test(data.telegram_chat_id)
        ? data.telegram_chat_id
        : null;
    const whatsappJid = typeof data.whatsapp_jid === 'string' && data.whatsapp_jid.trim().length > 0
        ? data.whatsapp_jid.trim().slice(0, 64)
        : null;

    const validReminders = data.reminders.filter(reminder =>
        reminder.task_id && reminder.title && reminder.reminder_at && reminder.target_url,
    ).map(reminder => ({
        ...reminder,
        repeat_type: ['once', 'every_minute', 'hourly', 'daily', 'weekly'].includes(reminder.repeat_type)
            ? reminder.repeat_type : 'once',
    }));
    const validDevices = data.devices.filter(device => device.token && device.token_hash);
    const taskIds = new Set(validReminders.map(reminder => String(reminder.task_id)));
    const tokenHashes = new Set(validDevices.map(device => String(device.token_hash)));

    const { results: existingReminders } = await env.DB.prepare(
        'SELECT task_id, reminder_at, repeat_type FROM task_reminders WHERE user_id = ?',
    ).bind(userId).all();
    const { results: existingDevices } = await env.DB.prepare(
        'SELECT token_hash FROM push_devices WHERE user_id = ?',
    ).bind(userId).all();
    const deletions = [];

    for (const row of existingReminders) {
        const taskId = String(row.task_id);
        if (!taskIds.has(taskId)) {
            deletions.push(env.DB.prepare('DELETE FROM task_reminder_deliveries WHERE task_id = ?').bind(taskId));
            deletions.push(env.DB.prepare(`
                DELETE FROM telegram_notification_deliveries
                WHERE user_id = ? AND notification_type = 'task_reminder' AND item_id = ?
            `).bind(userId, taskId));
            deletions.push(env.DB.prepare('DELETE FROM task_reminders WHERE task_id = ? AND user_id = ?').bind(taskId, userId));
        }
    }
    for (const row of existingDevices) {
        const tokenHash = String(row.token_hash);
        if (!tokenHashes.has(tokenHash)) {
            deletions.push(env.DB.prepare('DELETE FROM task_reminder_deliveries WHERE token_hash = ?').bind(tokenHash));
            deletions.push(env.DB.prepare('DELETE FROM daily_digest_deliveries WHERE token_hash = ?').bind(tokenHash));
            deletions.push(env.DB.prepare('DELETE FROM push_devices WHERE token_hash = ? AND user_id = ?').bind(tokenHash, userId));
        }
    }
    for (let offset = 0; offset < deletions.length; offset += 40) {
        await env.DB.batch(deletions.slice(offset, offset + 40));
    }

    const upserts = [];
    for (const reminder of validReminders) {
        const taskId = String(reminder.task_id);
        const current = existingReminders.find(row => String(row.task_id) === taskId);
        if (current && (String(current.reminder_at) !== String(reminder.reminder_at)
            || String(current.repeat_type || 'once') !== String(reminder.repeat_type))) {
            upserts.push(env.DB.prepare('DELETE FROM task_reminder_deliveries WHERE task_id = ?').bind(taskId));
            upserts.push(env.DB.prepare(`
                DELETE FROM telegram_notification_deliveries
                WHERE user_id = ? AND notification_type = 'task_reminder' AND item_id = ?
            `).bind(userId, taskId));
        }
        upserts.push(env.DB.prepare(`
            INSERT INTO task_reminders (task_id, user_id, title, reminder_at, repeat_type, target_url, completed_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, NULL, ?)
            ON CONFLICT(task_id) DO UPDATE SET
                user_id = excluded.user_id,
                title = excluded.title,
                reminder_at = excluded.reminder_at,
                repeat_type = excluded.repeat_type,
                target_url = excluded.target_url,
                completed_at = CASE
                    WHEN task_reminders.reminder_at != excluded.reminder_at OR task_reminders.repeat_type != excluded.repeat_type THEN NULL
                    ELSE task_reminders.completed_at
                END,
                updated_at = excluded.updated_at
        `).bind(
            taskId, userId, String(reminder.title), String(reminder.reminder_at), String(reminder.repeat_type),
            String(reminder.target_url), new Date().toISOString(),
        ));
    }
    for (const device of validDevices) {
        upserts.push(env.DB.prepare(`
            INSERT INTO push_devices (token_hash, user_id, token, updated_at)
            VALUES (?, ?, ?, ?)
            ON CONFLICT(token_hash) DO UPDATE SET
                user_id = excluded.user_id,
                token = excluded.token,
                updated_at = excluded.updated_at
        `).bind(String(device.token_hash), userId, String(device.token), new Date().toISOString()));
    }

    const dailyItems = (data.daily_items || []).filter(item =>
        item && ['task', 'mark', 'todo'].includes(item.type) && item.id && item.title
        && /^\d{4}-\d{2}-\d{2}$/.test(String(item.due_date)) && item.target_url,
    ).slice(0, 300).map(item => ({
        type: String(item.type),
        id: String(item.id),
        title: String(item.title).slice(0, 160),
        due_date: String(item.due_date),
        target_url: String(item.target_url).startsWith('/') ? String(item.target_url) : '/',
    }));
    upserts.push(env.DB.prepare(`
        INSERT INTO daily_digest_snapshots (user_id, items_json, telegram_chat_id, whatsapp_jid, updated_at)
        VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(user_id) DO UPDATE SET
            items_json = excluded.items_json,
            telegram_chat_id = excluded.telegram_chat_id,
            whatsapp_jid = COALESCE(excluded.whatsapp_jid, daily_digest_snapshots.whatsapp_jid),
            updated_at = excluded.updated_at
    `).bind(userId, JSON.stringify(dailyItems), telegramChatId, whatsappJid, new Date().toISOString()));

    for (let offset = 0; offset < upserts.length; offset += 40) {
        await env.DB.batch(upserts.slice(offset, offset + 40));
    }
    return json({ synced: true, reminders: validReminders.length, devices: validDevices.length, daily_items: dailyItems.length }, 200, corsOrigin);
}

async function sendReminder(env, reminder, device) {
    const accessToken = await getFcmAccessToken(env);
    const response = await fetch(
        `https://fcm.googleapis.com/v1/projects/${encodeURIComponent(env.FIREBASE_PROJECT_ID)}/messages:send`,
        {
            method: 'POST',
            headers: {
                authorization: `Bearer ${accessToken}`,
                'content-type': 'application/json',
            },
            body: JSON.stringify({
                message: {
                    token: device.token,
                    data: {
                        title: 'Pengingat tugas MyDaily',
                        body: `Waktunya mengerjakan: ${reminder.title}`,
                        url: reminder.target_url,
                    },
                    webpush: { headers: { Urgency: 'high' } },
                },
            }),
        },
    );

    if (response.ok) return 'sent';
    const responseBody = await response.json().catch(() => ({}));
    const errorCode = responseBody?.error?.details?.find(item => item.errorCode)?.errorCode;
    if (errorCode === 'UNREGISTERED' || response.status === 404) return 'unregistered';
    console.error('FCM rejected reminder', response.status, errorCode || 'unknown');
    return 'failed';
}

async function sendDailyDigest(env, userId, items, device) {
    const taskCount = items.filter(item => item.type === 'task').length;
    const markCount = items.filter(item => item.type === 'mark').length;
    const todoCount = items.filter(item => item.type === 'todo').length;
    const first = items.slice(0, 2).map(item => item.title).join(', ');
    const parts = [];
    if (taskCount) parts.push(`${taskCount} tugas`);
    if (todoCount) parts.push(`${todoCount} to-do`);
    if (markCount) parts.push(`${markCount} penanda`);
    const body = `Ada ${parts.join(' dan ')} aktif${first ? `. Berikutnya: ${first}` : ''}.`;
    const accessToken = await getFcmAccessToken(env);
    const response = await fetch(
        `https://fcm.googleapis.com/v1/projects/${encodeURIComponent(env.FIREBASE_PROJECT_ID)}/messages:send`,
        {
            method: 'POST',
            headers: { authorization: `Bearer ${accessToken}`, 'content-type': 'application/json' },
            body: JSON.stringify({
                message: {
                    token: device.token,
                    data: { title: 'Pengingat harian MyDaily', body, url: items[0]?.target_url || '/tasks' },
                    webpush: { headers: { Urgency: 'normal' } },
                },
            }),
        },
    );
    if (response.ok) return 'sent';
    const responseBody = await response.json().catch(() => ({}));
    const errorCode = responseBody?.error?.details?.find(item => item.errorCode)?.errorCode;
    if (errorCode === 'UNREGISTERED' || response.status === 404) return 'unregistered';
    console.error('FCM rejected daily digest', response.status, errorCode || 'unknown');
    return 'failed';
}

async function sendTelegramMessage(env, chatId, text) {
    if (!env.TELEGRAM_BOT_TOKEN || !chatId) return 'skipped';
    const response = await fetch(`https://api.telegram.org/bot${env.TELEGRAM_BOT_TOKEN}/sendMessage`, {
        method: 'POST',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify({ chat_id: chatId, text: text.slice(0, 4096), disable_web_page_preview: true }),
    });
    const result = await response.json().catch(() => ({}));
    return response.ok && result?.ok ? 'sent' : 'failed';
}

async function sendTelegramOnce(env, userId, type, itemId, deliveryKey, chatId, text) {
    if (!chatId) return 'skipped';
    const existing = await env.DB.prepare(`
        SELECT 1 FROM telegram_notification_deliveries
        WHERE user_id = ? AND notification_type = ? AND item_id = ? AND delivery_key = ?
        LIMIT 1
    `).bind(String(userId), type, String(itemId), String(deliveryKey)).first();
    if (existing) return 'skipped';

    const result = await sendTelegramMessage(env, chatId, text);
    if (result !== 'sent') return result;
    await env.DB.prepare(`
        INSERT OR IGNORE INTO telegram_notification_deliveries
            (user_id, notification_type, item_id, delivery_key, sent_at)
        VALUES (?, ?, ?, ?, ?)
    `).bind(String(userId), type, String(itemId), String(deliveryKey), new Date().toISOString()).run();
    return 'sent';
}

function jakartaClock(date) {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(date);
    return Object.fromEntries(parts.filter(part => part.type !== 'literal').map(part => [part.type, part.value]));
}

async function runDailyDigests(env, now) {
    const clock = jakartaClock(now);
    // Run once after 08:00 WIB; delivery keys prevent repeats for the local day.
    if (Number(clock.hour) < 8) return { sent: 0, failed: 0 };

    await env.DB.prepare(`
        DELETE FROM daily_digest_deliveries WHERE local_date < ?
    `).bind(`${clock.year}-${clock.month}-${clock.day}`).run();

    const { results: snapshots } = await env.DB.prepare(`
        SELECT user_id, items_json, telegram_chat_id, whatsapp_jid
        FROM daily_digest_snapshots
        WHERE updated_at >= ? OR telegram_chat_id IS NOT NULL OR whatsapp_jid IS NOT NULL
        ORDER BY updated_at DESC
        LIMIT 500
    `).bind(new Date(now.getTime() - 45 * 86_400_000).toISOString()).all();

    let sent = 0;
    let failed = 0;
    let telegramSent = 0;
    let telegramFailed = 0;
    let whatsappSent = 0;
    let whatsappFailed = 0;
    for (const snapshot of snapshots) {
        let items;
        try { items = JSON.parse(snapshot.items_json); } catch { continue; }
        if (!Array.isArray(items) || items.length === 0) continue;

        const todaysItems = items.filter(item =>
            ['task', 'todo'].includes(item.type) && item.due_date === `${clock.year}-${clock.month}-${clock.day}`,
        );
        if (snapshot.telegram_chat_id && todaysItems.length > 0) {
            const taskItems = todaysItems.filter(item => item.type === 'task');
            const todoItems = todaysItems.filter(item => item.type === 'todo');
            const lines = [`Pengingat MyDaily hari ini (${clock.day}-${clock.month}-${clock.year})`];
            for (const item of [...taskItems, ...todoItems].slice(0, 35)) {
                const command = item.type === 'todo' ? '/todo_done' : '/task_done';
                lines.push(`• ${item.type === 'todo' ? 'To-do' : 'Task'} #${item.id}: ${item.title} — ${command} ${item.id}`);
            }
            if (todaysItems.length > 35) lines.push(`... dan ${todaysItems.length - 35} item lainnya.`);
            try {
                const outcome = await sendTelegramOnce(
                    env,
                    snapshot.user_id,
                    'daily_digest',
                    'daily',
                    `${clock.year}-${clock.month}-${clock.day}`,
                    snapshot.telegram_chat_id,
                    lines.join('\n'),
                );
                if (outcome === 'sent') telegramSent++;
                else if (outcome === 'failed') telegramFailed++;
            } catch (error) {
                console.error('Telegram daily notification failed', snapshot.user_id, error?.message || 'unknown');
                telegramFailed++;
            }
        }

        if (snapshot.whatsapp_jid && todaysItems.length > 0) {
            const taskItems = todaysItems.filter(item => item.type === 'task');
            const todoItems = todaysItems.filter(item => item.type === 'todo');
            const waLines = [`Pengingat MyDaily hari ini (${clock.day}-${clock.month}-${clock.year})`];
            for (const item of [...taskItems, ...todoItems].slice(0, 35)) {
                const command = item.type === 'todo' ? 'TODO SELESAI' : 'TASK SELESAI';
                waLines.push(`• ${item.type === 'todo' ? 'To-do' : 'Task'} #${item.id}: ${item.title} — ${command} ${item.id}`);
            }
            if (todaysItems.length > 35) waLines.push(`... dan ${todaysItems.length - 35} item lainnya.`);
            try {
                await queueWhatsAppDailyDigest(env, {
                    userId: snapshot.user_id,
                    jid: snapshot.whatsapp_jid,
                    localDate: `${clock.year}-${clock.month}-${clock.day}`,
                    message: waLines.join('\n'),
                    nowMs: now.getTime(),
                });
            } catch (error) {
                console.error('WhatsApp daily digest queue failed', snapshot.user_id, error?.message || 'unknown');
            }
        }        

        const { results: devices } = await env.DB.prepare(
            'SELECT token_hash, token FROM push_devices WHERE user_id = ? LIMIT 20',
        ).bind(snapshot.user_id).all();
        for (const device of devices) {
            const delivered = await env.DB.prepare(
                'SELECT 1 FROM daily_digest_deliveries WHERE local_date = ? AND user_id = ? AND token_hash = ? LIMIT 1',
            ).bind(`${clock.year}-${clock.month}-${clock.day}`, snapshot.user_id, device.token_hash).first();
            if (delivered) continue;
            try {
                const result = await sendDailyDigest(env, snapshot.user_id, items, device);
                if (result === 'sent') {
                    await env.DB.prepare(`
                        INSERT OR IGNORE INTO daily_digest_deliveries (local_date, user_id, token_hash, sent_at)
                        VALUES (?, ?, ?, ?)
                    `).bind(`${clock.year}-${clock.month}-${clock.day}`, snapshot.user_id, device.token_hash, now.toISOString()).run();
                    sent++;
                } else if (result === 'unregistered') {
                    await env.DB.batch([
                        env.DB.prepare('DELETE FROM task_reminder_deliveries WHERE token_hash = ?').bind(device.token_hash),
                        env.DB.prepare('DELETE FROM daily_digest_deliveries WHERE token_hash = ?').bind(device.token_hash),
                        env.DB.prepare('DELETE FROM push_devices WHERE token_hash = ?').bind(device.token_hash),
                    ]);
                } else failed++;
            } catch (error) {
                console.error('Daily digest send error', snapshot.user_id, error?.message || 'unknown');
                failed++;
            }
        }
    }
    return { sent, failed, telegram_sent: telegramSent, telegram_failed: telegramFailed };
}

function dueOccurrenceAt(reminder, now) {
    const start = Date.parse(reminder.reminder_at);
    if (!Number.isFinite(start) || start > now.getTime()) return null;
    const intervals = {
        every_minute: 60_000,
        hourly: 3_600_000,
        daily: 86_400_000,
        weekly: 604_800_000,
    };
    const interval = intervals[reminder.repeat_type];
    if (!interval) return reminder.repeat_type === 'once' ? new Date(start).toISOString() : null;

    // Send only the latest due occurrence so a delayed cron does not emit a burst.
    const occurrence = start + Math.floor((now.getTime() - start) / interval) * interval;
    return new Date(occurrence).toISOString();
}

async function runScheduledReminders(env) {
    const now = new Date();
    const { results: reminders } = await env.DB.prepare(`
        SELECT task_id, user_id, title, reminder_at, repeat_type, target_url
        FROM task_reminders
        WHERE reminder_at <= ? AND completed_at IS NULL
        ORDER BY reminder_at
        LIMIT 25
    `).bind(now.toISOString()).all();

    let sent = 0;
    let failed = 0;
    let telegramSent = 0;
    let telegramFailed = 0;
    let whatsappSent = 0;
    let whatsappFailed = 0;

    for (const reminder of reminders) {
        const occurrenceAt = dueOccurrenceAt(reminder, now);
        if (!occurrenceAt) continue;

        const snapshot = await env.DB.prepare(
            'SELECT telegram_chat_id, whatsapp_jid FROM daily_digest_snapshots WHERE user_id = ? LIMIT 1',
        ).bind(reminder.user_id).first();
        const telegramChatId = snapshot?.telegram_chat_id || null;
        const whatsappJid = snapshot?.whatsapp_jid || null;

        // 1. WhatsApp masuk antrean D1 paling duluan (tidak menunggu OAuth/FCM/Telegram)
        let whatsappDelivered = !whatsappJid;
        if (whatsappJid) {
            try {
                const waOutcome = await queueWhatsAppTaskReminder(env, {
                    taskId: reminder.task_id,
                    occurrenceAt,
                    jid: whatsappJid,
                    title: reminder.title,
                    nowMs: now.getTime(),
                });
                whatsappDelivered = waOutcome === 'sent' || waOutcome === 'queued' || waOutcome === 'skipped';
                if (waOutcome === 'sent' || waOutcome === 'queued') whatsappSent++;
                else if (waOutcome === 'failed') whatsappFailed++;
            } catch (error) {
                console.error('WhatsApp task reminder failed', reminder.task_id, error?.message || 'unknown');
                whatsappFailed++;
            }
        }

        // 2. FCM Web Push
        const { results: devices } = await env.DB.prepare(
            'SELECT token_hash, token FROM push_devices WHERE user_id = ? LIMIT 20',
        ).bind(reminder.user_id).all();

        for (const device of devices) {
            const existing = await env.DB.prepare(
                'SELECT 1 FROM task_reminder_deliveries WHERE task_id = ? AND reminder_at = ? AND token_hash = ? LIMIT 1',
            ).bind(reminder.task_id, occurrenceAt, device.token_hash).first();
            if (existing) continue;

            try {
                const result = await sendReminder(env, reminder, device);
                if (result === 'sent') {
                    await env.DB.prepare(
                        'INSERT OR IGNORE INTO task_reminder_deliveries (task_id, reminder_at, token_hash, sent_at) VALUES (?, ?, ?, ?)',
                    ).bind(reminder.task_id, occurrenceAt, device.token_hash, new Date().toISOString()).run();
                    sent++;
                } else if (result === 'unregistered') {
                    await env.DB.batch([
                        env.DB.prepare('DELETE FROM task_reminder_deliveries WHERE token_hash = ?').bind(device.token_hash),
                        env.DB.prepare('DELETE FROM push_devices WHERE token_hash = ?').bind(device.token_hash),
                    ]);
                } else {
                    failed++;
                }
            } catch (error) {
                console.error('Reminder send error', reminder.task_id, error?.message || 'unknown');
                failed++;
            }
        }

        // 3. Telegram
        let telegramDelivered = !telegramChatId;
        if (telegramChatId) {
            try {
                const outcome = await sendTelegramOnce(
                    env,
                    reminder.user_id,
                    'task_reminder',
                    reminder.task_id,
                    occurrenceAt,
                    telegramChatId,
                    `⏰ Pengingat task MyDaily\n${reminder.title}\nSelesaikan lewat /task_done ${reminder.task_id}.`,
                );
                telegramDelivered = outcome === 'sent' || outcome === 'skipped';
                if (outcome === 'sent') telegramSent++;
                else if (outcome === 'failed') telegramFailed++;
            } catch (error) {
                console.error('Telegram task reminder failed', reminder.task_id, error?.message || 'unknown');
                telegramFailed++;
            }
        }

        if (reminder.repeat_type === 'once' && devices.length === 0 && telegramDelivered && whatsappDelivered) {
            await env.DB.prepare('UPDATE task_reminders SET completed_at = ? WHERE task_id = ?')
                .bind(new Date().toISOString(), reminder.task_id).run();
        } else if (reminder.repeat_type === 'once') {
            const { count } = await env.DB.prepare(
                'SELECT COUNT(*) AS count FROM task_reminder_deliveries WHERE task_id = ? AND reminder_at = ?',
            ).bind(reminder.task_id, occurrenceAt).first();
            if (Number(count) >= devices.length && telegramDelivered && whatsappDelivered) {
                await env.DB.prepare('UPDATE task_reminders SET completed_at = ? WHERE task_id = ?')
                    .bind(new Date().toISOString(), reminder.task_id).run();
            }
        }
    }

    return {
        checked: reminders.length,
        sent,
        failed,
        telegram_sent: telegramSent,
        telegram_failed: telegramFailed,
        whatsapp_sent: whatsappSent,
        whatsapp_failed: whatsappFailed,
    };
}

async function receiveTelegramUpdate(request, env, origin) {
    const secret = env.TELEGRAM_WEBHOOK_SECRET || '';
    const supplied = request.headers.get('X-Telegram-Bot-Api-Secret-Token') || '';
    if (!secret || supplied !== secret) {
        return json({ error: 'Unauthorized' }, 401, origin);
    }

    const declaredLength = Number(request.headers.get('content-length') || 0);
    if (declaredLength > 1_000_000) {
        return json({ error: 'Payload too large' }, 413, origin);
    }

    const body = await request.arrayBuffer();
    if (body.byteLength > 1_000_000) {
        return json({ error: 'Payload too large' }, 413, origin);
    }

    let update;
    try {
        update = JSON.parse(new TextDecoder().decode(body));
    } catch {
        return json({ error: 'Invalid JSON payload' }, 400, origin);
    }

    const message = update?.message;
    const updateId = update?.update_id;
    const chatId = message?.chat?.id;
    const text = typeof message?.text === 'string'
        ? message.text
        : (typeof message?.caption === 'string' ? message.caption : null);
    const media = extractTelegramMedia(message, updateId);
    if (
        !Number.isSafeInteger(updateId)
        || !Number.isSafeInteger(chatId)
        || message?.chat?.type !== 'private'
        || (text === null && media === null)
        || (typeof text === 'string' && text.length > 4096)
    ) {
        return json({ ok: true, queued: false }, 200, origin);
    }

    const pairingMatch = text?.match(/^\/start\s+(\d{8})$/iu);
    const syncSecret = env.SYNC_SECRET || '';
    const pairingCodeHmac = pairingMatch && syncSecret.length >= 32
        ? await hmacSha256Hex(syncSecret, await sha256Hex(pairingMatch[1]))
        : null;
    await env.DB.prepare(
        `INSERT OR IGNORE INTO telegram_pending_updates
            (update_id, chat_id, username, text, media_json, pairing_code_hmac, received_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)`,
    ).bind(
        String(updateId),
        String(chatId),
        typeof message.from?.username === 'string' ? message.from.username.slice(0, 64) : null,
        text ?? '',
        media ? JSON.stringify(media) : null,
        pairingCodeHmac,
        Math.floor(Date.now() / 1000),
    ).run();

    return json({ ok: true, queued: true }, 200, origin);
}

function extractTelegramMedia(message, updateId) {
    if (!message || typeof message !== 'object') return null;

    let file = null;
    let kind = null;
    if (message.document && typeof message.document === 'object') {
        file = message.document;
        kind = 'document';
    } else if (Array.isArray(message.photo) && message.photo.length > 0) {
        file = message.photo[message.photo.length - 1];
        kind = 'photo';
    } else if (message.video && typeof message.video === 'object') {
        file = message.video;
        kind = 'video';
    }

    if (!file || typeof file.file_id !== 'string' || file.file_id.length > 512) return null;
    const inferredExtension = kind === 'photo' ? 'jpg' : (kind === 'video' ? 'mp4' : '');
    return {
        file_id: file.file_id,
        file_name: typeof file.file_name === 'string'
            ? file.file_name.slice(0, 255)
            : (inferredExtension ? `telegram_${kind}_${updateId}.${inferredExtension}` : null),
        file_size: Number.isSafeInteger(file.file_size) && file.file_size >= 0 ? file.file_size : null,
        mime_type: typeof file.mime_type === 'string' ? file.mime_type.slice(0, 128) : null,
        kind,
    };
}

async function verifyTelegramTicket(request, env) {
    const authorization = request.headers.get('authorization') || '';
    const ticket = authorization.startsWith('Bearer ') ? authorization.slice(7) : '';
    const parts = ticket.split('.');
    if (parts.length !== 3) return null;

    try {
        const secret = env.SYNC_SECRET || '';
        if (secret.length < 32) return null;
        const key = await crypto.subtle.importKey(
            'raw', encoder.encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['verify'],
        );
        const signature = Uint8Array.from(
            atob(parts[2].replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - parts[2].length % 4) % 4)),
            character => character.charCodeAt(0),
        );
        const valid = await crypto.subtle.verify(
            'HMAC', key, signature, encoder.encode(`${parts[0]}.${parts[1]}`),
        );
        if (!valid) return null;

        const header = JSON.parse(decodeBase64UrlText(parts[0]));
        const claims = JSON.parse(decodeBase64UrlText(parts[1]));
        const now = Math.floor(Date.now() / 1000);
        const hasLinkedChat = typeof claims.chat_id === 'string' && /^\d{1,32}$/.test(claims.chat_id);
        const hasActivePairing = typeof claims.pairing_code_hmac === 'string'
            && /^[a-f0-9]{64}$/.test(claims.pairing_code_hmac)
            && Number(claims.pairing_expires_at) > now;

        return header.alg === 'HS256'
            && claims.aud === 'mydaily-telegram-sync'
            && typeof claims.sub === 'string'
            && claims.sub.length > 0
            && Number(claims.exp) > now
            && (hasLinkedChat || hasActivePairing)
            ? claims
            : null;
    } catch {
        return null;
    }
}

async function sha256Hex(value) {
    const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', encoder.encode(value)));
    return Array.from(digest, byte => byte.toString(16).padStart(2, '0')).join('');
}

async function hmacSha256Hex(secret, value) {
    const key = await crypto.subtle.importKey(
        'raw', encoder.encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign'],
    );
    const signature = new Uint8Array(await crypto.subtle.sign('HMAC', key, encoder.encode(value)));
    return Array.from(signature, byte => byte.toString(16).padStart(2, '0')).join('');
}

function ticketOwnsUpdate(claims, update) {
    if (claims.chat_id) return claims.chat_id === update.chat_id;
    return Number(claims.pairing_expires_at) > Math.floor(Date.now() / 1000)
        && claims.pairing_code_hmac === update.pairing_code_hmac;
}

async function signTelegramUpdate(update, claims, env) {
    const secret = env.SYNC_SECRET || '';
    const header = base64UrlText(JSON.stringify({ alg: 'HS256', typ: 'JWT' }));
    const payload = base64UrlText(JSON.stringify({
        aud: 'mydaily-telegram-update',
        sub: String(claims.sub),
        exp: Math.floor(Date.now() / 1000) + 180,
        update_id: String(update.update_id),
        chat_id: String(update.chat_id),
        claim_token: update.claim_token,
        text_hash: await sha256Hex(update.text || ''),
        media_hash: await sha256Hex(update.media_json || ''),
        username_hash: await sha256Hex(update.username || ''),
    }));
    const unsigned = `${header}.${payload}`;
    const key = await crypto.subtle.importKey(
        'raw', encoder.encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign'],
    );
    const signature = await crypto.subtle.sign('HMAC', key, encoder.encode(unsigned));

    return `${unsigned}.${base64Url(new Uint8Array(signature))}`;
}

async function pendingTelegramUpdates(request, env, origin) {
    const claims = await verifyTelegramTicket(request, env);
    if (!claims) return json({ error: 'Unauthorized' }, 401, origin);

    const now = Math.floor(Date.now() / 1000);
    const staleClaimBefore = now - 180;
    let candidates = [];
    if (claims.chat_id) {
        const result = await env.DB.prepare(
            `SELECT update_id, chat_id, username, text, media_json, reply_text
             FROM telegram_pending_updates
             WHERE chat_id = ? AND processed_at IS NULL
               AND (claimed_at IS NULL OR claimed_at <= ?)
             ORDER BY received_at LIMIT 10`,
        ).bind(claims.chat_id, staleClaimBefore).all();
        candidates = result.results || [];
    } else if (Number(claims.pairing_expires_at) > now) {
        const result = await env.DB.prepare(
            `SELECT update_id, chat_id, username, text, media_json, reply_text
             FROM telegram_pending_updates
             WHERE processed_at IS NULL AND text IS NOT NULL
               AND pairing_code_hmac = ?
               AND (claimed_at IS NULL OR claimed_at <= ?)
             ORDER BY received_at LIMIT 10`,
        ).bind(claims.pairing_code_hmac, staleClaimBefore).all();
        candidates = result.results || [];
    }

    if (candidates.length === 0) return json({ updates: [] }, 200, origin);
    const claimToken = crypto.randomUUID();
    await env.DB.batch(candidates.map(update => env.DB.prepare(
        `UPDATE telegram_pending_updates SET claim_token = ?, claimed_at = ?
         WHERE update_id = ? AND processed_at IS NULL
           AND (claimed_at IS NULL OR claimed_at <= ?)`,
    ).bind(claimToken, now, update.update_id, staleClaimBefore)));
    const claimed = await env.DB.prepare(
        `SELECT update_id, chat_id, username, text, media_json, reply_text, claim_token
         FROM telegram_pending_updates
         WHERE claim_token = ? AND processed_at IS NULL`,
    ).bind(claimToken).all();
    const updates = await Promise.all((claimed.results || []).map(async update => ({
        ...update,
        delivery_ticket: await signTelegramUpdate(update, claims, env),
    })));

    return json({ updates }, 200, origin);
}

async function downloadTelegramMedia(request, env, origin) {
    const claims = await verifyTelegramTicket(request, env);
    if (!claims?.chat_id) return json({ error: 'Unauthorized' }, 401, origin);

    let data;
    try {
        data = await request.json();
    } catch {
        return json({ error: 'Invalid JSON payload' }, 400, origin);
    }
    if (typeof data.update_id !== 'string' || !/^\d{1,20}$/.test(data.update_id)
        || typeof data.claim_token !== 'string' || data.claim_token.length > 128) {
        return json({ error: 'Invalid file request' }, 422, origin);
    }

    const update = await env.DB.prepare(
        `SELECT update_id, chat_id, media_json, pairing_code_hmac
         FROM telegram_pending_updates
         WHERE update_id = ? AND claim_token = ? AND processed_at IS NULL`,
    ).bind(data.update_id, data.claim_token).first();
    if (!update || !ticketOwnsUpdate(claims, update)) return json({ error: 'Update claim expired' }, 403, origin);

    let media;
    try {
        media = JSON.parse(update.media_json || 'null');
    } catch {
        return json({ error: 'Invalid queued media' }, 422, origin);
    }
    if (!media || typeof media.file_id !== 'string') return json({ error: 'No file is attached' }, 404, origin);
    if (Number(media.file_size) > 20 * 1024 * 1024) return json({ error: 'Telegram file limit is 20 MB' }, 413, origin);
    if (!env.TELEGRAM_BOT_TOKEN) return json({ error: 'Telegram bot token is not configured' }, 503, origin);

    let fileResult;
    try {
        const infoResponse = await fetch(`https://api.telegram.org/bot${env.TELEGRAM_BOT_TOKEN}/getFile`, {
            method: 'POST',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({ file_id: media.file_id }),
        });
        const info = await infoResponse.json();
        if (!infoResponse.ok || !info?.ok || typeof info.result?.file_path !== 'string') {
            console.error('Telegram getFile failed', infoResponse.status, info?.error_code || 'unknown');
            return json({ error: 'Telegram could not prepare this file for download' }, 502, origin);
        }
        if (Number(info.result.file_size) > 20 * 1024 * 1024) {
            return json({ error: 'Telegram file limit is 20 MB' }, 413, origin);
        }
        fileResult = await fetch(`https://api.telegram.org/file/bot${env.TELEGRAM_BOT_TOKEN}/${info.result.file_path}`);
    } catch {
        return json({ error: 'Telegram file is temporarily unavailable' }, 502, origin);
    }
    if (!fileResult.ok || !fileResult.body) return json({ error: 'Telegram file download failed' }, 502, origin);

    const contentType = typeof media.mime_type === 'string'
        && /^[a-z0-9.+-]+\/[a-z0-9.+-]+$/iu.test(media.mime_type)
        ? media.mime_type
        : 'application/octet-stream';
    return new Response(fileResult.body, {
        status: 200,
        headers: {
            'content-type': contentType,
            'cache-control': 'no-store',
            'access-control-allow-origin': origin,
            'access-control-allow-methods': 'GET, POST, DELETE, OPTIONS',
            'access-control-allow-headers': 'Authorization, Content-Type',
            'access-control-max-age': '86400',
            vary: 'Origin',
        },
    });
}

function telegramMessagePayload(reply) {
    const prefix = '__MYDAILY_TELEGRAM_REPLY_V1__:';
    if (typeof reply !== 'string' || !reply.startsWith(prefix)) return { text: reply };

    try {
        const encoded = reply.slice(prefix.length);
        const binary = atob(encoded);
        const bytes = Uint8Array.from(binary, character => character.charCodeAt(0));
        const payload = JSON.parse(new TextDecoder().decode(bytes));
        if (typeof payload?.text !== 'string') return { text: reply };
        return {
            text: payload.text,
            ...(payload.reply_markup && typeof payload.reply_markup === 'object'
                ? { reply_markup: payload.reply_markup }
                : {}),
        };
    } catch {
        return { text: reply };
    }
}

async function completeTelegramUpdate(request, env, origin) {
    const claims = await verifyTelegramTicket(request, env);
    if (!claims) return json({ error: 'Unauthorized' }, 401, origin);

    let data;
    try {
        data = await request.json();
    } catch {
        return json({ error: 'Invalid JSON payload' }, 400, origin);
    }
    if (
        typeof data.update_id !== 'string'
        || !/^\d{1,20}$/.test(data.update_id)
        || typeof data.claim_token !== 'string'
        || data.claim_token.length > 128
        || (data.reply !== null && typeof data.reply !== 'string')
        || (typeof data.reply === 'string' && data.reply.length > 4096)
    ) {
        return json({ error: 'Invalid completion payload' }, 422, origin);
    }

    const update = await env.DB.prepare(
        `SELECT update_id, chat_id, text, reply_text, pairing_code_hmac, media_json
         FROM telegram_pending_updates
         WHERE update_id = ? AND claim_token = ? AND processed_at IS NULL`,
    ).bind(data.update_id, data.claim_token).first();
    if (!update) return json({ error: 'Update claim expired' }, 409, origin);
    if (!ticketOwnsUpdate(claims, update)) return json({ error: 'Forbidden' }, 403, origin);

    const reply = typeof data.reply === 'string' ? data.reply : update.reply_text;
    if (typeof reply === 'string' && reply.length > 0) {
        if (!env.TELEGRAM_BOT_TOKEN) {
            await env.DB.prepare(
                'UPDATE telegram_pending_updates SET claim_token = NULL, claimed_at = NULL WHERE update_id = ?',
            ).bind(data.update_id).run();
            return json({ error: 'Telegram bot token is not configured in the Worker' }, 503, origin);
        }

        await env.DB.prepare(
            'UPDATE telegram_pending_updates SET reply_text = ? WHERE update_id = ? AND claim_token = ?',
        ).bind(reply, data.update_id, data.claim_token).run();
        let response;
        let result;
        try {
            const message = telegramMessagePayload(reply);
            response = await fetch(`https://api.telegram.org/bot${env.TELEGRAM_BOT_TOKEN}/sendMessage`, {
                method: 'POST',
                headers: { 'content-type': 'application/json' },
                body: JSON.stringify({ chat_id: update.chat_id, ...message }),
            });
            result = await response.json();
        } catch {
            await env.DB.prepare(
                'UPDATE telegram_pending_updates SET claim_token = NULL, claimed_at = NULL WHERE update_id = ?',
            ).bind(data.update_id).run();
            return json({ error: 'Telegram API is temporarily unavailable' }, 502, origin);
        }
        if (!response.ok || !result?.ok) {
            await env.DB.prepare(
                'UPDATE telegram_pending_updates SET claim_token = NULL, claimed_at = NULL WHERE update_id = ?',
            ).bind(data.update_id).run();
            console.error('Telegram sendMessage failed', response.status, result?.error_code || 'unknown');
            return json({ error: 'Telegram could not send the reply' }, 502, origin);
        }
    }

    await env.DB.prepare(
        `UPDATE telegram_pending_updates
         SET processed_at = ?, chat_id = NULL, username = NULL, text = NULL, media_json = NULL,
             reply_text = NULL, pairing_code_hmac = NULL, claim_token = NULL, claimed_at = NULL
         WHERE update_id = ? AND claim_token = ?`,
    ).bind(Math.floor(Date.now() / 1000), data.update_id, data.claim_token).run();

    return json({ completed: true }, 200, origin);
}

async function sendTelegramTestNotification(request, env, origin) {
    const claims = await verifyTelegramTicket(request, env);
    if (!claims) return json({ error: 'Unauthorized' }, 401, origin);
    if (!claims.chat_id) return json({ error: 'Telegram account is not linked' }, 403, origin);

    try {
        const result = await sendTelegramMessage(
            env,
            claims.chat_id,
            '✅ Notifikasi uji MyDaily berhasil. Notifikasi task dan to-do akan dikirim ke chat ini.',
        );
        if (result !== 'sent') return json({ error: 'Telegram gagal mengirim notifikasi uji' }, 502, origin);
        return json({ sent: true }, 200, origin);
    } catch (error) {
        console.error('Telegram test notification failed', error?.message || 'unknown');
        return json({ error: 'Telegram gagal mengirim notifikasi uji' }, 502, origin);
    }
}

async function cleanupTelegramUpdates(env) {
    const cutoff = Math.floor(Date.now() / 1000) - 7 * 24 * 60 * 60;
    await env.DB.prepare('DELETE FROM telegram_pending_updates WHERE received_at < ?')
        .bind(cutoff).run();
}

const arknightsMonths = {
    january: 0,
    february: 1,
    march: 2,
    april: 3,
    may: 4,
    june: 5,
    july: 6,
    august: 7,
    september: 8,
    october: 9,
    november: 10,
    december: 11,
};

function decodeHtmlEntities(value) {
    return value
        .replace(/&nbsp;/gi, ' ')
        .replace(/&ndash;/gi, '–')
        .replace(/&mdash;/gi, '—')
        .replace(/&amp;/gi, '&')
        .replace(/&quot;/gi, '"')
        .replace(/&#039;|&apos;/gi, "'")
        .replace(/&#x([0-9a-f]+);/gi, (_, hex) => String.fromCodePoint(parseInt(hex, 16)))
        .replace(/&#(\d+);/g, (_, decimal) => String.fromCodePoint(parseInt(decimal, 10)));
}

function stripHtml(value) {
    return decodeHtmlEntities(String(value || '').replace(/<[^>]*>/g, ' '))
        .replace(/\s+/g, ' ')
        .trim();
}

function parseArknightsDate(value, utcOffset) {
    const dateMatch = value.match(/^([A-Za-z]+) (\d{1,2}), (\d{4}), (\d{2}):(\d{2})$/);
    const offsetMatch = utcOffset.match(/^UTC([+-])(\d{1,2})$/);
    if (!dateMatch || !offsetMatch) return null;

    const month = arknightsMonths[dateMatch[1].toLowerCase()];
    if (month === undefined) return null;
    const offsetHours = Number(offsetMatch[2]) * (offsetMatch[1] === '+' ? 1 : -1);
    const utcTimestamp = Date.UTC(
        Number(dateMatch[3]),
        month,
        Number(dateMatch[2]),
        Number(dateMatch[4]),
        Number(dateMatch[5]),
    ) - offsetHours * 3_600_000;

    return new Date(utcTimestamp).toISOString();
}

function extractArknightsDurations(content) {
    const text = stripHtml(content);
    const pattern = /(EVENT STAGES DURATION|DURATION)\s*:?\s*([A-Za-z]+ \d{1,2}, \d{4}, \d{2}:\d{2})\s*(?:[–-]\s*([A-Za-z]+ \d{1,2}, \d{4}, \d{2}:\d{2}))?\s*\(UTC([+-]\d{1,2})\)/gi;
    const durations = [];
    let match;

    while ((match = pattern.exec(text)) !== null) {
        if (!match[3]) continue;
        const startsAt = parseArknightsDate(match[2], `UTC${match[4]}`);
        const endsAt = parseArknightsDate(match[3], `UTC${match[4]}`);
        if (!startsAt || !endsAt) continue;

        durations.push({
            label: match[1].toLowerCase(),
            starts_at: startsAt,
            ends_at: endsAt,
        });
    }

    return durations;
}

function nextArknightsReset(now) {
    const resetAt = Date.UTC(
        now.getUTCFullYear(),
        now.getUTCMonth(),
        now.getUTCDate(),
        11,
    );
    const nextReset = now.getTime() >= resetAt
        ? resetAt + 86_400_000
        : resetAt;

    return new Date(nextReset).toISOString();
}

function parseArknightsRows(rows, now) {
    const events = [];
    const nowTimestamp = now.getTime();

    for (const row of rows || []) {
        if (!row || !['event', 'contest'].includes(String(row.type || '').toLowerCase())) continue;
        const durations = extractArknightsDurations(row.content);
        const description = stripHtml(row.content).slice(0, 180);
        const seenDurations = new Set();

        durations.forEach((duration, index) => {
            const start = Date.parse(duration.starts_at);
            const end = Date.parse(duration.ends_at);
            if (!Number.isFinite(start) || !Number.isFinite(end) || start > nowTimestamp || end <= nowTimestamp) return;
            const durationKey = `${duration.starts_at}|${duration.ends_at}`;
            if (seenDurations.has(durationKey)) return;
            seenDurations.add(durationKey);

            events.push({
                id: `arknights-${row.id}-${index}`,
                type: 'event',
                title: String(row.title || 'Arknights Event'),
                description: duration.label === 'event stages duration'
                    ? `Event stages · ${description}`
                    : `Jadwal event · ${description}`,
                starts_at: duration.starts_at,
                ends_at: duration.ends_at,
                source: 'arknights.global',
            });
        });
    }

    events.sort((left, right) => Date.parse(left.ends_at) - Date.parse(right.ends_at));

    return [
        ...events,
        {
            id: 'arknights-daily-reset',
            type: 'mission',
            title: 'Daily Mission Reset',
            description: 'Reset misi harian Arknights (04:00 UTC-7).',
            starts_at: now.toISOString(),
            ends_at: nextArknightsReset(now),
            source: 'local_schedule',
        },
    ];
}

async function readArknightsCache(env) {
    try {
        const cache = await env.DB.prepare(
            'SELECT payload_json, updated_at FROM arknights_news_cache WHERE cache_key = ?',
        ).bind('latest').first();
        if (!cache) return null;

        return {
            payload: JSON.parse(cache.payload_json),
            updatedAt: Date.parse(cache.updated_at),
        };
    } catch (error) {
        console.error('Arknights cache read failed', error?.message || 'unknown');
        return null;
    }
}

async function cacheArknightsPayload(env, payload) {
    try {
        await env.DB.prepare(`
            INSERT INTO arknights_news_cache (cache_key, payload_json, updated_at)
            VALUES (?, ?, ?)
            ON CONFLICT(cache_key) DO UPDATE SET
                payload_json = excluded.payload_json,
                updated_at = excluded.updated_at
        `).bind('latest', JSON.stringify(payload), payload.updated_at).run();
    } catch (error) {
        console.error('Arknights cache write failed', error?.message || 'unknown');
    }
}

async function fetchArknightsPayload(env) {
    const cached = await readArknightsCache(env);
    const now = new Date();
    const cacheFresh = cached
        && Number.isFinite(cached.updatedAt)
        && now.getTime() - cached.updatedAt < 15 * 60_000;

    if (cacheFresh) {
        return { ...cached.payload, stale: false };
    }

    try {
        const response = await fetch(
            'https://arknights.global/api/resource/news/list?index=1&size=20&type=latest',
            { headers: { accept: 'application/json' } },
        );
        if (!response.ok) throw new Error(`Arknights API returned ${response.status}.`);

        const data = await response.json();
        if (data?.code !== 0 || !Array.isArray(data?.data?.rows)) {
            throw new Error('Arknights API returned an invalid payload.');
        }

        const payload = {
            items: parseArknightsRows(data.data.rows, now),
            source: 'arknights.global',
            updated_at: now.toISOString(),
            stale: false,
        };
        await cacheArknightsPayload(env, payload);

        return payload;
    } catch (error) {
        console.error('Arknights API fetch failed', error?.message || 'unknown');
        if (cached?.payload) {
            return {
                ...cached.payload,
                stale: true,
                cache_updated_at: new Date(cached.updatedAt).toISOString(),
            };
        }
        throw error;
    }
}

async function syncGameRoutines(request, env, origin = appOrigin) {
    if (!await authorize(request, env)) return json({ error: 'Unauthorized' }, 401, origin);

    const data = await request.json();
    if (!data.user_id || !Array.isArray(data.routines)) {
        return json({ error: 'Invalid game routines payload' }, 422, origin);
    }

    const userId = String(data.user_id);
    const routines = data.routines.filter(r =>
        r && typeof r.game_key === 'string'
        && ['daily', 'weekly'].includes(r.routine_key)
    ).map(r => ({
        game_key: r.game_key,
        routine_key: r.routine_key,
        reset_period: String(r.reset_period || ''),
        is_completed: Boolean(r.is_completed),
    }));

    await env.DB.prepare(`
        INSERT INTO daily_digest_snapshots (user_id, items_json, game_routines_json, updated_at)
        VALUES (?, '[]', ?, ?)
        ON CONFLICT(user_id) DO UPDATE SET
            game_routines_json = excluded.game_routines_json,
            updated_at = excluded.updated_at
    `).bind(userId, JSON.stringify(routines), new Date().toISOString()).run();

    return json({ synced: true, count: routines.length }, 200, origin);
}

async function arknightsGameData(env, origin) {
    try {
        return json(await fetchArknightsPayload(env), 200, origin);
    } catch {
        return json({ error: 'Arknights API is temporarily unavailable' }, 502, origin);
    }
}

const GAME_REMINDER_RULES = {
    arknights: { label: 'Arknights', resetHour: 18 },
    endfield: { label: 'Endfield', resetHour: 3 },
    starrail: { label: 'Star Rail', resetHour: 3 },
    'silver-palace': { label: 'Silver Palace', resetHour: 3 },
    'fgo-na': { label: 'FGO NA', resetHour: 11 },
};

function jakartaWeekday(date) {
    return new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Jakarta',
        weekday: 'short',
    }).format(date); // 'Mon', 'Tue', dst.
}

function gamePeriodKey(now, resetHour, isWeekly) {
    // Hitung periode WIB yang sedang berjalan tepat saat H-1 jam sebelum reset
    const wib = new Date(now.getTime() + 7 * 3_600_000);
    const utcHour = wib.getUTCHours();
    if (utcHour < resetHour) {
        wib.setUTCDate(wib.getUTCDate() - 1);
    }
    const y = wib.getUTCFullYear();
    const m = String(wib.getUTCMonth() + 1).padStart(2, '0');
    const d = String(wib.getUTCDate()).padStart(2, '0');
    if (!isWeekly) return `${y}${m}${d}`;

    // ISO week sederhana (selaras dengan Carbon::format('oW'))
    const temp = new Date(Date.UTC(wib.getUTCFullYear(), wib.getUTCMonth(), wib.getUTCDate()));
    const dayNum = temp.getUTCDay() || 7;
    temp.setUTCDate(temp.getUTCDate() + 4 - dayNum);
    const yearStart = new Date(Date.UTC(temp.getUTCFullYear(), 0, 1));
    const weekNo = Math.ceil((((temp - yearStart) / 86_400_000) + 1) / 7);
    return `${temp.getUTCFullYear()}${String(weekNo).padStart(2, '0')}`;
}

async function runGameRoutineReminders(env, now = new Date()) {
    const clock = jakartaClock(now);
    const currentHour = Number(clock.hour);
    const isMonday = jakartaWeekday(now) === 'Mon';

    const targetGames = Object.entries(GAME_REMINDER_RULES)
        .filter(([, rule]) => currentHour === rule.resetHour - 1);

    if (targetGames.length === 0) return { checked: 0, queued: 0 };

    const { results: snapshots } = await env.DB.prepare(`
        SELECT user_id, telegram_chat_id, whatsapp_jid, game_routines_json
        FROM daily_digest_snapshots
        WHERE (whatsapp_jid IS NOT NULL OR telegram_chat_id IS NOT NULL)
    `).all();

    let queued = 0;
    for (const snapshot of snapshots || []) {
        let routines = [];
        try { routines = JSON.parse(snapshot.game_routines_json || '[]'); } catch { routines = []; }
        if (!Array.isArray(routines)) routines = [];

        const pendingLines = [];
        const keys = [];

        for (const [gameKey, rule] of targetGames) {
            const dailyPeriod = gamePeriodKey(now, rule.resetHour, false);
            const dailyRow = routines.find(r => r.game_key === gameKey && r.routine_key === 'daily');
            const dailyDone = Boolean(dailyRow && dailyRow.reset_period === dailyPeriod && dailyRow.is_completed);
            if (!dailyDone) {
                pendingLines.push(`• ${rule.label} — Daily (reset ${String(rule.resetHour).padStart(2, '0')}.00 WIB)\n  game selesai ${gameKey} daily`);
                keys.push(`${gameKey}:daily:${dailyPeriod}`);
            }

            if (isMonday) {
                const weeklyPeriod = gamePeriodKey(now, rule.resetHour, true);
                const weeklyRow = routines.find(r => r.game_key === gameKey && r.routine_key === 'weekly');
                const weeklyDone = Boolean(weeklyRow && weeklyRow.reset_period === weeklyPeriod && weeklyRow.is_completed);
                if (!weeklyDone) {
                    pendingLines.push(`• ${rule.label} — Weekly (reset ${String(rule.resetHour).padStart(2, '0')}.00 WIB)\n  game selesai ${gameKey} weekly`);
                    keys.push(`${gameKey}:weekly:${weeklyPeriod}`);
                }
            }
        }

        if (pendingLines.length === 0) continue;

        const message = `⏰ Sisa 1 jam sebelum reset game!\n${pendingLines.join('\n')}`;
        const deliveryKey = `${clock.year}${clock.month}${clock.day}-${currentHour}`;

        if (snapshot.whatsapp_jid) {
            const messageId = `game:${snapshot.user_id}:${deliveryKey}`;
            const nowMs = now.getTime();
            const res = await env.DB.prepare(`
                INSERT OR IGNORE INTO whatsapp_pending_messages
                (message_id, sender, jid, text, received_at, processed_at, reply_text)
                VALUES (?1, ?2, ?3, '', ?4, ?4, ?5)
            `).bind(messageId, String(snapshot.user_id), snapshot.whatsapp_jid, nowMs, message).run();
            if (res.meta?.changes > 0) queued++;
        }

        if (snapshot.telegram_chat_id) {
            await sendTelegramOnce(
                env,
                snapshot.user_id,
                'game_reminder',
                `hour-${currentHour}`,
                deliveryKey,
                snapshot.telegram_chat_id,
                message,
            );
        }
    }

    return { checked: (snapshots || []).length, queued };
}

export default {
    async fetch(request, env) {
        const url = new URL(request.url);
            if (url.pathname.startsWith('/whatsapp/')) {
            const waResponse = await handleWhatsAppRelay(request, env, url);
            if (url.pathname === '/sync/game-routines' && request.method === 'POST') {
                return syncGameRoutines(request, env, corsOrigin);
            }
            if (waResponse) return waResponse;
            }
            if (url.pathname === '/privacy') {
            return new Response(
                `<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Kebijakan Privasi - Ayrus</title></head><body style="font-family:sans-serif;max-width:640px;margin:40px auto;padding:0 16px;line-height:1.6"><h1>Kebijakan Privasi Ayrus (MyDaily Bot)</h1><p>Ayrus adalah bot asisten WhatsApp pribadi yang terhubung dengan aplikasi MyDaily.</p><p>Pesan yang dikirimkan hanya diproses untuk menjalankan perintah to-do, tugas, pencatatan keuangan, dan percakapan pengguna. Data antrean sementara dihapus otomatis secara berkala.</p><p>Kontak: adipatisuryadimyati@gmail.com</p></body></html>`,
                { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
            );
            }
        const waCloudRes = await handleWhatsAppCloudWebhook(request, env, url);
            if (waCloudRes) return waCloudRes;
        const origin = request.headers.get('origin');
        const origins = allowedOrigins(env);
        const corsOrigin = origin && origins.has(origin) ? origin : appOrigin;
        if (request.method === 'OPTIONS') {
            if (!origin || !origins.has(origin)) return json({ error: 'Origin not allowed' }, 403);
            return new Response(null, {
                status: 204,
                headers: {
                    'access-control-allow-origin': origin,
                    'access-control-allow-methods': 'GET, POST, DELETE, OPTIONS',
                    'access-control-allow-headers': 'Authorization, Content-Type',
                    'access-control-max-age': '86400',
                    vary: 'Origin',
                },
            });
        }
        if (origin && !origins.has(origin)) return json({ error: 'Origin not allowed' }, 403);
        if (url.pathname === '/health' && request.method === 'GET') {
            return json({ ok: true, service: 'mydaily-push-reminders' }, 200, corsOrigin);
        }
        if (url.pathname === '/games/arknights' && request.method === 'GET') {
            return arknightsGameData(env, corsOrigin);
        }
        if (url.pathname === '/telegram/webhook' && request.method === 'POST') {
            return receiveTelegramUpdate(request, env, corsOrigin);
        }
        if (url.pathname === '/telegram/pending' && request.method === 'GET') {
            return pendingTelegramUpdates(request, env, corsOrigin);
        }
        if (url.pathname === '/telegram/file' && request.method === 'POST') {
            return downloadTelegramMedia(request, env, corsOrigin);
        }
        if (url.pathname === '/telegram/complete' && request.method === 'POST') {
            return completeTelegramUpdate(request, env, corsOrigin);
        }
        if (url.pathname === '/telegram/test-notification' && request.method === 'POST') {
            return sendTelegramTestNotification(request, env, corsOrigin);
        }
        if (url.pathname === '/sync/task' && request.method === 'POST') {
            return syncTask(request, env, null, corsOrigin);
        }
        const taskDelete = url.pathname.match(/^\/sync\/task\/([0-9]+)$/);
        if (taskDelete && request.method === 'DELETE') {
            return syncTask(request, env, taskDelete[1], corsOrigin);
        }
        if (url.pathname === '/sync/device' && request.method === 'POST') {
            return syncDevice(request, env, null, corsOrigin);
        }
        if (url.pathname === '/sync/snapshot' && request.method === 'POST') {
            return syncSnapshot(request, env, corsOrigin);
        }
        if (url.pathname === '/sync/game-routines' && request.method === 'POST') {
            return syncGameRoutines(request, env, corsOrigin);
        }
        const deviceDelete = url.pathname.match(/^\/sync\/device\/([a-f0-9]{64})$/);
        if (deviceDelete && request.method === 'DELETE') {
            return syncDevice(request, env, deviceDelete[1], corsOrigin);
        }
        return json({ error: 'Not found' }, 404, corsOrigin);
    },



    async scheduled(event, env, ctx) {
        ctx.waitUntil((async () => {
            try {
                await cleanupTelegramUpdates(env);
                if (event.cron === '0 1 * * *') {
                    const dailyDigests = await runDailyDigests(env, new Date());
                    console.log('Daily digest summary', JSON.stringify(dailyDigests));
                    return;
                }

                await cleanupWhatsAppMessages(env);

                const reminders = await runScheduledReminders(env);
                console.log('Task reminder summary', JSON.stringify(reminders));

                const gameReminders = await runGameRoutineReminders(env, new Date());
                console.log('Game reminder summary', JSON.stringify(gameReminders));
                
            } catch (error) {
                console.error('Scheduled push run failed', error?.message || 'unknown');
                throw error;
            }
        })());
    },
};

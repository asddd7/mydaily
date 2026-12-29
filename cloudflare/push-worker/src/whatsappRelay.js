import { sendWhatsAppCloudText } from './whatsappCloud.js';

const CLAIM_TTL_MS = 180_000; // 3 menit

const CORS_HEADERS = {
  'Access-Control-Allow-Origin': '*',
  'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
  'Access-Control-Allow-Headers': 'Authorization, Content-Type',
};

function json(data, status = 200) {
  return new Response(JSON.stringify(data), {
    status,
    headers: {
      'Content-Type': 'application/json',
      'Cache-Control': 'no-store',
      ...CORS_HEADERS,
    },
  });
}

function timingSafeEqual(a, b) {
  if (typeof a !== 'string' || typeof b !== 'string' || a.length !== b.length) {
    return false;
  }
  let diff = 0;
  for (let i = 0; i < a.length; i++) {
    diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  }
  return diff === 0;
}

function getBearer(request) {
  const auth = request.headers.get('Authorization') || '';
  return auth.startsWith('Bearer ') ? auth.slice(7).trim() : '';
}

function isBotAuthorized(request, env) {
  const expected = env.WA_BOT_TOKEN;
  const provided = getBearer(request);
  return Boolean(expected) && timingSafeEqual(provided, expected);
}

function base64UrlToBytes(input) {
  const padded = input.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(input.length / 4) * 4, '=');
  const binary = atob(padded);
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
  return bytes;
}

async function verifySyncTicket(token, secret) {
  if (!token || !secret) return false;
  const parts = token.split('.');
  if (parts.length !== 3) return false;

  const [headerB64, payloadB64, sigB64] = parts;
  const key = await crypto.subtle.importKey(
    'raw',
    new TextEncoder().encode(secret),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['verify']
  );

  const valid = await crypto.subtle.verify(
    'HMAC',
    key,
    base64UrlToBytes(sigB64),
    new TextEncoder().encode(`${headerB64}.${payloadB64}`)
  );
  if (!valid) return false;

  try {
    const payload = JSON.parse(new TextDecoder().decode(base64UrlToBytes(payloadB64)));
    const nowSec = Math.floor(Date.now() / 1000);
    return payload.aud === 'mydaily-whatsapp-sync' && Number(payload.exp) > nowSec;
  } catch {
    return false;
  }
}

async function isSyncAuthorized(request, env) {
  const provided = getBearer(request);
  if (!provided || !env.SYNC_SECRET) return false;
  if (timingSafeEqual(provided, env.SYNC_SECRET)) return true;
  return await verifySyncTicket(provided, env.SYNC_SECRET);
}

async function forwardToLaravel(env, { messageId, sender, text }) {
  const baseUrl = (env.LARAVEL_API_URL || 'https://mydaily.ethiodeploy.app').replace(/\/$/, '');
  const token = env.WA_BOT_TOKEN;
  if (!baseUrl || !token) return null;

  try {
    const res = await fetch(`${baseUrl}/api/bot/message`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        Authorization: `Bearer ${token}`,
      },
      body: JSON.stringify({
        message_id: messageId,
        sender,
        body: text,
      }),
      signal: AbortSignal.timeout(15_000),
    });

    if (!res.ok) {
      console.error('[LARAVEL API ERROR]', res.status, await res.text().catch(() => ''));
      return null;
    }

    const data = await res.json().catch(() => null);
    if (!data?.success) return null;
    return data.reply ? String(data.reply).slice(0, 4096) : null;
  } catch (err) {
    console.error('[LARAVEL API FAIL]', err?.message || err);
    return null;
  }
}

export async function handleWhatsAppRelay(request, env, url) {
  const path = url.pathname;
  const method = request.method;
  const now = Date.now();

  if (method === 'OPTIONS') {
    return new Response(null, { status: 204, headers: CORS_HEADERS });
  }

  // 1. Dipanggil ayrus saat ada pesan WA masuk
  if (method === 'POST' && path === '/whatsapp/inbound') {
    if (!isBotAuthorized(request, env)) {
      return json({ success: false, message: 'Unauthorized' }, 401);
    }

    let body;
    try {
      body = await request.json();
    } catch {
      return json({ success: false, message: 'Invalid JSON' }, 400);
    }

    const messageId = String(body.message_id || '').trim();
    const sender = String(body.sender || '').trim();
    const jid = String(body.jid || '').trim();
    const text = String(body.text || '').trim().slice(0, 4096);

    if (!messageId || !sender || !jid || !text) {
      return json({ success: false, message: 'Field tidak lengkap.' }, 400);
    }

    await env.DB.prepare(
      `INSERT OR IGNORE INTO whatsapp_pending_messages
       (message_id, sender, jid, text, received_at)
       VALUES (?1, ?2, ?3, ?4, ?5)`
    )
      .bind(messageId, sender, jid, text, now)
      .run();

    // Langsung tembak API Laravel di EthioDeploy (tanpa tunggu tab browser terbuka)
    const reply = await forwardToLaravel(env, { messageId, sender, text });
    if (reply) {
      await env.DB.prepare(
        `UPDATE whatsapp_pending_messages
         SET processed_at = ?1, reply_text = ?2, claim_token = NULL, claimed_at = NULL
         WHERE message_id = ?3`
      )
        .bind(Date.now(), reply, messageId)
        .run();

      if (jid.startsWith('cloud:')) {
        const ok = await sendWhatsAppCloudText(env, jid.slice(6), reply);
        if (ok) {
          await env.DB.prepare(
            `UPDATE whatsapp_pending_messages SET sent_at = ?1, text = '', reply_text = NULL WHERE message_id = ?2`
          )
            .bind(Date.now(), messageId)
            .run();
        }
      }
    }

    return json({ success: true, queued: true, processed: Boolean(reply) });
  }

  // 2. Dipanggil ayrus untuk mengambil balasan yang siap dikirim ke WA
  if (method === 'GET' && path === '/whatsapp/outbox') {
    if (!isBotAuthorized(request, env)) {
      return json({ success: false, message: 'Unauthorized' }, 401);
    }

    const { results } = await env.DB.prepare(
      `SELECT message_id, sender, jid, reply_text
       FROM whatsapp_pending_messages
       WHERE processed_at IS NOT NULL
         AND reply_text IS NOT NULL
         AND sent_at IS NULL
         AND jid NOT LIKE 'cloud:%'
       ORDER BY processed_at ASC
       LIMIT 10`
    ).all();

    return json({ success: true, items: results || [] });
  }

  // 3. Dipanggil ayrus setelah balasan berhasil terkirim ke WA
  if (method === 'POST' && path === '/whatsapp/outbox/ack') {
    if (!isBotAuthorized(request, env)) {
      return json({ success: false, message: 'Unauthorized' }, 401);
    }

    let body;
    try {
      body = await request.json();
    } catch {
      return json({ success: false, message: 'Invalid JSON' }, 400);
    }

    const messageId = String(body.message_id || '').trim();
    if (!messageId) {
      return json({ success: false, message: 'message_id wajib.' }, 400);
    }

    await env.DB.prepare(
      `UPDATE whatsapp_pending_messages
       SET sent_at = ?1, text = '', reply_text = NULL
       WHERE message_id = ?2`
    )
      .bind(now, messageId)
      .run();

    return json({ success: true });
  }

  // 4. Dipanggil browser MyDaily (pakai tiket sementara HS256)
  if (method === 'GET' && path === '/whatsapp/pending') {
    if (!(await isSyncAuthorized(request, env))) {
      return json({ success: false, message: 'Unauthorized' }, 401);
    }

    const staleBefore = now - CLAIM_TTL_MS;
    const { results } = await env.DB.prepare(
      `SELECT message_id, sender, text, received_at
       FROM whatsapp_pending_messages
       WHERE processed_at IS NULL
         AND (claimed_at IS NULL OR claimed_at < ?1)
       ORDER BY received_at ASC
       LIMIT 10`
    )
      .bind(staleBefore)
      .all();

    const items = [];
    for (const row of results || []) {
      const claimToken = crypto.randomUUID();
      await env.DB.prepare(
        `UPDATE whatsapp_pending_messages
         SET claim_token = ?1, claimed_at = ?2
         WHERE message_id = ?3`
      )
        .bind(claimToken, now, row.message_id)
        .run();

      items.push({ ...row, claim_token: claimToken });
    }

    return json({ success: true, items });
  }

  // 5. Dipanggil browser MyDaily setelah Laravel menghasilkan balasan
  if (method === 'POST' && path === '/whatsapp/complete') {
    if (!(await isSyncAuthorized(request, env))) {
      return json({ success: false, message: 'Unauthorized' }, 401);
    }

    let body;
    try {
      body = await request.json();
    } catch {
      return json({ success: false, message: 'Invalid JSON' }, 400);
    }

    const messageId = String(body.message_id || '').trim();
    const claimToken = String(body.claim_token || '').trim();
    const reply = body.reply ? String(body.reply).slice(0, 4096) : null;

    if (!messageId || !claimToken) {
      return json({ success: false, message: 'Data tidak lengkap.' }, 400);
    }

    await env.DB.prepare(
      `UPDATE whatsapp_pending_messages
       SET processed_at = ?1,
           reply_text = ?2,
           claim_token = NULL,
           claimed_at = NULL
       WHERE message_id = ?3 AND claim_token = ?4`
    )
      .bind(now, reply, messageId, claimToken)
      .run();
    const row = await env.DB.prepare(
      `SELECT jid FROM whatsapp_pending_messages WHERE message_id = ?1`
    ).bind(messageId).first();

    if (row?.jid?.startsWith('cloud:') && reply) {
      const to = row.jid.slice(6);
      const ok = await sendWhatsAppCloudText(env, to, reply);
      if (ok) {
        await env.DB.prepare(
          `UPDATE whatsapp_pending_messages SET sent_at = ?1, text = '', reply_text = NULL WHERE message_id = ?2`
        ).bind(now, messageId).run();
      }
    }
    return json({ success: true });
  }

  return null;
}

export async function cleanupWhatsAppMessages(env) {
  const cutoff = Date.now() - 7 * 24 * 60 * 60 * 1000;
  await env.DB.prepare(
    `DELETE FROM whatsapp_pending_messages WHERE received_at < ?1`
  )
    .bind(cutoff)
    .run();
}

export async function queueWhatsAppMessage(env, { messageId, jid, message, nowMs = Date.now() }) {
  if (!messageId || !jid || !message) return 'skipped';

  const cleanText = String(message).slice(0, 4096);
  const sender = jid.endsWith('@s.whatsapp.net') ? jid.replace('@s.whatsapp.net', '') : jid;

  // Cek apakah pesan/pengingat ini sudah pernah diantrekan
  const existing = await env.DB.prepare(
    `SELECT 1 FROM whatsapp_pending_messages WHERE message_id = ?1 LIMIT 1`
  ).bind(messageId).first();
  if (existing) return 'skipped';

  // Jalur Meta Cloud API (kirim langsung)
  if (jid.startsWith('cloud:')) {
    const ok = await sendWhatsAppCloudText(env, jid.slice(6), cleanText);
    if (!ok) return 'failed';

    await env.DB.prepare(
      `INSERT OR IGNORE INTO whatsapp_pending_messages
       (message_id, sender, jid, text, received_at, processed_at, sent_at, reply_text)
       VALUES (?1, ?2, ?3, '', ?4, ?4, ?4, NULL)`
    )
      .bind(messageId, sender, jid, nowMs)
      .run();
    return 'sent';
  }

  // Jalur Baileys (ayrus di Wispbyte akan mengambil lewat GET /whatsapp/outbox)
  await env.DB.prepare(
    `INSERT OR IGNORE INTO whatsapp_pending_messages
     (message_id, sender, jid, text, received_at, processed_at, reply_text)
     VALUES (?1, ?2, ?3, '', ?4, ?4, ?5)`
  )
    .bind(messageId, sender, jid, nowMs, cleanText)
    .run();

  return 'queued';
}

export async function queueWhatsAppDailyDigest(env, { userId, jid, localDate, message, nowMs = Date.now() }) {
  return queueWhatsAppMessage(env, {
    messageId: `wa-digest-${userId}-${localDate}`,
    jid,
    message,
    nowMs,
  });
}

export async function queueWhatsAppTaskReminder(env, { taskId, occurrenceAt, jid, title, nowMs = Date.now() }) {
  const safeKey = String(occurrenceAt).replace(/[^a-zA-Z0-9]/g, '');
  return queueWhatsAppMessage(env, {
    messageId: `wa-task-${taskId}-${safeKey}`,
    jid,
    message: `Pengingat task MyDaily\n${title}\nSelesaikan lewat: task selesai ${taskId}`,
    nowMs,
  });
}
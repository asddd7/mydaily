const CLAIM_TTL_MS = 180_000; // 3 menit

function json(data, status = 200) {
  return new Response(JSON.stringify(data), {
    status,
    headers: {
      'Content-Type': 'application/json',
      'Cache-Control': 'no-store',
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

function isSyncAuthorized(request, env) {
  const expected = env.SYNC_SECRET;
  const provided = getBearer(request);
  return Boolean(expected) && timingSafeEqual(provided, expected);
}

export async function handleWhatsAppRelay(request, env, url) {
  const path = url.pathname;
  const method = request.method;
  const now = Date.now();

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

    return json({ success: true, queued: true });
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

  // 4. Dipanggil browser/relay MyDaily untuk mengambil pesan masuk yang belum diproses
  if (method === 'GET' && path === '/whatsapp/pending') {
    if (!isSyncAuthorized(request, env)) {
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

  // 5. Dipanggil browser/relay MyDaily setelah Laravel menghasilkan balasan
  if (method === 'POST' && path === '/whatsapp/complete') {
    if (!isSyncAuthorized(request, env)) {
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
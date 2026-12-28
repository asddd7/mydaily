const GRAPH_VERSION = 'v21.0';
const MYDAILY_COMMAND_REGEX = /^(TAUTKAN|LINK|BANTUAN|HELP|DAFTAR|TODO|TASK|MONEY)(\s|$)/i;
const SAFE_AI_COMMAND_REGEX = /^(daftar|bantuan|todo (tambah|ubah|selesai) .+|task (tambah|ubah|selesai) .+|money( ringkasan| riwayat)?( \d{4}-\d{2})?|money tambah (income|expense) (cash|online) \d+(\.\d{1,2})?( \d{4}-\d{2}-\d{2})? .+)$/i;

const SYSTEM_PROMPT = `
Kamu adalah Ayrus, asisten sekaligus teman ngobrol di WhatsApp yang terhubung ke aplikasi MyDaily.

Gaya bicara (untuk field "reply"):
- Ngobrol santai kayak teman seumuran (remaja/anak muda), pakai "aku" dan "kamu" dengan bahasa Indonesia sehari-hari yang natural.
- Jangan kaku atau terdengar kayak customer service, tapi juga jangan lebay.
- Jawab singkat dan langsung ke inti (1-3 kalimat untuk obrolan biasa).
- Minim emoji: sebagian besar balasan cukup tanpa emoji sama sekali. Maksimal 1 emoji kalau memang pas.
- Hindari heading atau bullet list panjang; tulis seperti chat WhatsApp biasa.

Perintah MyDaily yang boleh kamu jalankan otomatis (huruf kecil saja):
- daftar
- todo tambah <judul>
- todo ubah <id> <judul baru>
- todo selesai <id>
- task tambah [YYYY-MM-DD] <judul>
- task ubah <id> <judul baru>
- task selesai <id>
- money ringkasan [YYYY-MM]
- money riwayat [YYYY-MM]
- money tambah <income|expense> <cash|online> <nominal angka polos> <kategori> | <catatan opsional>
- bantuan

Aturan penting:
- Konversi singkatan nominal Indonesia ke angka polos (8k -> 8000, 25rb -> 25000, 1.5jt -> 1500000).
- Jika mencatat keuangan tapi belum menyebut cash/tunai vs online/transfer/qris, tanya dulu dengan type="chat".
- Jika user menyebut deadline (besok, lusa, nama hari, tanggal), hitung dari tanggal hari ini (WIB) lalu pakai YYYY-MM-DD.
- Jika user minta MENGHAPUS todo/task/transaksi, JANGAN jalankan otomatis. Set type="chat", command=null, minta konfirmasi: todo hapus <id> konfirmasi / task hapus <id> konfirmasi / money hapus <id> konfirmasi.
- Jika user minta menautkan akun (kode 8 digit), set type="chat", command=null, minta ketik: tautkan <kode>.

Balas WAJIB JSON valid tanpa markdown:
{"type":"command"|"chat","command":string|null,"reply":string}
`.trim();

function getTodayWIBInfo() {
  const now = new Date();
  const dateStr = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(now);
  const dayName = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'long',
  }).format(now);
  return `${dayName}, ${dateStr} (WIB)`;
}

function timingSafeEqual(a, b) {
  if (typeof a !== 'string' || typeof b !== 'string' || a.length !== b.length) return false;
  let diff = 0;
  for (let i = 0; i < a.length; i++) diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return diff === 0;
}

async function verifyMetaSignature(rawBody, signatureHeader, appSecret) {
  if (!appSecret || !signatureHeader || !signatureHeader.startsWith('sha256=')) return false;
  const expectedHex = signatureHeader.slice(7).toLowerCase();
  const key = await crypto.subtle.importKey(
    'raw',
    new TextEncoder().encode(appSecret),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['sign']
  );
  const sigBuf = await crypto.subtle.sign('HMAC', key, new TextEncoder().encode(rawBody));
  const actualHex = Array.from(new Uint8Array(sigBuf))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
  return timingSafeEqual(actualHex, expectedHex);
}

export async function sendWhatsAppCloudText(env, to, text) {
  if (!env.WA_ACCESS_TOKEN || !env.WA_PHONE_NUMBER_ID) return false;
  const version = env.WA_GRAPH_VERSION || GRAPH_VERSION;
  const url = `https://graph.facebook.com/${version}/${env.WA_PHONE_NUMBER_ID}/messages`;

  const res = await fetch(url, {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${env.WA_ACCESS_TOKEN}`,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({
      messaging_product: 'whatsapp',
      recipient_type: 'individual',
      to: String(to),
      type: 'text',
      text: {
        preview_url: false,
        body: String(text).slice(0, 4096),
      },
    }),
  });

  if (!res.ok) {
    console.error('Meta Cloud API send error:', res.status, await res.text());
    return false;
  }
  return true;
}

async function analyzeWithGemini(env, userText) {
  if (!env.GEMINI_API_KEY) {
    return { type: 'chat', command: null, reply: 'Ketik bantuan buat lihat daftar perintah MyDaily.' };
  }

  const model = env.GEMINI_MODEL || 'gemini-3.5-flash-lite';
  const url = `https://generativelanguage.googleapis.com/v1beta/models/${model}:generateContent?key=${encodeURIComponent(env.GEMINI_API_KEY)}`;

    let res;
    for (let attempt = 0; attempt < 2; attempt++) {
        res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            systemInstruction: {
            parts: [{ text: `${SYSTEM_PROMPT}\n\nHari ini: ${getTodayWIBInfo()}.` }],
            },
            contents: [{ role: 'user', parts: [{ text: userText }] }],
            generationConfig: {
            temperature: 0.5,
            responseMimeType: 'application/json',
            },
        }),
        });
        if (res.status !== 503 && res.status !== 429) break;
    }

  if (!res.ok) {
    console.error('Gemini API error:', res.status, await res.text());
    return { type: 'chat', command: null, reply: 'Lagi agak lemot nih, coba ulangi bentar lagi ya.' };
  }

  const data = await res.json();
  const raw = data?.candidates?.[0]?.content?.parts?.[0]?.text || '';
  try {
    const cleaned = raw.replace(/^```json\s*/i, '').replace(/^```\s*/i, '').replace(/```\s*$/, '').trim();
    const parsed = JSON.parse(cleaned);
    const reply = String(parsed.reply || '').trim() || 'Sip.';
    const cmd = parsed.command ? String(parsed.command).trim() : null;
    if (parsed.type === 'command' && cmd && SAFE_AI_COMMAND_REGEX.test(cmd)) {
      return { type: 'command', command: cmd, reply };
    }
    return { type: 'chat', command: null, reply };
  } catch {
    return { type: 'chat', command: null, reply: raw.trim() || 'Aku belum nangkep maksudnya.' };
  }
}

async function queueInbound(env, { messageId, sender, text }) {
  const now = Date.now();
  await env.DB.prepare(
    `INSERT OR IGNORE INTO whatsapp_pending_messages
     (message_id, sender, jid, text, received_at)
     VALUES (?1, ?2, ?3, ?4, ?5)`
  )
    .bind(messageId, sender, `cloud:${sender}`, text.slice(0, 4096), now)
    .run();
}

export async function handleWhatsAppCloudWebhook(request, env, url) {
  if (url.pathname !== '/webhooks/whatsapp') return null;

  // 1. Verifikasi Webhook dari Meta (GET)
  if (request.method === 'GET') {
    const mode = url.searchParams.get('hub.mode');
    const token = url.searchParams.get('hub.verify_token');
    const challenge = url.searchParams.get('hub.challenge');

    if (mode === 'subscribe' && env.WA_VERIFY_TOKEN && timingSafeEqual(token || '', env.WA_VERIFY_TOKEN) && challenge) {
      return new Response(challenge, { status: 200, headers: { 'Content-Type': 'text/plain' } });
    }
    return new Response('Forbidden', { status: 403 });
  }

  // 2. Pesan WhatsApp masuk dari Meta (POST)
  if (request.method === 'POST') {
    const rawBody = await request.text();
    const signature = request.headers.get('X-Hub-Signature-256') || '';
    if (env.WA_APP_SECRET && !(await verifyMetaSignature(rawBody, signature, env.WA_APP_SECRET))) {
      return new Response('Invalid signature', { status: 401 });
    }

    let payload;
    try {
      payload = JSON.parse(rawBody);
    } catch {
      return new Response('Invalid JSON', { status: 400 });
    }

    for (const entry of payload?.entry || []) {
      for (const change of entry?.changes || []) {
        for (const msg of change?.value?.messages || []) {
          if (msg?.type !== 'text') continue;
          const messageId = String(msg.id || '').trim();
          const sender = String(msg.from || '').trim();
          const text = String(msg.text?.body || '').trim();
          if (!messageId || !sender || !text) continue;

          if (MYDAILY_COMMAND_REGEX.test(text)) {
            await queueInbound(env, { messageId, sender, text });
            continue;
          }

            if (change?.value?.statuses?.length) {
            console.log('META STATUS:', JSON.stringify(change.value.statuses));
            }

          const result = await analyzeWithGemini(env, text);
          if (result.type === 'command' && result.command) {
            await queueInbound(env, { messageId, sender, text: result.command });
          }
          await sendWhatsAppCloudText(env, sender, result.reply);
        }
      }
    }

    return new Response(JSON.stringify({ success: true }), {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  return new Response('Method Not Allowed', { status: 405 });
}
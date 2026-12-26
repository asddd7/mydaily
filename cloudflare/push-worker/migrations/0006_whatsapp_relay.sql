CREATE TABLE IF NOT EXISTS whatsapp_pending_messages (
  message_id TEXT PRIMARY KEY,
  sender TEXT NOT NULL,
  jid TEXT NOT NULL,
  text TEXT NOT NULL,
  received_at INTEGER NOT NULL,
  claim_token TEXT,
  claimed_at INTEGER,
  processed_at INTEGER,
  reply_text TEXT,
  sent_at INTEGER
);

CREATE INDEX IF NOT EXISTS idx_wa_pending_unprocessed
  ON whatsapp_pending_messages (processed_at, claimed_at, received_at);

CREATE INDEX IF NOT EXISTS idx_wa_outbox_unsent
  ON whatsapp_pending_messages (processed_at, sent_at, received_at);
ALTER TABLE daily_digest_snapshots
    ADD COLUMN telegram_chat_id TEXT;

CREATE TABLE IF NOT EXISTS telegram_notification_deliveries (
    user_id TEXT NOT NULL,
    notification_type TEXT NOT NULL,
    item_id TEXT NOT NULL,
    delivery_key TEXT NOT NULL,
    sent_at TEXT NOT NULL,
    PRIMARY KEY (user_id, notification_type, item_id, delivery_key)
);

CREATE INDEX IF NOT EXISTS telegram_notification_deliveries_sent_idx
    ON telegram_notification_deliveries(sent_at);

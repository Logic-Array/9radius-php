-- Radius Server SDK outbox (shared by the Go and PHP SDKs) (SQLite, for tests and single-node setups). Times are Unix milliseconds (UTC).
CREATE TABLE IF NOT EXISTS radius_outbox (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    method           TEXT    NOT NULL,
    path             TEXT    NOT NULL,
    body             BLOB,
    content_type     TEXT    NOT NULL DEFAULT '',
    if_match         TEXT    NOT NULL DEFAULT '',
    idempotency_key  TEXT    NOT NULL UNIQUE,
    ordering_key     TEXT    NOT NULL DEFAULT '',
    label            TEXT    NOT NULL DEFAULT '',
    status           TEXT    NOT NULL DEFAULT 'pending',
    attempts         INTEGER NOT NULL DEFAULT 0,
    next_attempt_at  INTEGER NOT NULL,
    last_error       TEXT    NOT NULL DEFAULT '',
    last_http_status INTEGER NOT NULL DEFAULT 0,
    last_request_id  TEXT    NOT NULL DEFAULT '',
    created_at       INTEGER NOT NULL,
    updated_at       INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS radius_outbox_due ON radius_outbox (status, next_attempt_at, id);
CREATE INDEX IF NOT EXISTS radius_outbox_ordering ON radius_outbox (ordering_key, status, id);

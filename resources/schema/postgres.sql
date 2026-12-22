-- Radius Server SDK outbox (shared by the Go and PHP SDKs) (PostgreSQL). Times are Unix milliseconds (UTC).
CREATE TABLE IF NOT EXISTS radius_outbox (
    id               BIGSERIAL PRIMARY KEY,
    method           VARCHAR(10)   NOT NULL,
    path             VARCHAR(2048) NOT NULL,
    body             BYTEA,
    content_type     VARCHAR(100)  NOT NULL DEFAULT '',
    if_match         VARCHAR(100)  NOT NULL DEFAULT '',
    idempotency_key  VARCHAR(255)  NOT NULL,
    ordering_key     VARCHAR(255)  NOT NULL DEFAULT '',
    label            VARCHAR(255)  NOT NULL DEFAULT '',
    status           VARCHAR(16)   NOT NULL DEFAULT 'pending',
    attempts         INTEGER       NOT NULL DEFAULT 0,
    next_attempt_at  BIGINT        NOT NULL,
    last_error       TEXT          NOT NULL DEFAULT '',
    last_http_status INTEGER       NOT NULL DEFAULT 0,
    last_request_id  VARCHAR(64)   NOT NULL DEFAULT '',
    created_at       BIGINT        NOT NULL,
    updated_at       BIGINT        NOT NULL,
    CONSTRAINT radius_outbox_idempotency_key UNIQUE (idempotency_key)
);
CREATE INDEX IF NOT EXISTS radius_outbox_due ON radius_outbox (status, next_attempt_at, id);
CREATE INDEX IF NOT EXISTS radius_outbox_ordering ON radius_outbox (ordering_key, status, id);

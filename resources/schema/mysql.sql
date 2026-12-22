-- Radius Server SDK outbox (shared by the Go and PHP SDKs) (MySQL 8 / MariaDB 10.5+). Times are Unix milliseconds (UTC).
-- Index names are per table in MySQL, so they carry no table prefix (a long table name would pass the 64-character limit).
CREATE TABLE IF NOT EXISTS radius_outbox (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    method           VARCHAR(10)   NOT NULL,
    path             VARCHAR(2048) NOT NULL,
    body             LONGBLOB      NULL,
    content_type     VARCHAR(100)  NOT NULL DEFAULT '',
    if_match         VARCHAR(100)  NOT NULL DEFAULT '',
    idempotency_key  VARCHAR(255)  NOT NULL,
    ordering_key     VARCHAR(255)  NOT NULL DEFAULT '',
    label            VARCHAR(255)  NOT NULL DEFAULT '',
    status           VARCHAR(16)   NOT NULL DEFAULT 'pending',
    attempts         INT           NOT NULL DEFAULT 0,
    next_attempt_at  BIGINT        NOT NULL,
    last_error       TEXT          NOT NULL,
    last_http_status INT           NOT NULL DEFAULT 0,
    last_request_id  VARCHAR(64)   NOT NULL DEFAULT '',
    created_at       BIGINT        NOT NULL,
    updated_at       BIGINT        NOT NULL,
    UNIQUE KEY uq_idempotency_key (idempotency_key),
    KEY ix_due (status, next_attempt_at, id),
    KEY ix_ordering (ordering_key(191), status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

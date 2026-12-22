<?php

declare(strict_types=1);

namespace NineRadius\Outbox;

/**
 * OutboxStore on PDO (pgsql, mysql or sqlite). The table is the same one the
 * Go SDK uses (resources/schema/*.sql), so workers in either language can
 * share it. Times are stored as Unix milliseconds.
 */
final class PdoOutboxStore implements OutboxStore
{
    /**
     * @readonly
     */
    private \PDO $pdo;
    /**
     * @readonly
     */
    private string $table;
    private const COLUMNS = 'id, method, path, body, content_type, if_match, idempotency_key, ordering_key, label, status,
        attempts, next_attempt_at, last_error, last_http_status, last_request_id, created_at, updated_at';

    /**
     * @readonly
     */
    private string $driver;

    public function __construct(\PDO $pdo, string $table = 'radius_outbox')
    {
        $this->pdo = $pdo;
        $this->table = $table;
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/', $table)) {
            throw new \InvalidArgumentException(sprintf('outbox: invalid table name "%s"', $table));
        }
        $d = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $this->driver = is_string($d) ? $d : '';
        if (!in_array($this->driver, ['pgsql', 'mysql', 'sqlite'], true)) {
            throw new \InvalidArgumentException(sprintf('outbox: unsupported PDO driver "%s"', $this->driver));
        }
        if ($pdo->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw new \InvalidArgumentException('outbox: the PDO connection must use PDO::ERRMODE_EXCEPTION');
        }
    }

    /** The CREATE statements for a driver (pgsql, mysql, sqlite). */
    public static function schema(string $driver): string
    {
        $file = ['pgsql' => 'postgres', 'mysql' => 'mysql', 'sqlite' => 'sqlite'][$driver] ?? null;
        $sql = $file !== null ? @file_get_contents(__DIR__ . '/../../resources/schema/' . $file . '.sql') : false;
        if ($sql === false) {
            throw new \InvalidArgumentException(sprintf('outbox: no schema for driver "%s"', $driver));
        }

        return $sql;
    }

    /** Creates the table and indexes if missing. */
    public function migrate(): void
    {
        $ddl = str_replace('radius_outbox', $this->table, self::schema($this->driver));
        $ddl = (string) preg_replace('/^\s*--.*$/m', '', $ddl);
        foreach (explode(';', $ddl) as $stmt) {
            if (trim($stmt) !== '') {
                $this->pdo->exec($stmt);
            }
        }
    }

    /**
     * Enqueues; when the caller's transaction is open on the same PDO, the
     * entry commits or rolls back with the ERP's own change.
     */
    public function enqueue(OutboxEntry $e): void
    {
        if ($e->method === '' || $e->path === '') {
            throw new OutboxException('outbox: entry needs method and path');
        }
        if ($e->idempotencyKey === '' || strlen($e->idempotencyKey) > 255) {
            throw new OutboxException('outbox: idempotency key must be 1..255 characters');
        }
        $existing = $this->idByKey($e->idempotencyKey);
        if ($existing !== null) {
            $e->id = $existing;

            return;
        }
        $now = self::nowMs();
        if ($e->nextAttemptAt === 0) {
            $e->nextAttemptAt = $now;
        }
        $e->status = OutboxEntry::PENDING;
        $e->attempts = 0;
        $e->createdAt = $e->updatedAt = $now;
        $sql = $this->q('INSERT INTO {t} (method, path, body, content_type, if_match, idempotency_key, ordering_key, label, status,
            attempts, next_attempt_at, last_error, last_http_status, last_request_id, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        if ($this->driver === 'pgsql') {
            $sql .= ' RETURNING id';
        }
        try {
            $st = $this->pdo->prepare($sql);
            $st->bindValue(1, $e->method);
            $st->bindValue(2, $e->path);
            $st->bindValue(3, $e->body, $e->body === null ? \PDO::PARAM_NULL : \PDO::PARAM_LOB);
            $i = 4;
            foreach ([$e->contentType, $e->ifMatch, $e->idempotencyKey, $e->orderingKey, $e->label, OutboxEntry::PENDING] as $v) {
                $st->bindValue($i++, $v);
            }
            foreach ([0, $e->nextAttemptAt] as $v) {
                $st->bindValue($i++, $v, \PDO::PARAM_INT);
            }
            $st->bindValue($i++, '');
            $st->bindValue($i++, 0, \PDO::PARAM_INT);
            $st->bindValue($i++, '');
            $st->bindValue($i++, $now, \PDO::PARAM_INT);
            $st->bindValue($i, $now, \PDO::PARAM_INT);
            $st->execute();
            $e->id = $this->driver === 'pgsql' ? (int) $st->fetchColumn() : (int) $this->pdo->lastInsertId();
        } catch (\PDOException $ex) {
            // A concurrent enqueue of the same key won the unique constraint.
            $existing = $this->driver === 'pgsql' && $this->pdo->inTransaction() ? null : $this->idByKey($e->idempotencyKey);
            if ($existing !== null) {
                $e->id = $existing;

                return;
            }
            throw new OutboxException('outbox: enqueue failed: ' . $ex->getMessage(), 0, $ex);
        }
    }

    /** @phpstan-impure */
    public function claimDue(int $nowMs, int $limit, int $leaseMs): array
    {
        $st = $this->pdo->prepare($this->q('SELECT ' . self::COLUMNS . ' FROM {t} o
            WHERE o.status = \'pending\' AND o.next_attempt_at <= ?
              AND (o.ordering_key = \'\' OR NOT EXISTS (
                  SELECT 1 FROM {t} p WHERE p.ordering_key = o.ordering_key AND p.status = \'pending\' AND p.id < o.id))
            ORDER BY o.next_attempt_at, o.id LIMIT ' . max(1, $limit)));
        $st->bindValue(1, $nowMs, \PDO::PARAM_INT);
        $st->execute();
        $candidates = $this->hydrate($st);

        // Compare-and-set claim: only one worker moves next_attempt_at.
        $claim = $this->pdo->prepare($this->q('UPDATE {t} SET next_attempt_at = ?, updated_at = ?
            WHERE id = ? AND status = \'pending\' AND next_attempt_at = ?'));
        $out = [];
        foreach ($candidates as $e) {
            $claim->execute([$nowMs + $leaseMs, $nowMs, $e->id, $e->nextAttemptAt]);
            if ($claim->rowCount() === 1) {
                $out[] = $e;
            }
        }

        return $out;
    }

    public function complete(int $id, Outcome $o): void
    {
        $this->update('UPDATE {t} SET status = \'done\', attempts = ?, last_error = \'\', last_http_status = ?, last_request_id = ?, updated_at = ?
            WHERE id = ?', [$o->attempts, $o->httpStatus, $o->requestId, $o->atMs, $id]);
    }

    public function reschedule(int $id, int $nextAttemptAtMs, Outcome $o): void
    {
        $this->update('UPDATE {t} SET attempts = ?, next_attempt_at = ?, last_error = ?, last_http_status = ?, last_request_id = ?, updated_at = ?
            WHERE id = ? AND status = \'pending\'', [$o->attempts, $nextAttemptAtMs, self::cut($o->error), $o->httpStatus, $o->requestId, $o->atMs, $id]);
    }

    public function bury(int $id, Outcome $o): void
    {
        $this->update('UPDATE {t} SET status = \'dead\', attempts = ?, last_error = ?, last_http_status = ?, last_request_id = ?, updated_at = ?
            WHERE id = ? AND status = \'pending\'', [$o->attempts, self::cut($o->error), $o->httpStatus, $o->requestId, $o->atMs, $id]);
    }

    /** @phpstan-impure */
    public function get(int $id): ?OutboxEntry
    {
        $st = $this->pdo->prepare($this->q('SELECT ' . self::COLUMNS . ' FROM {t} WHERE id = ?'));
        $st->execute([$id]);

        return $this->hydrate($st)[0] ?? null;
    }

    /** @phpstan-impure */
    public function list(string $status, int $afterId = 0, int $limit = 100): array
    {
        $st = $this->pdo->prepare($this->q('SELECT ' . self::COLUMNS . ' FROM {t} WHERE status = ? AND id > ? ORDER BY id LIMIT ' . max(1, $limit)));
        $st->execute([$status, $afterId]);

        return $this->hydrate($st);
    }

    public function replay(int $id, int $nowMs): void
    {
        $st = $this->pdo->prepare($this->q('UPDATE {t} SET status = \'pending\', attempts = 0, next_attempt_at = ?, updated_at = ? WHERE id = ? AND status = \'dead\''));
        $st->execute([$nowMs, $nowMs, $id]);
        if ($st->rowCount() === 0) {
            throw new OutboxException($this->get($id) === null ? 'outbox: entry not found' : 'outbox: entry is not dead');
        }
    }

    /** @phpstan-impure */
    public function count(string $status): int
    {
        $st = $this->pdo->prepare($this->q('SELECT COUNT(*) FROM {t} WHERE status = ?'));
        $st->execute([$status]);

        return (int) $st->fetchColumn();
    }

    /** Deletes done entries last updated before $cutoffMs (dead entries are kept). */
    public function purgeDone(int $cutoffMs): int
    {
        $st = $this->pdo->prepare($this->q('DELETE FROM {t} WHERE status = \'done\' AND updated_at < ?'));
        $st->execute([$cutoffMs]);

        return $st->rowCount();
    }

    private function idByKey(string $key): ?int
    {
        $st = $this->pdo->prepare($this->q('SELECT id FROM {t} WHERE idempotency_key = ?'));
        $st->execute([$key]);
        $id = $st->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /** @param list<scalar> $args */
    private function update(string $sql, array $args): void
    {
        $st = $this->pdo->prepare($this->q($sql));
        $st->execute($args);
        if ($st->rowCount() === 0) {
            throw new OutboxException('outbox: entry not found or not pending');
        }
    }

    /** @return list<OutboxEntry> */
    private function hydrate(\PDOStatement $st): array
    {
        $out = [];
        while (($r = $st->fetch(\PDO::FETCH_ASSOC)) !== false) {
            /** @var array<string, mixed> $r */
            $body = $r['body'];
            if (is_resource($body)) {
                $body = stream_get_contents($body);
            }
            $out[] = new OutboxEntry(
                self::s($r['method']),
                self::s($r['path']),
                is_string($body) ? $body : null,
                self::s($r['idempotency_key']),
                self::s($r['content_type']),
                self::s($r['if_match']),
                self::s($r['ordering_key']),
                self::s($r['label']),
                self::i($r['id']),
                self::s($r['status']),
                self::i($r['attempts']),
                self::i($r['next_attempt_at']),
                self::s($r['last_error']),
                self::i($r['last_http_status']),
                self::s($r['last_request_id']),
                self::i($r['created_at']),
                self::i($r['updated_at']),
            );
        }

        return $out;
    }

    private function q(string $sql): string
    {
        return str_replace('{t}', $this->table, $sql);
    }

    /**
     * @param mixed $v
     */
    private static function s($v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    /**
     * @param mixed $v
     */
    private static function i($v): int
    {
        return is_numeric($v) ? (int) $v : 0;
    }

    private static function cut(string $s): string
    {
        if (strlen($s) <= 4000) {
            return $s;
        }

        // Drop a possibly split trailing UTF-8 sequence (PostgreSQL rejects invalid UTF-8).
        return (string) preg_replace('/[\x80-\xFF]+$/', '', substr($s, 0, 4000));
    }

    private static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}

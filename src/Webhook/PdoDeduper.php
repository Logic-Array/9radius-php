<?php

declare(strict_types=1);

namespace NineRadius\Webhook;

/**
 * Stores processed event ids in a table (PostgreSQL, MySQL or SQLite):
 * CREATE TABLE radius_webhook_events (event_id VARCHAR(64) PRIMARY KEY, seen_at BIGINT NOT NULL).
 */
final class PdoDeduper implements Deduper
{
    /**
     * @readonly
     */
    private \PDO $pdo;
    /**
     * @readonly
     */
    private string $table;
    /**
     * @readonly
     */
    private string $driver;

    public function __construct(\PDO $pdo, string $table = 'radius_webhook_events')
    {
        $this->pdo = $pdo;
        $this->table = $table;
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/', $table)) {
            throw new \InvalidArgumentException(sprintf('webhook: invalid table name "%s"', $table));
        }
        $d = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $this->driver = is_string($d) ? $d : '';
        if (!in_array($this->driver, ['pgsql', 'mysql', 'sqlite'], true)) {
            throw new \InvalidArgumentException(sprintf('webhook: unsupported PDO driver "%s"', $this->driver));
        }
    }

    public function migrate(): void
    {
        $this->pdo->exec(sprintf('CREATE TABLE IF NOT EXISTS %s (event_id VARCHAR(64) NOT NULL PRIMARY KEY, seen_at BIGINT NOT NULL)', $this->table));
    }

    public function seen(string $eventId): bool
    {
        $st = $this->pdo->prepare(sprintf('SELECT COUNT(*) FROM %s WHERE event_id = ?', $this->table));
        $st->execute([$eventId]);

        return (int) $st->fetchColumn() > 0;
    }

    public function markSeen(string $eventId): void
    {
        switch ($this->driver) {
            case 'pgsql':
                $sql = 'INSERT INTO %s (event_id, seen_at) VALUES (?, ?) ON CONFLICT (event_id) DO NOTHING';
                break;
            case 'mysql':
                $sql = 'INSERT IGNORE INTO %s (event_id, seen_at) VALUES (?, ?)';
                break;
            default:
                $sql = 'INSERT OR IGNORE INTO %s (event_id, seen_at) VALUES (?, ?)';
                break;
        }
        $this->pdo->prepare(sprintf($sql, $this->table))->execute([$eventId, (int) floor(microtime(true) * 1000)]);
    }

    /** Deletes ids recorded before $cutoff; returns how many. */
    public function purge(\DateTimeInterface $cutoff): int
    {
        $st = $this->pdo->prepare(sprintf('DELETE FROM %s WHERE seen_at < ?', $this->table));
        $st->execute([$cutoff->getTimestamp() * 1000]);

        return $st->rowCount();
    }
}

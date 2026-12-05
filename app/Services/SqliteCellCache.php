<?php

namespace App\Services;

use DateInterval;
use DateTimeImmutable;
use PDO;
use Psr\SimpleCache\CacheInterface;
class SqliteCellCache implements CacheInterface
{
    private ?PDO $pdo;

    public function __construct(private readonly string $path)
    {
        $this->pdo = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('PRAGMA journal_mode = OFF');
        $this->pdo->exec('PRAGMA synchronous = OFF');
        $this->pdo->exec('CREATE TABLE cache (key TEXT PRIMARY KEY, value BLOB NOT NULL, expires_at INTEGER NULL)');
        $this->pdo->beginTransaction();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $statement = $this->connection()->prepare('SELECT value FROM cache WHERE key = :key AND (expires_at IS NULL OR expires_at >= :now)');
        $statement->execute(['key' => $key, 'now' => time()]);
        $value = $statement->fetchColumn();
        return $value === false ? $default : unserialize($value, ['allowed_classes' => true]);
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        $expires = $ttl instanceof DateInterval
            ? (new DateTimeImmutable())->add($ttl)->getTimestamp()
            : ($ttl === null ? null : time() + $ttl);
        $statement = $this->connection()->prepare('INSERT OR REPLACE INTO cache (key, value, expires_at) VALUES (:key, :value, :expires)');
        return $statement->execute([
            'key' => $key,
            'value' => serialize($value),
            'expires' => $expires,
        ]);
    }

    public function delete(string $key): bool
    {
        $statement = $this->connection()->prepare('DELETE FROM cache WHERE key = :key');
        return $statement->execute(['key' => $key]);
    }

    public function clear(): bool
    {
        return $this->connection()->exec('DELETE FROM cache') !== false;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];
        foreach ($keys as $key) $values[$key] = $this->get($key, $default);
        return $values;
    }

    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        foreach ($values as $key => $value) $this->set((string) $key, $value, $ttl);
        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) $this->delete((string) $key);
        return true;
    }

    public function has(string $key): bool
    {
        $statement = $this->connection()->prepare('SELECT 1 FROM cache WHERE key = :key AND (expires_at IS NULL OR expires_at >= :now)');
        $statement->execute(['key' => $key, 'now' => time()]);
        return $statement->fetchColumn() !== false;
    }

    public function close(): void
    {
        if ($this->pdo === null) return;
        if ($this->pdo->inTransaction()) $this->pdo->commit();
        $this->pdo = null;
        if (is_file($this->path)) unlink($this->path);
    }

    private function connection(): PDO
    {
        if ($this->pdo === null) {
            throw new \RuntimeException('The spreadsheet cell cache has already been closed.');
        }
        return $this->pdo;
    }
}

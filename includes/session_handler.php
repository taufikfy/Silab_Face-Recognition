<?php

declare(strict_types=1);

/**
 * PgBouncer-safe PostgreSQL session handler for SILAB on Vercel + Neon.
 * Stores base64 session data in TEXT column (no advisory locks, no BYTEA hex bugs).
 */
class SilabNeonSessionHandler implements SessionHandlerInterface
{
    private PDO $pdo;
    private string $schema;
    private int $ttl;

    public function __construct(PDO $pdo, string $schema = 'silab', int $ttl = 7200)
    {
        $this->pdo = $pdo;
        $this->schema = preg_replace('/[^a-z0-9_]/i', '', $schema) ?: 'silab';
        $this->ttl = max(300, $ttl);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT data FROM \"{$this->schema}\".silab_sessions WHERE id = :id AND expires_at > :now LIMIT 1"
            );
            $stmt->execute([':id' => $id, ':now' => time()]);
            $encoded = $stmt->fetchColumn();
            if (! is_string($encoded) || $encoded === '') {
                return '';
            }
            $decoded = base64_decode($encoded, true);
            return is_string($decoded) ? $decoded : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO \"{$this->schema}\".silab_sessions (id, data, expires_at)
                VALUES (:id, :data, :expires)
                ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, expires_at = EXCLUDED.expires_at
            ");
            return $stmt->execute([
                ':id'      => $id,
                ':data'    => base64_encode($data),
                ':expires' => time() + $this->ttl,
            ]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM \"{$this->schema}\".silab_sessions WHERE id = :id");
            $stmt->execute([':id' => $id]);
        } catch (Throwable $e) {
            // Ignore cleanup errors
        }
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM \"{$this->schema}\".silab_sessions WHERE expires_at < :now");
            $stmt->execute([':now' => time()]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

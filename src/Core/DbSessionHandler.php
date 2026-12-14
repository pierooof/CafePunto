<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * Sesiones en MySQL: sobreviven a los redespliegues y valen con varias instancias.
 *
 * ponytail: sin bloqueo de fila (el handler de ficheros sí bloquea). Para que dos peticiones
 * en paralelo (p. ej. el sondeo de /card/state) no se pisen, solo se escribe cuando los datos
 * cambian; si no, como mucho se refresca la fecha de actividad (una vez por minuto).
 */
final class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private const TOUCH_EVERY = 60;

    /** @var array<string, array{data: string, at: int}> lo leído en esta petición */
    private array $seen = [];

    public function __construct(private readonly PDO $pdo, private readonly int $lifetime)
    {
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
        $stmt = $this->pdo->prepare('SELECT data, updated_at FROM sessions WHERE id = ? AND updated_at > ?');
        $stmt->execute([$id, time() - $this->lifetime]);
        $row = $stmt->fetch();
        if ($row === false) {
            return '';
        }
        $this->seen[$id] = ['data' => (string) $row['data'], 'at' => (int) $row['updated_at']];
        return $this->seen[$id]['data'];
    }

    public function write(string $id, string $data): bool
    {
        $seen = $this->seen[$id] ?? null;
        if ($seen !== null && $seen['data'] === $data) {
            return $this->updateTimestamp($id, $data);
        }
        $this->pdo->prepare(
            'INSERT INTO sessions (id, data, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)'
        )->execute([$id, $data, time()]);
        $this->seen[$id] = ['data' => $data, 'at' => time()];
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->pdo->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
        unset($this->seen[$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->pdo->prepare('DELETE FROM sessions WHERE updated_at < ?');
        $stmt->execute([time() - $max_lifetime]);
        return $stmt->rowCount();
    }

    /** Con session.use_strict_mode, un id que no existe en la base se descarta y se crea uno nuevo. */
    public function validateId(string $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sessions WHERE id = ? AND updated_at > ?');
        $stmt->execute([$id, time() - $this->lifetime]);
        return $stmt->fetchColumn() !== false;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $at = $this->seen[$id]['at'] ?? 0;
        if (time() - $at >= self::TOUCH_EVERY) {
            $this->pdo->prepare('UPDATE sessions SET updated_at = ? WHERE id = ?')->execute([time(), $id]);
            $this->seen[$id]['at'] = time();
        }
        return true;
    }
}

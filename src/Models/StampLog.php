<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use PDO;

/** Consultas de lectura sobre el historial (stamp_log): historial y estadísticas. */
final class StampLog
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function history(int $customerId, int $limit = 30): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT l.type, l.amount, l.created_at, l.voided_at, s.name AS staff_name
             FROM stamp_log l LEFT JOIN users s ON s.id = l.staff_id
             WHERE l.customer_id = ?
             ORDER BY l.created_at DESC, l.id DESC LIMIT $limit"
        );
        $stmt->execute([$customerId]);
        return $stmt->fetchAll();
    }

    /**
     * Todos los movimientos (del barista indicado o de todos), del más reciente al más antiguo.
     *
     * @return list<array<string, mixed>>
     */
    public function movements(?int $staffId, int $limit, int $offset = 0): array
    {
        $sql = 'SELECT l.id, l.type, l.amount, l.created_at, l.voided_at, c.id AS customer_id, c.name AS customer_name, s.name AS staff_name
                FROM stamp_log l JOIN users c ON c.id = l.customer_id LEFT JOIN users s ON s.id = l.staff_id'
            . ($staffId === null ? '' : ' WHERE l.staff_id = ?')
            . " ORDER BY l.id DESC LIMIT $limit OFFSET $offset";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($staffId === null ? [] : [$staffId]);
        return $stmt->fetchAll();
    }

    /** Sellos entregados desde $since. */
    public function stampsSince(DateTimeImmutable $since): int
    {
        return (int) $this->scalar(
            "SELECT COALESCE(SUM(amount), 0) FROM stamp_log WHERE type = 'stamp' AND voided_at IS NULL AND created_at >= ?",
            [$since->format('Y-m-d H:i:s')]
        );
    }

    /** Bebidas canjeadas desde $since. */
    public function redeemsSince(DateTimeImmutable $since): int
    {
        return (int) $this->scalar(
            "SELECT COUNT(*) FROM stamp_log WHERE type = 'redeem' AND voided_at IS NULL AND created_at >= ?",
            [$since->format('Y-m-d H:i:s')]
        );
    }

    public function customerCount(): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM users WHERE role = 'customer'", []);
    }

    /**
     * Clientes más fieles: los que más sellos han acumulado en total.
     *
     * @return list<array{id: int, name: string, total_stamps: int, redeems: int}>
     */
    public function topCustomers(int $limit = 5): array
    {
        return $this->pdo->query(
            "SELECT u.id, u.name,
                    COALESCE(SUM(CASE WHEN l.type = 'stamp' THEN l.amount END), 0) AS total_stamps,
                    COALESCE(SUM(l.type = 'redeem'), 0) AS redeems
             FROM users u JOIN stamp_log l ON l.customer_id = u.id AND l.voided_at IS NULL
             WHERE u.role = 'customer'
             GROUP BY u.id, u.name
             ORDER BY total_stamps DESC, u.name
             LIMIT $limit"
        )->fetchAll();
    }

    /** Cambia cuando el cliente recibe, canjea o se le anula un movimiento (la tarjeta en vivo lo compara). */
    public function version(int $customerId): string
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(id), 0), COALESCE(SUM(voided_at IS NOT NULL), 0) FROM stamp_log WHERE customer_id = ?');
        $stmt->execute([$customerId]);
        return implode('.', $stmt->fetch(PDO::FETCH_NUM));
    }

    /** @param list<mixed> $params */
    private function scalar(string $sql, array $params): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }
}

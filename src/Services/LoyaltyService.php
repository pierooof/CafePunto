<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Suma sellos y canjea bebidas. El saldo vive en users.stamps y cada
 * movimiento queda en stamp_log, todo dentro de una transacción con el
 * cliente bloqueado para que dos baristas no se pisen.
 */
final class LoyaltyService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Con $requestId (token único del formulario) un doble envío no suma dos veces:
     * el segundo se ignora y devuelve el saldo actual.
     *
     * @return int nuevo saldo de sellos
     */
    public function addStamps(int $customerId, int $staffId, int $amount, ?DateTimeImmutable $at = null, ?string $requestId = null): int
    {
        return $this->apply($customerId, $staffId, 'stamp', $amount, $at, $requestId);
    }

    public function redeem(int $customerId, int $staffId, ?DateTimeImmutable $at = null, ?string $requestId = null): void
    {
        $this->apply($customerId, $staffId, 'redeem', StampRules::GOAL, $at, $requestId);
    }

    /** Ventana en la que se puede deshacer el último movimiento. */
    public const UNDO_WINDOW_SECONDS = 300;

    /** Último movimiento no anulado del cliente, si este barista puede deshacerlo ahora. @return array<string, mixed>|null */
    public function undoable(int $customerId, int $staffId, bool $isAdmin, ?DateTimeImmutable $now = null): ?array
    {
        $row = $this->lastActive($customerId);
        return $row !== null && $this->undoError($row, $staffId, $isAdmin, $now ?? Config::now()) === null ? $row : null;
    }

    /**
     * Anula el último movimiento (queda en el historial como anulado) y devuelve el saldo resultante.
     * Solo quien lo hizo, o un administrador, y dentro de UNDO_WINDOW_SECONDS.
     *
     * @return int nuevo saldo de sellos
     */
    public function undo(int $customerId, int $staffId, bool $isAdmin, ?DateTimeImmutable $now = null): int
    {
        $now ??= Config::now();
        $this->pdo->beginTransaction();
        try {
            $current = $this->lockCustomer($customerId);
            $row = $this->lastActive($customerId);
            if ($row === null) {
                throw new LoyaltyException('No hay ningún movimiento que deshacer.');
            }
            $error = $this->undoError($row, $staffId, $isAdmin, $now);
            if ($error !== null) {
                throw new LoyaltyException($error);
            }

            $balance = $row['type'] === 'stamp' ? $current - (int) $row['amount'] : $current + (int) $row['amount'];
            if ($balance < 0 || $balance > StampRules::GOAL) {
                throw new LoyaltyException('Ese movimiento ya no se puede deshacer.');
            }

            $this->pdo->prepare('UPDATE users SET stamps = ? WHERE id = ?')->execute([$balance, $customerId]);
            $this->pdo->prepare('UPDATE stamp_log SET voided_at = ?, voided_by = ? WHERE id = ?')
                ->execute([$now->format('Y-m-d H:i:s'), $staffId, $row['id']]);

            $this->pdo->commit();
            return $balance;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @return array<string, mixed>|null */
    private function lastActive(int $customerId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, staff_id, type, amount, created_at FROM stamp_log WHERE customer_id = ? AND voided_at IS NULL ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$customerId]);
        return $stmt->fetch() ?: null;
    }

    /** @param array<string, mixed> $row */
    private function undoError(array $row, int $staffId, bool $isAdmin, DateTimeImmutable $now): ?string
    {
        if (!$isAdmin && (int) $row['staff_id'] !== $staffId) {
            return 'Solo quien lo hizo o un administrador puede deshacerlo.';
        }
        $age = $now->getTimestamp() - (new DateTimeImmutable((string) $row['created_at'], $now->getTimezone()))->getTimestamp();
        return $age > self::UNDO_WINDOW_SECONDS ? 'Ya pasaron más de ' . intdiv(self::UNDO_WINDOW_SECONDS, 60) . ' minutos: no se puede deshacer.' : null;
    }

    /**
     * Reglas antifraude opcionales (desactivadas por defecto):
     * STAMP_COOLDOWN_SECONDS entre dos sellos a un mismo cliente y STAMP_DAILY_CAP de sellos al día.
     */
    private function assertWithinLimits(int $customerId, int $amount, DateTimeImmutable $at): void
    {
        $cooldown = Config::int('STAMP_COOLDOWN_SECONDS');
        $cap = Config::int('STAMP_DAILY_CAP');

        if ($cooldown > 0) {
            $stmt = $this->pdo->prepare(
                "SELECT MAX(created_at) FROM stamp_log WHERE customer_id = ? AND type = 'stamp' AND voided_at IS NULL AND created_at <= ?"
            );
            $stmt->execute([$customerId, $at->format('Y-m-d H:i:s')]);
            $last = $stmt->fetchColumn();
            if ($last !== null && $last !== false) {
                $left = $cooldown - ($at->getTimestamp() - (new DateTimeImmutable((string) $last, $at->getTimezone()))->getTimestamp());
                if ($left > 0) {
                    throw new LoyaltyException('Este cliente ya recibió un sello hace poco. Vuelve a intentarlo en ' . (int) ceil($left / 60) . ' min.');
                }
            }
        }

        if ($cap > 0) {
            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(amount), 0) FROM stamp_log WHERE customer_id = ? AND type = 'stamp' AND voided_at IS NULL AND created_at >= ?"
            );
            $stmt->execute([$customerId, $at->setTime(0, 0)->format('Y-m-d H:i:s')]);
            if ((int) $stmt->fetchColumn() + $amount > $cap) {
                throw new LoyaltyException("Tope diario alcanzado: máximo $cap sellos al día por cliente.");
            }
        }
    }

    /** Bloquea la fila del cliente y devuelve su saldo. */
    private function lockCustomer(int $customerId): int
    {
        $stmt = $this->pdo->prepare("SELECT stamps FROM users WHERE id = ? AND role = 'customer' FOR UPDATE");
        $stmt->execute([$customerId]);
        $current = $stmt->fetchColumn();
        if ($current === false) {
            throw new LoyaltyException('Cliente no encontrado.');
        }
        return (int) $current;
    }

    private function apply(int $customerId, int $staffId, string $type, int $amount, ?DateTimeImmutable $at, ?string $requestId = null): int
    {
        $this->pdo->beginTransaction();
        try {
            $current = $this->lockCustomer($customerId);

            // Con el cliente bloqueado, esta comprobación no tiene carreras.
            if ($requestId !== null) {
                $dup = $this->pdo->prepare('SELECT 1 FROM stamp_log WHERE request_id = ?');
                $dup->execute([$requestId]);
                if ($dup->fetchColumn() !== false) {
                    $this->pdo->commit();
                    return $current;
                }
            }

            if ($type === 'stamp') {
                $this->assertWithinLimits($customerId, $amount, $at ?? Config::now());
            }

            $balance = $type === 'stamp'
                ? StampRules::add($current, $amount)
                : StampRules::redeem($current);

            $this->pdo->prepare('UPDATE users SET stamps = ? WHERE id = ?')->execute([$balance, $customerId]);
            $this->pdo->prepare(
                'INSERT INTO stamp_log (customer_id, staff_id, type, amount, request_id, created_at) VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$customerId, $staffId, $type, $amount, $requestId, ($at ?? Config::now())->format('Y-m-d H:i:s')]);

            $this->pdo->commit();
            return $balance;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}

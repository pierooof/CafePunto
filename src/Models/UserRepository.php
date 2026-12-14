<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Phone;
use DateTimeImmutable;
use PDO;

/** Acceso a la tabla users. Todas las consultas van parametrizadas. */
final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findByPhone(string $phone): ?array
    {
        return $this->one('SELECT * FROM users WHERE phone = ?', [Phone::normalize($phone) ?? $phone]);
    }

    /** @return array<string, mixed>|null */
    public function findByToken(string $token): ?array
    {
        return $this->one('SELECT * FROM users WHERE qr_token = ?', [$token]);
    }

    public function create(string $name, string $phone, string $passwordHash, string $role, ?DateTimeImmutable $at = null, bool $isAdmin = false): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, phone, password_hash, role, is_admin, qr_token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $name,
            Phone::normalize($phone) ?? $phone,
            $passwordHash,
            $role,
            (int) $isAdmin,
            bin2hex(random_bytes(16)),
            ($at ?? Config::now())->format('Y-m-d H:i:s'),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Cambia la contraseña; $mustChange obliga a elegir otra en el siguiente acceso (contraseña temporal). */
    public function setPassword(int $id, string $passwordHash, bool $mustChange = false): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = ? WHERE id = ?')
            ->execute([$passwordHash, (int) $mustChange, $id]);
    }

    /** Genera un QR nuevo; el anterior deja de valer. */
    public function rotateQrToken(int $id): void
    {
        $this->pdo->prepare('UPDATE users SET qr_token = ? WHERE id = ?')->execute([bin2hex(random_bytes(16)), $id]);
    }

    /** Borra la cuenta de un cliente y, por la clave foránea, todo su historial. */
    public function deleteCustomer(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'customer'");
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }

    /** @return list<array<string, mixed>> */
    public function baristas(): array
    {
        return $this->pdo->query("SELECT * FROM users WHERE role = 'barista' ORDER BY is_admin DESC, name")->fetchAll();
    }

    public function deleteBarista(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'barista'");
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Busca clientes por teléfono (parcial, desde 3 dígitos) o por nombre.
     *
     * @return list<array<string, mixed>>
     */
    public function searchCustomers(string $query, int $limit = 20): array
    {
        $digits = Phone::digits($query);
        $isPhone = strlen($digits) >= 3 && strlen($digits) >= strlen($query) - 4;

        if ($isPhone) {
            $sql = "SELECT * FROM users WHERE role = 'customer' AND phone LIKE ? ORDER BY name LIMIT $limit";
            $param = '%' . $digits . '%';
        } else {
            // Escapa los comodines de LIKE para que "%" o "_" se busquen literalmente.
            $escaped = addcslashes($query, '%_\\');
            $sql = "SELECT * FROM users WHERE role = 'customer' AND name LIKE ? ORDER BY name LIMIT $limit";
            $param = '%' . $escaped . '%';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$param]);
        return $stmt->fetchAll();
    }

    /**
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    private function one(string $sql, array $params): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use DateTimeImmutable;
use PDO;

/**
 * Limita los intentos de acceso. Login (cuenta los fallos), con tres frenos:
 *  - misma IP y mismo teléfono: frena el acierto de una contraseña sin dejar que
 *    un atacante bloquee al dueño legítimo desde otra IP;
 *  - mismo teléfono desde cualquier IP: frena el ataque distribuido (umbral alto);
 *  - misma IP, muchos teléfonos: frena el barrido.
 * Registro (cuenta cada intento): frena la creación masiva de cuentas por IP.
 *
 * ponytail: la IP compartida (wifi del local) suma intentos de todos; por eso los
 * umbrales de IP son holgados. Si molesta, subirlos o pasarlos a variables de entorno.
 */
final class LoginThrottle
{
    public const MAX_PER_PAIR = 5;
    public const MAX_PER_PHONE = 30;
    public const MAX_PER_IP = 20;
    public const MAX_REGISTRATIONS_PER_IP = 15;
    public const WINDOW_SECONDS = 900; // 15 minutos

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Segundos que faltan para poder reintentar el login; 0 si no hay bloqueo. */
    public function retryAfter(string $ip, string $phone, ?DateTimeImmutable $now = null): int
    {
        return $this->wait('login', [
            ['ip = ? AND phone = ?', [$ip, $phone], self::MAX_PER_PAIR],
            ['phone = ?', [$phone], self::MAX_PER_PHONE],
            ['ip = ?', [$ip], self::MAX_PER_IP],
        ], $now ?? Config::now());
    }

    /** Segundos que faltan para poder registrar otra cuenta desde esa IP; 0 si no hay bloqueo. */
    public function registrationRetryAfter(string $ip, ?DateTimeImmutable $now = null): int
    {
        return $this->wait('register', [['ip = ?', [$ip], self::MAX_REGISTRATIONS_PER_IP]], $now ?? Config::now());
    }

    public function recordFailure(string $ip, string $phone, ?DateTimeImmutable $now = null): void
    {
        $this->record('login', $ip, $phone, $now ?? Config::now());
    }

    public function recordRegistration(string $ip, ?DateTimeImmutable $now = null): void
    {
        $this->record('register', $ip, '', $now ?? Config::now());
    }

    /** Un login correcto borra los fallos previos de ese teléfono. */
    public function clear(string $phone): void
    {
        $this->pdo->prepare("DELETE FROM login_attempts WHERE kind = 'login' AND phone = ?")->execute([$phone]);
    }

    /**
     * @param list<array{string, list<string>, int}> $checks condición SQL, valores y máximo
     */
    private function wait(string $kind, array $checks, DateTimeImmutable $now): int
    {
        $since = $now->modify('-' . self::WINDOW_SECONDS . ' seconds')->format('Y-m-d H:i:s');

        $wait = 0;
        foreach ($checks as [$where, $values, $max]) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*), MIN(created_at) FROM login_attempts WHERE kind = ? AND $where AND created_at > ?");
            $stmt->execute([$kind, ...$values, $since]);
            [$count, $oldest] = $stmt->fetch(PDO::FETCH_NUM);
            if ((int) $count >= $max) {
                // Se libera cuando caduque el intento más antiguo de la ventana.
                $free = (new DateTimeImmutable((string) $oldest, $now->getTimezone()))->getTimestamp() + self::WINDOW_SECONDS;
                $wait = max($wait, $free - $now->getTimestamp());
            }
        }
        return max(0, $wait);
    }

    private function record(string $kind, string $ip, string $phone, DateTimeImmutable $now): void
    {
        $this->pdo->prepare('INSERT INTO login_attempts (kind, ip, phone, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$kind, $ip, $phone, $now->format('Y-m-d H:i:s')]);
        // Limpieza oportunista de lo que ya no cuenta.
        $this->pdo->prepare('DELETE FROM login_attempts WHERE created_at < ?')
            ->execute([$now->modify('-' . self::WINDOW_SECONDS . ' seconds')->format('Y-m-d H:i:s')]);
    }
}

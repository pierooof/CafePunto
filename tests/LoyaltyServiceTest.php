<?php

declare(strict_types=1);

namespace Tests;

use App\Models\StampLog;
use App\Models\UserRepository;
use App\Services\LoyaltyException;
use App\Services\LoyaltyService;
use App\Services\Migrator;
use DateTimeImmutable;

final class LoyaltyServiceTest extends DatabaseTestCase
{
    private LoyaltyService $loyalty;
    private UserRepository $users;
    private int $barista;
    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->users = new UserRepository($this->pdo);
        $this->loyalty = new LoyaltyService($this->pdo);
        $this->barista = $this->users->create('Barista', '600000001', 'x', 'barista');
        $this->customer = $this->users->create('Cliente', '600000002', 'x', 'customer');
    }

    public function testMigrationsAreIdempotent(): void
    {
        $this->assertSame([], (new Migrator($this->pdo, dirname(__DIR__) . '/db/migrations'))->run());
    }

    public function testStampsAccumulateAndAreLogged(): void
    {
        $this->assertSame(1, $this->loyalty->addStamps($this->customer, $this->barista, 1));
        $this->assertSame(3, $this->loyalty->addStamps($this->customer, $this->barista, 2));

        $this->assertSame(3, (int) $this->users->find($this->customer)['stamps']);
        $history = (new StampLog($this->pdo))->history($this->customer);
        $this->assertCount(2, $history);
        $this->assertSame('Barista', $history[0]['staff_name']);
    }

    public function testRepeatedRequestIdIsIgnored(): void
    {
        $id = str_repeat('a', 32);
        $this->assertSame(2, $this->loyalty->addStamps($this->customer, $this->barista, 2, null, $id));
        $this->assertSame(2, $this->loyalty->addStamps($this->customer, $this->barista, 2, null, $id));

        $this->assertSame(2, (int) $this->users->find($this->customer)['stamps']);
        $this->assertCount(1, (new StampLog($this->pdo))->history($this->customer));
    }

    protected function tearDown(): void
    {
        \App\Core\Config::set('STAMP_DAILY_CAP', null);
        \App\Core\Config::set('STAMP_COOLDOWN_SECONDS', null);
    }

    public function testDailyCapAndCooldownAreOptionalAndEnforced(): void
    {
        $now = new DateTimeImmutable('2026-10-18 12:00:00');
        $this->loyalty->addStamps($this->customer, $this->barista, 2, $now->modify('-1 minute'));
        $this->loyalty->addStamps($this->customer, $this->barista, 2, $now); // sin reglas: pasa

        \App\Core\Config::set('STAMP_DAILY_CAP', '5');
        try {
            $this->loyalty->addStamps($this->customer, $this->barista, 2, $now->modify('+1 hour'));
            $this->fail('Debió aplicar el tope diario');
        } catch (LoyaltyException $e) {
            $this->assertStringContainsString('Tope diario', $e->getMessage());
        }
        $this->assertSame(5, $this->loyalty->addStamps($this->customer, $this->barista, 1, $now->modify('+1 hour')));
        // Otro día vuelve a contar desde cero.
        $this->assertSame(7, $this->loyalty->addStamps($this->customer, $this->barista, 2, $now->modify('+1 day')));

        \App\Core\Config::set('STAMP_DAILY_CAP', null);
        \App\Core\Config::set('STAMP_COOLDOWN_SECONDS', '600');
        $this->expectException(LoyaltyException::class);
        $this->loyalty->addStamps($this->customer, $this->barista, 1, $now->modify('+1 day +5 minutes'));
    }

    public function testMovementsListEveryoneOrOneBarista(): void
    {
        $other = $this->users->create('Otro', '600000009', 'x', 'barista');
        $this->loyalty->addStamps($this->customer, $this->barista, 1);
        $this->loyalty->addStamps($this->customer, $other, 2);

        $log = new StampLog($this->pdo);
        $this->assertCount(2, $log->movements(null, 10));
        $mine = $log->movements($this->barista, 10);
        $this->assertCount(1, $mine);
        $this->assertSame('Cliente', $mine[0]['customer_name']);
        $this->assertCount(1, $log->movements(null, 1, 1));
    }

    public function testPasswordResetQrRotationAndAccountDeletion(): void
    {
        $this->loyalty->addStamps($this->customer, $this->barista, 2);
        $qr = $this->users->find($this->customer)['qr_token'];

        $this->users->setPassword($this->customer, 'nuevo-hash', true);
        $row = $this->users->find($this->customer);
        $this->assertSame('nuevo-hash', $row['password_hash']);
        $this->assertSame(1, (int) $row['must_change_password']);
        $this->users->setPassword($this->customer, 'otro-hash');
        $this->assertSame(0, (int) $this->users->find($this->customer)['must_change_password']);

        $this->users->rotateQrToken($this->customer);
        $this->assertNotSame($qr, $this->users->find($this->customer)['qr_token']);
        $this->assertNull($this->users->findByToken($qr));

        $this->assertFalse($this->users->deleteCustomer($this->barista), 'nunca borra baristas');
        $this->assertTrue($this->users->deleteCustomer($this->customer));
        $this->assertNull($this->users->find($this->customer));
        $this->assertSame([], (new StampLog($this->pdo))->history($this->customer), 'el historial se borra en cascada');
    }

    public function testUndoRestoresBalanceAndVoidsTheMovement(): void
    {
        $now = new DateTimeImmutable('2026-10-18 12:00:00');
        $this->loyalty->addStamps($this->customer, $this->barista, 2, $now->modify('-1 hour'));
        $this->loyalty->addStamps($this->customer, $this->barista, 3, $now->modify('-1 minute'));

        $this->assertSame(3, $this->loyalty->undoable($this->customer, $this->barista, false, $now)['amount'] ?? null);
        $this->assertSame(2, $this->loyalty->undo($this->customer, $this->barista, false, $now));
        $this->assertSame(2, (int) $this->users->find($this->customer)['stamps']);

        $log = new StampLog($this->pdo);
        $this->assertSame(2, $log->stampsSince($now->modify('-1 day')));
        $history = $log->history($this->customer);
        $this->assertNotNull($history[0]['voided_at']);
        $this->assertNull($history[1]['voided_at']);
    }

    public function testUndoIsLimitedByWindowAndAuthor(): void
    {
        $other = $this->users->create('Otro barista', '600000009', 'x', 'barista');
        $now = new DateTimeImmutable('2026-10-18 12:00:00');
        $this->loyalty->addStamps($this->customer, $this->barista, 1, $now->modify('-10 minutes'));

        $this->assertNull($this->loyalty->undoable($this->customer, $this->barista, false, $now), 'fuera de ventana');
        $this->assertNull($this->loyalty->undoable($this->customer, $other, true, $now), 'ni un admin, fuera de ventana');

        $this->loyalty->addStamps($this->customer, $this->barista, 1, $now->modify('-1 minute'));
        $this->assertNull($this->loyalty->undoable($this->customer, $other, false, $now), 'otro barista');
        $this->assertNotNull($this->loyalty->undoable($this->customer, $other, true, $now), 'un admin sí');

        $this->expectException(LoyaltyException::class);
        $this->loyalty->undo($this->customer, $other, false, $now);
    }

    public function testUndoRedeemGivesTheCardBack(): void
    {
        $this->loyalty->addStamps($this->customer, $this->barista, 10);
        $this->loyalty->redeem($this->customer, $this->barista);
        $this->assertSame(10, $this->loyalty->undo($this->customer, $this->barista, false));

        $top = (new StampLog($this->pdo))->topCustomers(5);
        $this->assertSame(0, (int) $top[0]['redeems']);
    }

    public function testPhonesAreCanonicalWhenStoredAndLookedUp(): void
    {
        $id = $this->users->create('Ana', '655 444 333', 'x', 'customer');
        $this->assertSame('+34655444333', $this->users->find($id)['phone']);
        $this->assertSame($id, (int) $this->users->findByPhone('+34 655444333')['id']);
        $this->assertSame($id, (int) $this->users->findByPhone('655444333')['id']);
    }

    public function testStampLogVersionChangesWithEveryMovement(): void
    {
        $log = new StampLog($this->pdo);
        $v0 = $log->version($this->customer);
        $this->loyalty->addStamps($this->customer, $this->barista, 1);
        $v1 = $log->version($this->customer);
        $this->loyalty->undo($this->customer, $this->barista, false);
        $this->assertNotSame($v0, $v1);
        $this->assertNotSame($v1, $log->version($this->customer));
    }

    public function testCannotExceedGoalAndFailedAddLeavesNoTrace(): void
    {
        $this->loyalty->addStamps($this->customer, $this->barista, 9);
        try {
            $this->loyalty->addStamps($this->customer, $this->barista, 2);
            $this->fail('Debió rechazar el exceso de sellos');
        } catch (LoyaltyException) {
        }
        $this->assertSame(9, (int) $this->users->find($this->customer)['stamps']);
        $this->assertCount(1, (new StampLog($this->pdo))->history($this->customer));
    }

    public function testRedeemOnlyWithFullCardAndResetsBalance(): void
    {
        $this->loyalty->addStamps($this->customer, $this->barista, 5);
        try {
            $this->loyalty->redeem($this->customer, $this->barista);
            $this->fail('Debió rechazar el canje con la tarjeta incompleta');
        } catch (LoyaltyException) {
        }

        $this->loyalty->addStamps($this->customer, $this->barista, 5);
        $this->loyalty->redeem($this->customer, $this->barista);
        $this->assertSame(0, (int) $this->users->find($this->customer)['stamps']);
    }

    public function testStatsAndRankingAreComputedFromLog(): void
    {
        $other = $this->users->create('Otro', '600000003', 'x', 'customer');
        $now = new DateTimeImmutable('2026-10-18 12:00:00');

        $this->loyalty->addStamps($this->customer, $this->barista, 10, $now->modify('-40 days'));
        $this->loyalty->redeem($this->customer, $this->barista, $now->modify('-39 days'));
        $this->loyalty->addStamps($this->customer, $this->barista, 2, $now->modify('-1 hour'));
        $this->loyalty->addStamps($other, $this->barista, 3, $now->modify('-2 hours'));
        $this->loyalty->addStamps($other, $this->barista, 1, $now->modify('-5 days'));

        $log = new StampLog($this->pdo);
        $this->assertSame(5, $log->stampsSince($now->setTime(0, 0)));
        $this->assertSame(0, $log->redeemsSince($now->modify('first day of this month')->setTime(0, 0)));
        $this->assertSame(1, $log->redeemsSince($now->modify('-60 days')));

        $top = $log->topCustomers(5);
        $this->assertSame('Cliente', $top[0]['name']);
        $this->assertSame(12, (int) $top[0]['total_stamps']);
        $this->assertSame(1, (int) $top[0]['redeems']);
    }

    public function testBaristasAreListedAdminsFirstAndCanBeDeleted(): void
    {
        $admin = $this->users->create('Zoe', '600000010', 'x', 'barista', null, true);
        $names = array_column($this->users->baristas(), 'name');
        $this->assertSame(['Zoe', 'Barista'], $names);

        $this->assertTrue($this->users->deleteBarista($admin));
        $this->assertFalse($this->users->deleteBarista($admin));
        // deleteBarista nunca borra clientes
        $this->assertFalse($this->users->deleteBarista($this->customer));
    }

    public function testDeletingABaristaKeepsTheCustomerHistory(): void
    {
        $this->loyalty->addStamps($this->customer, $this->barista, 2);
        $this->users->deleteBarista($this->barista);

        $history = (new StampLog($this->pdo))->history($this->customer);
        $this->assertCount(1, $history);
        $this->assertNull($history[0]['staff_name']);
    }

    public function testSearchByPhoneAndName(): void
    {
        $this->users->create('Álvaro Ruiz', '611222333', 'x', 'customer');
        $this->users->create('Marta Ruiz', '622333444', 'x', 'customer');

        $this->assertCount(1, $this->users->searchCustomers('222 333'));
        $this->assertCount(2, $this->users->searchCustomers('ruiz'));
        $this->assertCount(0, $this->users->searchCustomers('%'));
        // Los baristas nunca salen en la búsqueda de clientes.
        $this->assertCount(0, $this->users->searchCustomers('600000001'));
    }
}

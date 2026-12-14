<?php

declare(strict_types=1);

namespace Tests;

use App\Core\DbSessionHandler;

final class DbSessionHandlerTest extends DatabaseTestCase
{
    public function testWriteReadAndDestroy(): void
    {
        $h = new DbSessionHandler($this->pdo, 3600);
        $this->assertSame('', $h->read('abc'));
        $this->assertFalse($h->validateId('abc'));

        $h->write('abc', 'user_id|i:7;');
        $this->assertTrue($h->validateId('abc'));
        $this->assertSame('user_id|i:7;', (new DbSessionHandler($this->pdo, 3600))->read('abc'));

        $h->destroy('abc');
        $this->assertSame('', $h->read('abc'));
    }

    public function testExpiredSessionsAreIgnoredAndCollected(): void
    {
        $this->pdo->prepare('INSERT INTO sessions (id, data, updated_at) VALUES (?, ?, ?)')->execute(['old', 'x', time() - 7200]);
        $h = new DbSessionHandler($this->pdo, 3600);

        $this->assertSame('', $h->read('old'));
        $this->assertFalse($h->validateId('old'));
        $this->assertSame(1, $h->gc(3600));
    }

    /** Una petición que no cambia la sesión no debe pisar lo que otra haya escrito entre medias. */
    public function testUnchangedSessionDoesNotOverwriteConcurrentWrite(): void
    {
        $a = new DbSessionHandler($this->pdo, 3600);
        $a->write('s', 'v1');

        $poll = new DbSessionHandler($this->pdo, 3600);
        $poll->read('s');

        (new DbSessionHandler($this->pdo, 3600))->write('s', 'v2'); // otra petición cambia la sesión
        $poll->write('s', 'v1');                                    // el sondeo la devuelve sin cambios

        $this->assertSame('v2', (new DbSessionHandler($this->pdo, 3600))->read('s'));
    }
}

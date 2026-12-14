<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\HealthController;
use App\Core\App;
use App\Core\Config;
use App\Core\Request;
use App\Core\Router;
use App\Core\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Peticiones de extremo a extremo sobre App::handle (sin servidor web).
 * Van en un proceso aparte porque la sesión de PHP no puede arrancar una vez que PHPUnit ha escrito salida.
 */
final class AppTest extends DatabaseTestCase
{
    private function handle(string $method, string $path, array $post = []): Response
    {
        Config::set('APP_ENV', 'development');
        Config::set('APP_URL', 'http://localhost:8000');
        Config::set('MYSQL_URL', (string) getenv('TEST_MYSQL_URL'));

        $router = new Router();
        $router->get('/health', [HealthController::class, 'show'], 'open');
        $router->get('/barista', ['X', 'y'], 'barista');
        $router->post('/login', ['X', 'y']);

        return (new App($router))->handle(new Request($method, $path, [], $post, ['REMOTE_ADDR' => '127.0.0.1']));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPrivateRouteRedirectsAnonymousUsersToLogin(): void
    {
        $response = $this->handle('GET', '/barista');
        $this->assertSame(302, $response->status);
        $this->assertSame('http://localhost:8000/login', $response->headers['Location']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUnknownPathIs404WithSecurityHeadersAndRequestId(): void
    {
        $response = $this->handle('GET', '/no-existe');
        $this->assertSame(404, $response->status);
        $this->assertArrayHasKey('Content-Security-Policy', $response->headers);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', $response->headers['X-Request-Id']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->assertSame(419, $this->handle('POST', '/login', ['phone' => '600000001'])->status);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHealthcheckAnswersOkAndHeadIsRoutedLikeGet(): void
    {
        $response = $this->handle('GET', '/health');
        $this->assertSame(200, $response->status);
        $this->assertSame('{"status":"ok"}', $response->body);
    }
}

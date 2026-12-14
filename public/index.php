<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\BaristaController;
use App\Controllers\CustomerController;
use App\Controllers\HealthController;
use App\Controllers\IconController;
use App\Controllers\MovementsController;
use App\Controllers\PageController;
use App\Controllers\SeoController;
use App\Controllers\TeamController;
use App\Core\App;
use App\Core\Request;
use App\Core\Router;

// Servidor embebido de PHP (desarrollo): deja que sirva los ficheros estáticos.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    if (is_file($file) && $file !== __FILE__) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

$router = new Router();
$router->get('/health', [HealthController::class, 'show'], 'open');
$router->get('/robots.txt', [SeoController::class, 'robots'], 'open');
$router->get('/sitemap.xml', [SeoController::class, 'sitemap'], 'open');
$router->get('/touch-icon', [IconController::class, 'touchIcon'], 'open');

$router->get('/', [AuthController::class, 'home']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->post('/logout', [AuthController::class, 'logout'], 'auth');

$router->get('/privacidad', [PageController::class, 'privacy']);

$router->get('/account', [AccountController::class, 'show'], 'auth');
$router->post('/account/password', [AccountController::class, 'password'], 'auth');
$router->get('/account/export', [AccountController::class, 'export'], 'customer');
$router->post('/account/qr', [AccountController::class, 'rotateQr'], 'customer');
$router->post('/account/delete', [AccountController::class, 'delete'], 'customer');

$router->get('/card', [CustomerController::class, 'card'], 'customer');
$router->get('/card/state', [CustomerController::class, 'state'], 'customer');
$router->get('/c/{token}', [CustomerController::class, 'scan'], 'auth');

$router->get('/barista', [BaristaController::class, 'dashboard'], 'barista');
$router->get('/barista/search', [BaristaController::class, 'search'], 'barista');
$router->get('/barista/customers/{id}', [BaristaController::class, 'show'], 'barista');
$router->post('/barista/customers/{id}/stamps', [BaristaController::class, 'stamp'], 'barista');
$router->post('/barista/customers/{id}/redeem', [BaristaController::class, 'redeem'], 'barista');
$router->post('/barista/customers/{id}/undo', [BaristaController::class, 'undo'], 'barista');
$router->post('/barista/customers/{id}/password', [BaristaController::class, 'resetPassword'], 'barista');

$router->get('/barista/movements', [MovementsController::class, 'index'], 'admin');
$router->get('/barista/movements.csv', [MovementsController::class, 'csv'], 'admin');

$router->get('/barista/team', [TeamController::class, 'index'], 'admin');
$router->post('/barista/team', [TeamController::class, 'create'], 'admin');
$router->post('/barista/team/{id}/delete', [TeamController::class, 'delete'], 'admin');
$router->post('/barista/team/{id}/password', [TeamController::class, 'resetPassword'], 'admin');

(new App($router))->handle(Request::fromGlobals())->send();

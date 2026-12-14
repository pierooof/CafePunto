<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\StampLog;
use App\Models\UserRepository;

/** Mi cuenta: cambiar contraseña y, para clientes, exportar datos, renovar el QR y borrar la cuenta. */
final class AccountController
{
    public function show(Request $request, array $params): Response
    {
        return $this->page();
    }

    public function password(Request $request, array $params): Response
    {
        $user = Auth::user();
        $current = (string) ($request->post['current'] ?? '');
        $new = (string) ($request->post['password'] ?? '');

        $errors = [];
        if (!password_verify($current, (string) $user['password_hash'])) {
            $errors['current'] = 'La contraseña actual no es correcta.';
        }
        if (mb_strlen($new) < 8 || strlen($new) > 72) {
            $errors['password'] = 'La contraseña debe tener entre 8 y 72 caracteres.';
        } elseif ($new === $current) {
            $errors['password'] = 'Elige una contraseña distinta de la actual.';
        }
        if ($errors !== []) {
            return $this->page($errors, 422);
        }

        (new UserRepository(Database::connect()))->setPassword((int) $user['id'], password_hash($new, PASSWORD_DEFAULT));
        Session::login((int) $user['id']); // id de sesión nuevo tras cambiar la credencial
        Session::flash('success', 'Contraseña cambiada.');
        return Response::redirect(Auth::home($user));
    }

    /** Descarga de todos los datos del cliente (derecho de acceso y portabilidad). */
    public function export(Request $request, array $params): Response
    {
        $user = Auth::user();
        $movements = (new StampLog(Database::connect()))->history((int) $user['id'], 100000);
        $data = [
            'exportado' => Config::now()->format('c'),
            'cuenta' => ['nombre' => $user['name'], 'telefono' => $user['phone'], 'alta' => $user['created_at'], 'sellos' => (int) $user['stamps']],
            'movimientos' => array_map(static fn (array $m): array => [
                'fecha' => $m['created_at'],
                'tipo' => $m['type'] === 'redeem' ? 'canje' : 'sello',
                'sellos' => (int) $m['amount'],
                'barista' => $m['staff_name'],
                'anulado' => $m['voided_at'] !== null,
            ], $movements),
        ];
        return new Response(
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            200,
            ['Content-Type' => 'application/json; charset=utf-8', 'Content-Disposition' => 'attachment; filename="mis-datos-cafepunto.json"'],
        );
    }

    public function rotateQr(Request $request, array $params): Response
    {
        (new UserRepository(Database::connect()))->rotateQrToken((int) Auth::user()['id']);
        Session::flash('success', 'QR renovado. El anterior ya no funciona.');
        return Response::redirect('/card');
    }

    public function delete(Request $request, array $params): Response
    {
        $user = Auth::user();
        if (!password_verify((string) ($request->post['password'] ?? ''), (string) $user['password_hash'])) {
            return $this->page(['delete' => 'La contraseña no es correcta.'], 422);
        }
        (new UserRepository(Database::connect()))->deleteCustomer((int) $user['id']);

        Auth::logout();
        return Response::redirect('/?cuenta=borrada'); // la sesión ya no existe: el aviso va en la URL
    }

    /** @param array<string, string> $errors */
    private function page(array $errors = [], int $status = 200): Response
    {
        $user = Auth::user();
        return View::page('account', [
            'title' => 'Mi cuenta',
            'user' => $user,
            'errors' => $errors,
            'mustChange' => (int) $user['must_change_password'] === 1,
        ], $status);
    }
}

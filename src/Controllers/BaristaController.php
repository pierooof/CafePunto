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
use App\Services\LoginThrottle;
use App\Services\LoyaltyException;
use App\Services\LoyaltyService;
use App\Services\StampRules;

final class BaristaController
{
    /** Panel: búsqueda, escáner QR y estadísticas. */
    public function dashboard(Request $request, array $params): Response
    {
        $log = new StampLog(Database::connect());
        $now = Config::now();

        return View::page('barista/dashboard', [
            'title' => 'Panel',
            'isAdmin' => $this->isAdmin(),
            'scripts' => ['scan.js', 'search.js'],
            'stampsToday' => $log->stampsSince($now->setTime(0, 0)),
            'redeemsMonth' => $log->redeemsSince($now->modify('first day of this month')->setTime(0, 0)),
            'customers' => $log->customerCount(),
            'perDay' => $log->stampsPerDay($now),
            'wide' => true,
            'top' => $log->topCustomers(5),
        ]);
    }

    public function search(Request $request, array $params): Response
    {
        $query = mb_substr($request->input('q'), 0, 60);
        $results = mb_strlen($query) >= 2
            ? (new UserRepository(Database::connect()))->searchCustomers($query)
            : [];

        // Búsqueda incremental del panel (search.js).
        if ($request->input('format') === 'json') {
            return Response::json(['results' => array_map(static fn (array $r): array => [
                'id' => (int) $r['id'],
                'name' => $r['name'],
                'phone' => phone_fmt($r['phone']),
                'stamps' => (int) $r['stamps'],
            ], array_slice($results, 0, 8))]);
        }
        if (count($results) === 1) {
            return Response::redirect('/barista/customers/' . $results[0]['id']);
        }
        return View::page('barista/search', [
            'title' => 'Buscar cliente',
            'query' => $query,
            'results' => $results,
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        $customer = $this->customer($params);
        if ($customer === null) {
            return View::error(404, 'Cliente no encontrado', 'No existe ningún cliente con ese identificador.');
        }
        return View::page('barista/customer', [
            'title' => $customer['name'],
            'customer' => $customer,
            'goal' => StampRules::GOAL,
            'history' => (new StampLog(Database::connect()))->history((int) $customer['id']),
            'dates' => (new StampLog(Database::connect()))->cardDates((int) $customer['id']),
            'wide' => true,
            'undo' => (new LoyaltyService(Database::connect()))->undoable((int) $customer['id'], (int) Auth::user()['id'], $this->isAdmin()),
            'scripts' => ['live.js'],
        ]);
    }

    public function stamp(Request $request, array $params): Response
    {
        $customer = $this->customer($params);
        if ($customer === null) {
            return View::error(404, 'Cliente no encontrado', 'No existe ningún cliente con ese identificador.');
        }

        try {
            $amount = (int) $request->input('amount');
            $balance = (new LoyaltyService(Database::connect()))->addStamps((int) $customer['id'], (int) Auth::user()['id'], $amount, null, $this->requestId($request));
            Session::flash('success', sprintf('%s lleva %d de %d sellos.', $customer['name'], $balance, StampRules::GOAL));
        } catch (LoyaltyException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/barista/customers/' . $customer['id']);
    }

    public function redeem(Request $request, array $params): Response
    {
        $customer = $this->customer($params);
        if ($customer === null) {
            return View::error(404, 'Cliente no encontrado', 'No existe ningún cliente con ese identificador.');
        }

        try {
            (new LoyaltyService(Database::connect()))->redeem((int) $customer['id'], (int) Auth::user()['id'], null, $this->requestId($request));
            Session::flash('success', 'Bebida gratis canjeada. ¡Que la disfrute!');
        } catch (LoyaltyException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/barista/customers/' . $customer['id']);
    }

    public function undo(Request $request, array $params): Response
    {
        $customer = $this->customer($params);
        if ($customer === null) {
            return View::error(404, 'Cliente no encontrado', 'No existe ningún cliente con ese identificador.');
        }

        try {
            $balance = (new LoyaltyService(Database::connect()))->undo((int) $customer['id'], (int) Auth::user()['id'], $this->isAdmin());
            Session::flash('success', sprintf('Movimiento deshecho: %s vuelve a %d de %d sellos.', $customer['name'], $balance, StampRules::GOAL));
        } catch (LoyaltyException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/barista/customers/' . $customer['id']);
    }

    /** Contraseña olvidada: se genera una temporal que el barista dicta al cliente. */
    public function resetPassword(Request $request, array $params): Response
    {
        $customer = $this->customer($params);
        if ($customer === null) {
            return View::error(404, 'Cliente no encontrado', 'No existe ningún cliente con ese identificador.');
        }
        $temp = Auth::temporaryPassword();
        (new UserRepository(Database::connect()))->setPassword((int) $customer['id'], password_hash($temp, PASSWORD_DEFAULT), true);
        (new LoginThrottle(Database::connect()))->clear($customer['phone']);
        Session::flash('success', sprintf('Contraseña temporal de %s: %s. Díctasela al cliente; tendrá que cambiarla al entrar.', $customer['name'], $temp));
        return Response::redirect('/barista/customers/' . $customer['id']);
    }

    private function isAdmin(): bool
    {
        return (int) Auth::user()['is_admin'] === 1;
    }

    /** Token del formulario contra dobles envíos; null si falta o no tiene el formato esperado. */
    private function requestId(Request $request): ?string
    {
        $id = $request->input('request_id');
        return preg_match('/^[a-f0-9]{32}$/', $id) === 1 ? $id : null;
    }

    /** @param array<string, string> $params @return array<string, mixed>|null */
    private function customer(array $params): ?array
    {
        $user = (new UserRepository(Database::connect()))->find((int) $params['id']);
        return $user !== null && $user['role'] === 'customer' ? $user : null;
    }
}

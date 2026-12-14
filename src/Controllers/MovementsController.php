<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\StampLog;
use App\Models\UserRepository;

/** Auditoría de movimientos: solo administradores (ver App::authorize). */
final class MovementsController
{
    private const PAGE = 50;
    private const CSV_MAX = 50000;

    public function index(Request $request, array $params): Response
    {
        $staff = $this->staff($request);
        $page = max(1, (int) $request->input('page'));
        // Se pide una fila de más para saber si hay página siguiente.
        $rows = (new StampLog(Database::connect()))->movements($staff, self::PAGE + 1, ($page - 1) * self::PAGE);

        return View::page('barista/movements', [
            'title' => 'Movimientos',
            'rows' => array_slice($rows, 0, self::PAGE),
            'hasNext' => count($rows) > self::PAGE,
            'page' => $page,
            'staff' => $staff,
            'team' => (new UserRepository(Database::connect()))->baristas(),
        ]);
    }

    public function csv(Request $request, array $params): Response
    {
        $rows = (new StampLog(Database::connect()))->movements($this->staff($request), self::CSV_MAX);

        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea bien los acentos
        fputcsv($out, ['fecha', 'cliente', 'tipo', 'sellos', 'barista', 'anulado'], ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($out, array_map(self::safe(...), [
                $r['created_at'],
                $r['customer_name'],
                $r['type'] === 'redeem' ? 'canje' : 'sello',
                (string) $r['amount'],
                (string) ($r['staff_name'] ?? ''),
                $r['voided_at'] ? 'sí' : 'no',
            ]), ',', '"', '');
        }
        rewind($out);

        return new Response((string) stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="movimientos.csv"',
        ]);
    }

    private function staff(Request $request): ?int
    {
        $id = (int) $request->input('staff');
        return $id > 0 ? $id : null;
    }

    /** Evita que Excel ejecute como fórmula un nombre que empiece por = + - @. */
    private static function safe(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'" . $value : $value;
    }
}

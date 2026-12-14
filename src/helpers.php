<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;

/** Escapa para HTML. Úsalo en TODA salida de datos en las plantillas. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Campo oculto con el token CSRF para formularios POST. */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** Ruta de un fichero de public/assets con la fecha de modificación para romper la caché. */
function asset(string $file): string
{
    $mtime = @filemtime(dirname(__DIR__) . '/public/assets/' . $file) ?: 0;
    return '/assets/' . $file . '?v=' . $mtime;
}

/** "+34600123456" -> "600 123 456" (los números de otro país se muestran tal cual). */
function phone_fmt(string $phone): string
{
    $code = Config::defaultCountryCode();
    if (!str_starts_with($phone, $code)) {
        return $phone;
    }
    $national = substr($phone, strlen($code));
    return preg_match('/^\d{9}$/', $national) === 1 ? trim(chunk_split($national, 3, ' ')) : $phone;
}

/** "2026-10-18 17:05:00" -> "18 oct" */
function date_short(string $datetime): string
{
    static $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($datetime);
    return date('j', $t) . ' ' . $months[(int) date('n', $t) - 1];
}

/** "2026-10-18 17:05:00" -> "octubre 2026" */
function month_es(string $datetime): string
{
    static $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $t = strtotime($datetime);
    return $months[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
}

/** "2026-10-18 17:05:00" -> "18 oct 2026, 17:05" */
function date_es(string $datetime): string
{
    static $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($datetime);
    return date('j', $t) . ' ' . $months[(int) date('n', $t) - 1] . ' ' . date('Y, H:i', $t);
}

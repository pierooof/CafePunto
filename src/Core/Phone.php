<?php

declare(strict_types=1);

namespace App\Core;

final class Phone
{
    /**
     * Normaliza un teléfono a formato internacional (+34612345678): quita espacios,
     * puntos, guiones y paréntesis, convierte el prefijo 00 en + y, si no trae
     * prefijo, añade el del país por defecto (DEFAULT_COUNTRY_CODE). Así "612 345 678"
     * y "+34 612 345 678" son la misma cuenta. Exige entre 9 y 15 dígitos; null si no es válido.
     *
     * ponytail: un número con el código de país pero sin "+" ("34612345678") se toma como nacional.
     */
    public static function normalize(string $raw): ?string
    {
        $clean = preg_replace('/[\s.\-()]/', '', $raw) ?? '';
        if (str_starts_with($clean, '00')) {
            $clean = '+' . substr($clean, 2);
        }
        if ($clean !== '' && $clean[0] !== '+') {
            $clean = Config::defaultCountryCode() . $clean;
        }
        return preg_match('/^\+\d{9,15}$/', $clean) === 1 ? $clean : null;
    }

    /** Solo los dígitos, para búsquedas parciales ("612 34" -> "61234"). */
    public static function digits(string $raw): string
    {
        return preg_replace('/\D/', '', $raw) ?? '';
    }
}

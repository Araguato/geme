<?php

namespace App\Services;

/**
 * Formato de los datos con que se identifica un cliente. Solo valida la forma:
 * no comprueba que la cédula pertenezca a quien la escribe.
 */
class CustomerIdentity
{
    /** «v 12.345.678» → «V12345678». Sin letra se asume V. Null si el formato no sirve. */
    public static function document(?string $value): ?string
    {
        $clean = strtoupper((string) preg_replace('/[\s.\-]+/', '', (string) $value));

        if (preg_match('/^\d{5,9}$/', $clean)) {
            return 'V' . $clean;
        }

        if (preg_match('/^[VE]\d{5,9}$/', $clean) || preg_match('/^[JGPC]\d{7,10}$/', $clean)) {
            return $clean;
        }

        return null;
    }

    /** Teléfono en formato internacional sin «+» (0414… → 58414…). Null si no es un número completo. */
    public static function phone(?string $value): ?string
    {
        if (!preg_match('/^[\d\s.\-+()]+$/', trim((string) $value))) {
            return null;
        }

        $number = CustomerInsightsService::whatsappNumber($value);

        return $number && strlen($number) >= 11 && strlen($number) <= 15 ? $number : null;
    }

    /** Tipo de documento de la ficha de cliente. */
    public static function documentType(string $document): string
    {
        return match ($document[0]) {
            'J', 'G', 'C' => 'RIF',
            'P' => 'PASAPORTE',
            default => 'CI',
        };
    }
}

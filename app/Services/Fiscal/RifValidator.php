<?php

namespace App\Services\Fiscal;

/**
 * Validación de formato y dígito verificador (Módulo 11 oficial del SENIAT) para RIF y cédula.
 * Acepta "J-12345678-4", "J123456784", "V-12345678", "E-81234567".
 * Si el valor tiene 9 dígitos (RIF completo con verificador), comprueba el dígito Módulo 11.
 */
class RifValidator
{
    /** Pesos por tipo de contribuyente según algoritmo Módulo 11 del SENIAT. */
    private const TYPE_WEIGHTS = [
        'V' => 1,
        'E' => 2,
        'J' => 3,
        'C' => 3,
        'P' => 4,
        'G' => 5,
    ];

    private const DIGIT_FACTORS = [3, 2, 7, 6, 5, 4, 3, 2];

    /**
     * Calcula el dígito verificador SENIAT (Módulo 11) para un tipo + 8 dígitos.
     */
    public static function expectedCheckDigit(string $type, string $eightDigits): ?int
    {
        $type = strtoupper($type);
        if (!isset(self::TYPE_WEIGHTS[$type]) || !preg_match('/^\d{8}$/', $eightDigits)) {
            return null;
        }

        $sum = self::TYPE_WEIGHTS[$type] * 4;
        foreach (self::DIGIT_FACTORS as $i => $factor) {
            $sum += ((int) $eightDigits[$i]) * $factor;
        }

        $check = 11 - ($sum % 11);

        return $check >= 10 ? 0 : $check;
    }

    /** @return array{type:string,number:string,verifier:?string,verifier_valid:?bool,normalized:string}|null */
    public static function parse(?string $value): ?array
    {
        $v = strtoupper(preg_replace('/[\s.\-]/', '', (string) $value));

        if (preg_match('/^([VEJGPC])(\d{7,9})$/', $v, $m)) {
            $type = $m[1];
            $digits = $m[2];
        } else {
            return null;
        }

        // Persona jurídica / gubernamental / comunal: RIF con 9 dígitos (8 + verificador Módulo 11).
        if (in_array($type, ['J', 'G', 'C'], true)) {
            if (strlen($digits) !== 9) {
                return null;
            }
            $number = substr($digits, 0, 8);
            $verifier = substr($digits, 8);
            $expected = self::expectedCheckDigit($type, $number);
            $verifierValid = $expected !== null && ((int) $verifier === $expected);

            return [
                'type' => $type,
                'number' => $number,
                'verifier' => $verifier,
                'verifier_valid' => $verifierValid,
                'normalized' => "$type-$number-$verifier",
            ];
        }

        // V/E/P: con 9 dígitos (RIF completo con dígito verificador) o cédula/pasaporte de 7-8 dígitos.
        if (strlen($digits) === 9) {
            $number = substr($digits, 0, 8);
            $verifier = substr($digits, 8);
            $expected = self::expectedCheckDigit($type, $number);
            $verifierValid = $expected !== null && ((int) $verifier === $expected);

            return [
                'type' => $type,
                'number' => $number,
                'verifier' => $verifier,
                'verifier_valid' => $verifierValid,
                'normalized' => "$type-$number-$verifier",
            ];
        }

        return [
            'type' => $type,
            'number' => $digits,
            'verifier' => null,
            'verifier_valid' => null,
            'normalized' => "$type-$digits",
        ];
    }

    /**
     * Devuelve true solo si el formato es válido y, cuando trae dígito verificador,
     * dicho dígito cumple el algoritmo Módulo 11 del SENIAT.
     */
    public static function isValid(?string $value): bool
    {
        $parsed = self::parse($value);
        if ($parsed === null) {
            return false;
        }

        return $parsed['verifier_valid'] !== false;
    }
}

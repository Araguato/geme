<?php

namespace App\Services\Fiscal;

use App\Models\Setting;

/**
 * Modo de operación fiscal de la instalación:
 * - 'fiscal' (por defecto): empresa formalizada ante el SENIAT (RIF obligatorio, emisión y libros activos).
 * - 'pre_fiscal': comercio informal o en etapa previa a formalización (RIF opcional, tickets marcados
 *   como comprobante interno sin validez fiscal y emisión fiscal externa desactivada).
 */
class OperationMode
{
    public const SETTING_KEY = 'operation_mode';
    public const FORMALIZED_AT_KEY = 'fiscal_formalized_at';

    public const FISCAL = 'fiscal';
    public const PRE_FISCAL = 'pre_fiscal';

    public const LABELS = [
        self::FISCAL => 'Fiscal (empresa formalizada ante el SENIAT)',
        self::PRE_FISCAL => 'Pre-fiscal (comercio informal / etapa previa a formalización)',
    ];

    public static function current(): string
    {
        $mode = (string) Setting::get(self::SETTING_KEY, self::FISCAL);

        return $mode === self::PRE_FISCAL ? self::PRE_FISCAL : self::FISCAL;
    }

    public static function isPreFiscal(): bool
    {
        return self::current() === self::PRE_FISCAL;
    }

    public static function isFiscal(): bool
    {
        return !self::isPreFiscal();
    }

    public static function set(string $mode): void
    {
        $previous = self::current();
        $normalized = $mode === self::PRE_FISCAL ? self::PRE_FISCAL : self::FISCAL;

        Setting::set(self::SETTING_KEY, $normalized);

        if ($normalized === self::PRE_FISCAL) {
            // En modo pre-fiscal nunca debe quedar activo un proveedor fiscal externo
            Setting::set('fiscal_provider', 'none');
        } elseif ($previous === self::PRE_FISCAL && !Setting::get(self::FORMALIZED_AT_KEY)) {
            Setting::set(self::FORMALIZED_AT_KEY, now()->toIso8601String());
        }
    }
}

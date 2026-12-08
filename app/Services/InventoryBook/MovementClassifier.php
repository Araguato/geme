<?php

namespace App\Services\InventoryBook;

use Illuminate\Support\Str;

/**
 * Clasifica cada movimiento de inventario en una categoría del libro de entradas y
 * salidas (art. 177 del Reglamento de la LISR). La categoría se guarda en
 * stock_movements.category al crear el movimiento y no cambia después.
 */
class MovementClassifier
{
    /** Categorías del libro: código => [etiqueta, columna del libro]. */
    public const CATEGORIES = [
        'inventario_inicial' => ['Inventario inicial / carga', 'entrada'],
        'compra' => ['Compras', 'entrada'],
        'devolucion_venta' => ['Devoluciones de clientes', 'entrada'],
        'ajuste_entrada' => ['Ajustes y sobrantes', 'entrada'],
        'venta' => ['Ventas', 'salida'],
        'devolucion_compra' => ['Devoluciones a proveedores', 'salida'],
        'garantia' => ['Cambios por garantía', 'salida'],
        'merma' => ['Mermas (dañado, vencido)', 'salida'],
        'ajuste_salida' => ['Ajustes y faltantes', 'salida'],
        'retiro' => ['Retiros (regalos, donaciones)', 'retiro'],
        'autoconsumo' => ['Autoconsumo', 'autoconsumo'],
        'transferencia' => ['Transferencias entre depósitos', 'transferencia'],
    ];

    /**
     * Motivos fijos del formulario de movimientos manuales, por tipo.
     * código guardado en stock_movements.reason => [etiqueta, categoría].
     */
    public const MANUAL_REASONS = [
        'in' => [
            'purchase_manual' => ['Compra (sin factura cargada en GEME)', 'compra'],
            'initial_stock' => ['Carga inicial de inventario', 'inventario_inicial'],
            'customer_return' => ['Devolución de cliente', 'devolucion_venta'],
            'surplus' => ['Sobrante encontrado', 'ajuste_entrada'],
        ],
        'out' => [
            'waste' => ['Merma: dañado o vencido', 'merma'],
            'self_consumption' => ['Autoconsumo (uso del negocio)', 'autoconsumo'],
            'withdrawal' => ['Retiro: regalo, donación o muestra', 'retiro'],
            'shortage' => ['Faltante (no aparece)', 'ajuste_salida'],
            'supplier_return' => ['Devolución al proveedor', 'devolucion_compra'],
        ],
        'adjustment' => [
            'count' => ['Conteo físico', null], // entrada o salida según el signo
        ],
        'transfer' => [
            'transfer' => ['Transferencia entre depósitos', 'transferencia'],
        ],
    ];

    /** Motivos automáticos del sistema => categoría (o null si depende del signo). */
    private const SYSTEM_REASONS = [
        'sale' => 'venta',
        'sale_recipe' => 'venta',
        'sale_void' => 'devolucion_venta',
        'rma_restock' => 'devolucion_venta',
        'rma_replacement' => 'garantia',
        'purchase' => 'compra',
        'initial_stock' => 'inventario_inicial',
        'purchase_edit' => null, // salida: devolución/corrección de compra; entrada: compra
        'catalog_import' => null,
        'variant_edit' => null,
        'count' => null,
    ];

    public static function label(string $category): string
    {
        return self::CATEGORIES[$category][0] ?? $category;
    }

    public static function column(string $category): string
    {
        return self::CATEGORIES[$category][1] ?? 'entrada';
    }

    /** Etiqueta legible de un motivo guardado (código del sistema, manual o texto antiguo). */
    public static function reasonLabel(?string $reason): string
    {
        foreach (self::MANUAL_REASONS as $reasons) {
            if (isset($reasons[$reason])) {
                return $reasons[$reason][0];
            }
        }

        return match ($reason) {
            'sale' => 'Venta',
            'sale_recipe' => 'Venta (ingrediente de receta)',
            'sale_void' => 'Anulación de venta',
            'rma_restock' => 'Reingreso por garantía',
            'rma_replacement' => 'Cambio por garantía',
            'purchase' => 'Compra',
            'purchase_edit' => 'Corrección de compra',
            'catalog_import' => 'Importación de catálogo',
            'variant_edit' => 'Edición de variante',
            null, '' => '—',
            default => $reason,
        };
    }

    /**
     * Categoría de un movimiento.
     *
     * @param array{type?:?string, reason?:?string, quantity?:mixed, to_warehouse_id?:mixed, reference_type?:?string} $m
     */
    public static function categorize(array $m): string
    {
        $type = $m['type'] ?? null;
        $reason = (string) ($m['reason'] ?? '');
        $isIn = (float) ($m['quantity'] ?? 0) > 0;

        if (($m['reference_type'] ?? null) === 'transfer' || $type === 'transfer' || ($type === 'out' && !empty($m['to_warehouse_id']))) {
            return 'transferencia';
        }

        foreach (self::MANUAL_REASONS as $reasons) {
            if (isset($reasons[$reason]) && $reasons[$reason][1]) {
                return $reasons[$reason][1];
            }
        }

        if (array_key_exists($reason, self::SYSTEM_REASONS)) {
            $category = self::SYSTEM_REASONS[$reason];
            if ($category) {
                return $category;
            }
            if ($reason === 'purchase_edit') {
                return $isIn ? 'compra' : 'devolucion_compra';
            }

            return $isIn ? 'ajuste_entrada' : 'ajuste_salida';
        }

        return self::fromFreeText($reason, $isIn);
    }

    /**
     * Movimientos antiguos con motivo escrito a mano: se clasifican por palabras clave.
     * Lo que no se reconoce queda como ajuste (entrada o salida).
     */
    public static function fromFreeText(string $text, bool $isIn): string
    {
        $t = Str::lower(Str::ascii($text));

        $rules = $isIn
            ? [
                'devolucion_venta' => ['devol', 'cliente'],
                'inventario_inicial' => ['inicial', 'apertura', 'carga'],
                'compra' => ['compra', 'factura', 'proveedor', 'entrada'],
            ]
            : [
                'autoconsumo' => ['autoconsumo', 'consumo', 'uso interno', 'uso del negocio', 'casa'],
                'retiro' => ['regalo', 'retiro', 'donac', 'obsequi', 'muestra', 'cortesia'],
                'merma' => ['merma', 'dan', 'venc', 'rot', 'perdi', 'deterior', 'podrid'],
                'devolucion_compra' => ['devol', 'proveedor'],
            ];

        foreach ($rules as $category => $words) {
            foreach ($words as $word) {
                if ($word !== '' && str_contains($t, $word)) {
                    return $category;
                }
            }
        }

        return $isIn ? 'ajuste_entrada' : 'ajuste_salida';
    }

    /**
     * Motivo de un movimiento manual: si llega un código válido para el tipo se usa tal
     * cual; si llega texto libre (clientes antiguos) se convierte a código y el texto
     * queda como nota.
     *
     * @return array{0:string, 1:?string} [código, nota]
     */
    public static function normalizeManualReason(string $type, string $reason): array
    {
        $reason = trim($reason);
        $codes = self::MANUAL_REASONS[$type] ?? [];
        if (isset($codes[$reason])) {
            return [$reason, null];
        }

        if ($type === 'adjustment' || $type === 'transfer') {
            return [array_key_first($codes), $reason ?: null];
        }

        $category = self::fromFreeText($reason, $type === 'in');
        foreach ($codes as $code => [, $codeCategory]) {
            if ($codeCategory === $category) {
                return [$code, $reason ?: null];
            }
        }

        return [$type === 'in' ? 'surplus' : 'shortage', $reason ?: null];
    }
}

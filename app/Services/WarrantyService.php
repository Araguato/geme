<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\OrderItemSerial;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Garantía de lo vendido: meses copiados en la línea de venta y seriales/IMEI por unidad.
 */
class WarrantyService
{
    /** Meses y fecha de vencimiento para una línea vendida hoy (o en $soldAt). */
    public static function snapshot(Product $product, ?CarbonInterface $soldAt = null): array
    {
        $months = $product->effectiveWarrantyMonths();
        if ($months <= 0) {
            return ['warranty_months' => null, 'warranty_until' => null];
        }

        $soldAt ??= now();

        return [
            'warranty_months' => $months,
            'warranty_until' => $soldAt->copy()->addMonthsNoOverflow($months)->toDateString(),
        ];
    }

    /**
     * Estado de garantía de una línea: in_warranty | expired | no_warranty.
     * Las ventas anteriores a este módulo no tienen copia: se calcula con el producto actual.
     *
     * @return array{status: string, until: ?\Carbon\Carbon}
     */
    public static function statusFor(OrderItem $item, ?CarbonInterface $at = null): array
    {
        $until = $item->warranty_until;

        if (!$until && $item->warranty_months === null && $item->product) {
            $item->loadMissing('order', 'product.category');
            $snapshot = self::snapshot($item->product, $item->order?->created_at ?? $item->created_at);
            $until = $snapshot['warranty_until'] ? \Carbon\Carbon::parse($snapshot['warranty_until']) : null;
        }

        if (!$until) {
            return ['status' => 'no_warranty', 'until' => null];
        }

        $at ??= now();

        return [
            'status' => $at->copy()->startOfDay()->lte($until) ? 'in_warranty' : 'expired',
            'until' => $until,
        ];
    }

    /**
     * Seriales escritos por el usuario: uno por línea, o separados por coma o punto y coma.
     * Quita espacios y duplicados exactos, y los pasa a mayúsculas.
     *
     * @return array<int, string>
     */
    public static function parseSerials(string|array|null $raw): array
    {
        if (is_array($raw)) {
            $raw = implode("\n", $raw);
        }

        $parts = preg_split('/[\r\n,;]+/', (string) $raw) ?: [];
        $serials = [];
        foreach ($parts as $part) {
            $serial = strtoupper(preg_replace('/\s+/', '', $part));
            if ($serial !== '') {
                $serials[] = mb_substr($serial, 0, 100);
            }
        }

        return $serials;
    }

    /**
     * Comprueba los seriales de una línea antes de venderla.
     * Si el producto exige serial: cantidad entera y un serial distinto por unidad.
     * Nunca se acepta un serial que ya figura vendido (activo) para ese producto.
     *
     * @param array<int, string> $serials
     */
    public static function assertSerials(Product $product, float $quantity, array $serials, string $field = 'items', ?int $ignoreItemId = null, bool $enforceCount = true): void
    {
        if (count($serials) !== count(array_unique($serials))) {
            throw ValidationException::withMessages([$field => "{$product->name}: hay seriales repetidos."]);
        }

        if ($product->requires_serial && $enforceCount) {
            if (floor($quantity) != $quantity) {
                throw ValidationException::withMessages([$field => "{$product->name} se vende por unidad con serial: la cantidad debe ser entera."]);
            }
            if (count($serials) !== (int) $quantity) {
                throw ValidationException::withMessages([
                    $field => "{$product->name}: indica un serial/IMEI por unidad (" . (int) $quantity . ' unidad(es), ' . count($serials) . ' serial(es)).',
                ]);
            }
        } elseif (count($serials) > $quantity) {
            throw ValidationException::withMessages([$field => "{$product->name}: hay más seriales que unidades."]);
        }

        if ($serials === []) {
            return;
        }

        $taken = OrderItemSerial::where('product_id', $product->id)
            ->whereIn('serial', $serials)
            ->where('status', 'sold')
            ->when($ignoreItemId, fn ($q) => $q->where('order_item_id', '!=', $ignoreItemId))
            ->whereHas('orderItem.order', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->pluck('serial');

        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => "{$product->name}: el serial " . $taken->implode(', ') . ' ya figura vendido.',
            ]);
        }
    }

    /** @param array<int, string> $serials */
    public static function attachSerials(OrderItem $item, array $serials): void
    {
        foreach ($serials as $serial) {
            OrderItemSerial::create([
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'serial' => $serial,
                'status' => 'sold',
            ]);
        }
    }

    /** Línea de venta de un serial vendido (la más reciente, excluyendo ventas anuladas). */
    public static function findSoldSerial(string $serial): ?OrderItemSerial
    {
        $serial = strtoupper(preg_replace('/\s+/', '', $serial));
        if ($serial === '') {
            return null;
        }

        return OrderItemSerial::where('serial', $serial)
            ->whereHas('orderItem.order', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with('orderItem.order', 'orderItem.product')
            ->latest('id')
            ->first();
    }
}

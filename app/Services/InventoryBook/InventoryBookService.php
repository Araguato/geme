<?php

namespace App\Services\InventoryBook;

use App\Models\InventoryBookClosure;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RmaCase;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\ExchangeRateService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro detallado de entradas y salidas de inventario (art. 177 del Reglamento de la LISR),
 * por mes y por producto, en unidades, USD y bolívares.
 *
 * Valoración en Bs: cada movimiento se convierte con la tasa BCV del día en que ocurrió
 * (igual que las ventas). La existencia inicial en Bs es la suma histórica de esos valores,
 * de modo que inicial + entradas − salidas − retiros − autoconsumo = final cuadra siempre.
 * Como referencia se muestra la existencia final a la tasa del cierre del mes.
 */
class InventoryBookService
{
    /** Columnas del libro (agrupan categorías). */
    public const COLUMNS = ['entrada', 'salida', 'retiro', 'autoconsumo'];

    public static function period(string $period): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw ValidationException::withMessages(['period' => 'Período inválido (use AAAA-MM).']);
        }
        $start = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();

        return [$start, $start->copy()->endOfMonth()];
    }

    /**
     * @return array{period:string, from:string, to:string, closing_rate:float, rows:array, totals:array, warnings:array}
     */
    public static function build(string $period): array
    {
        [$start, $end] = self::period($period);

        $firstDate = StockMovement::min('movement_date');
        $rates = $firstDate
            ? ExchangeRateService::getDailyRates(Carbon::parse($firstDate)->min($start)->toDateString(), $end->toDateString())
            : ExchangeRateService::getDailyRates($start->toDateString(), $end->toDateString());
        $rateOf = fn (string $day) => (float) ($rates[$day] ?? 0);
        $closingRate = $rateOf($end->toDateString());

        $base = StockMovement::query()
            ->where(fn ($q) => $q->whereNull('category')->orWhere('category', '!=', 'transferencia'))
            ->selectRaw('product_id, DATE(movement_date) as day, category, SUM(quantity) as qty, SUM(total_cost) as usd')
            ->groupBy('product_id', DB::raw('DATE(movement_date)'), 'category');

        $opening = (clone $base)->where('movement_date', '<', $start)->get();
        $within = (clone $base)->whereBetween('movement_date', [$start, $end])->get();

        $rows = [];
        $blank = fn () => ['qty' => 0.0, 'usd' => 0.0, 'bs' => 0.0];
        $row = function (int $productId) use (&$rows, $blank) {
            if (!isset($rows[$productId])) {
                $rows[$productId] = ['product_id' => $productId, 'initial' => $blank(), 'final' => $blank(), 'categories' => []];
                foreach (self::COLUMNS as $column) {
                    $rows[$productId][$column] = $blank();
                }
            }

            return $productId;
        };

        foreach ($opening as $g) {
            $id = $row((int) $g->product_id);
            $rows[$id]['initial']['qty'] += (float) $g->qty;
            $rows[$id]['initial']['usd'] += (float) $g->usd;
            $rows[$id]['initial']['bs'] += (float) $g->usd * $rateOf($g->day);
        }

        $missingRateDays = [];
        foreach ($within as $g) {
            $id = $row((int) $g->product_id);
            $category = $g->category ?: MovementClassifier::fromFreeText('', (float) $g->qty > 0);
            $column = MovementClassifier::column($category);
            $rate = $rateOf($g->day);
            if ($rate <= 0) {
                $missingRateDays[$g->day] = true;
            }
            // Las columnas muestran cantidades y valores en positivo: una salida resta
            $sign = $column === 'entrada' ? 1 : -1;
            $qty = $sign * (float) $g->qty;
            $usd = $sign * (float) $g->usd;
            $bs = $usd * $rate;

            $rows[$id][$column]['qty'] += $qty;
            $rows[$id][$column]['usd'] += $usd;
            $rows[$id][$column]['bs'] += $bs;
            $rows[$id]['categories'][$category] ??= $blank();
            $rows[$id]['categories'][$category]['qty'] += $qty;
            $rows[$id]['categories'][$category]['usd'] += $usd;
            $rows[$id]['categories'][$category]['bs'] += $bs;
        }

        $products = Product::with('stockUnit:id,name')->whereIn('id', array_keys($rows))->get()->keyBy('id');

        foreach ($rows as $id => &$r) {
            foreach (['qty', 'usd', 'bs'] as $k) {
                $r['final'][$k] = $r['initial'][$k] + $r['entrada'][$k] - $r['salida'][$k] - $r['retiro'][$k] - $r['autoconsumo'][$k];
            }
            $p = $products->get($id);
            $r['code'] = $p?->sku ?: ('P-' . $id);
            $r['name'] = $p?->name ?? "Producto #{$id} (eliminado)";
            $r['unit'] = $p?->stockUnit?->name ?: ($p?->default_unit ?: 'und');
            $r['final_bs_closing'] = $r['final']['usd'] * $closingRate;
            $r['unit_cost_usd'] = abs($r['final']['qty']) > 0.0005 ? $r['final']['usd'] / $r['final']['qty'] : 0.0;
            $r = self::round($r);
        }
        unset($r);

        // Sin movimientos ni existencia: fuera del libro
        $rows = array_values(array_filter($rows, function ($r) {
            $moved = collect(self::COLUMNS)->contains(fn ($c) => abs($r[$c]['qty']) > 0.0005 || abs($r[$c]['usd']) > 0.005);

            return $moved || abs($r['initial']['qty']) > 0.0005 || abs($r['final']['qty']) > 0.0005;
        }));
        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $totals = ['initial' => [], 'final' => [], 'final_bs_closing' => 0.0];
        foreach (['initial', 'final', ...self::COLUMNS] as $col) {
            foreach (['qty', 'usd', 'bs'] as $k) {
                $totals[$col][$k] = round(array_sum(array_map(fn ($r) => $r[$col][$k], $rows)), $k === 'qty' ? 3 : 2);
            }
        }
        $totals['final_bs_closing'] = round(array_sum(array_column($rows, 'final_bs_closing')), 2);
        $totals['exchange_difference_bs'] = round($totals['final_bs_closing'] - $totals['final']['bs'], 2);

        return [
            'period' => $period,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'closing_rate' => $closingRate,
            'rows' => $rows,
            'totals' => $totals,
            'warnings' => self::warnings($start, $end, $rows, array_keys($missingRateDays)),
        ];
    }

    /** Movimientos del mes uno por uno (anexo detallado), con documento y tasa. */
    public static function detail(string $period): Collection
    {
        [$start, $end] = self::period($period);
        $rates = ExchangeRateService::getDailyRates($start->toDateString(), $end->toDateString());

        $movements = StockMovement::with(['product:id,name,sku', 'user:id,name', 'warehouse:id,name', 'toWarehouse:id,name'])
            ->whereBetween('movement_date', [$start, $end])
            ->orderBy('movement_date')
            ->orderBy('id')
            ->get();

        $refs = [
            'order' => Order::whereIn('id', $movements->where('reference_type', 'order')->pluck('reference_id'))->pluck('order_number', 'id'),
            'supplier_invoice' => SupplierInvoice::whereIn('id', $movements->where('reference_type', 'supplier_invoice')->pluck('reference_id'))->pluck('invoice_number', 'id'),
            'rma_case' => RmaCase::whereIn('id', $movements->where('reference_type', 'rma_case')->pluck('reference_id'))->pluck('number', 'id'),
        ];

        return $movements->map(function (StockMovement $m) use ($rates, $refs) {
            $day = $m->movement_date->toDateString();
            $rate = (float) ($rates[$day] ?? 0);
            $category = $m->category ?: MovementClassifier::categorize($m->getAttributes());
            $document = match ($m->reference_type) {
                'order' => 'Venta ' . ($refs['order'][$m->reference_id] ?? "#{$m->reference_id}"),
                'supplier_invoice' => 'Factura proveedor ' . ($refs['supplier_invoice'][$m->reference_id] ?? "#{$m->reference_id}"),
                'rma_case' => 'Garantía ' . ($refs['rma_case'][$m->reference_id] ?? "#{$m->reference_id}"),
                'transfer' => 'Transferencia ' . ($m->warehouse?->name ?? '') . ($m->toWarehouse ? ' → ' . $m->toWarehouse->name : ''),
                'product' => 'Ajuste de existencia',
                default => 'Movimiento manual',
            };

            return [
                'date' => $m->movement_date->format('d/m/Y H:i'),
                'code' => $m->product?->sku ?: ('P-' . $m->product_id),
                'product' => $m->product?->name ?? "Producto #{$m->product_id}",
                'category' => MovementClassifier::label($category),
                'column' => MovementClassifier::column($category),
                'reason' => MovementClassifier::reasonLabel($m->reason),
                'notes' => $m->notes,
                'document' => $document,
                'warehouse' => $m->warehouse?->name,
                'qty' => round((float) $m->quantity, 3),
                'unit_cost_usd' => round((float) $m->unit_cost, 4),
                'total_usd' => round((float) $m->total_cost, 2),
                'rate' => $rate,
                'total_bs' => round((float) $m->total_cost * $rate, 2),
                'user' => $m->user?->name,
            ];
        });
    }

    /** Cierre del mes: copia congelada con huella SHA-256. Solo meses ya terminados. */
    public static function close(string $period, User $user): InventoryBookClosure
    {
        [, $end] = self::period($period);
        if ($end->isFuture()) {
            throw ValidationException::withMessages(['period' => 'Solo se puede cerrar un mes ya terminado.']);
        }
        if (InventoryBookClosure::activeFor($period)) {
            throw ValidationException::withMessages(['period' => 'Ese mes ya está cerrado.']);
        }

        $book = self::build($period);

        return InventoryBookClosure::create([
            'period' => $period,
            'snapshot' => json_encode(self::sealable($book), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            'hash' => self::hash($book),
            'closed_by' => $user->id,
            'closed_at' => now(),
        ]);
    }

    /**
     * Compara el cierre guardado con lo que hoy dan los movimientos y las tasas.
     *
     * @return array{intact:bool, stored_ok:bool, differences:array}
     */
    public static function verify(InventoryBookClosure $closure): array
    {
        $stored = json_decode($closure->snapshot, true) ?: [];
        $storedOk = hash_equals($closure->hash, hash('sha256', self::canonical($stored)));
        $current = self::sealable(self::build($closure->period));
        $intact = $storedOk && hash_equals($closure->hash, hash('sha256', self::canonical($current)));

        $differences = [];
        if (!$intact) {
            $before = collect($stored['rows'] ?? [])->keyBy('product_id');
            $now = collect($current['rows'])->keyBy('product_id');
            foreach ($before->keys()->merge($now->keys())->unique() as $id) {
                $a = $before->get($id);
                $b = $now->get($id);
                if (self::canonical($a) !== self::canonical($b)) {
                    $differences[] = [
                        'name' => $b['name'] ?? $a['name'] ?? "#{$id}",
                        'final_qty_closed' => $a['final']['qty'] ?? null,
                        'final_qty_now' => $b['final']['qty'] ?? null,
                        'final_bs_closed' => $a['final']['bs'] ?? null,
                        'final_bs_now' => $b['final']['bs'] ?? null,
                    ];
                }
            }
        }

        return ['intact' => $intact, 'stored_ok' => $storedOk, 'differences' => $differences];
    }

    public static function hash(array $book): string
    {
        return hash('sha256', self::canonical(self::sealable($book)));
    }

    /** Parte del libro que se sella (sin avisos, que dependen del momento de consulta). */
    private static function sealable(array $book): array
    {
        return [
            'period' => $book['period'],
            'closing_rate' => (float) $book['closing_rate'],
            'rows' => $book['rows'],
            'totals' => $book['totals'],
        ];
    }

    private static function canonical($value): string
    {
        $normalize = function ($v) use (&$normalize) {
            if (is_array($v)) {
                if (!array_is_list($v)) {
                    ksort($v);
                }

                return array_map($normalize, $v);
            }
            if (is_float($v) || is_int($v)) {
                return number_format((float) $v, 4, '.', '');
            }

            return $v;
        };

        return json_encode($normalize($value), JSON_UNESCAPED_UNICODE);
    }

    private static function round(array $r): array
    {
        foreach (['initial', 'final', ...self::COLUMNS] as $col) {
            $r[$col] = ['qty' => round($r[$col]['qty'], 3), 'usd' => round($r[$col]['usd'], 2), 'bs' => round($r[$col]['bs'], 2)];
        }
        foreach ($r['categories'] as $c => $v) {
            $r['categories'][$c] = ['qty' => round($v['qty'], 3), 'usd' => round($v['usd'], 2), 'bs' => round($v['bs'], 2)];
        }
        ksort($r['categories']);
        $r['final_bs_closing'] = round($r['final_bs_closing'], 2);
        $r['unit_cost_usd'] = round($r['unit_cost_usd'], 4);

        return $r;
    }

    private static function warnings(Carbon $start, Carbon $end, array $rows, array $missingRateDays): array
    {
        $warnings = [];

        if ($missingRateDays) {
            sort($missingRateDays);
            $warnings[] = ['level' => 'danger', 'text' => 'Sin tasa BCV registrada para: ' . implode(', ', $missingRateDays) . '. Los valores en Bs de esos días quedan en cero: carga la tasa antes de cerrar el mes.'];
        }

        // Ventas de productos que no descuentan inventario: no aparecen en el libro
        $untracked = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.status', 'completed')
            ->whereBetween('orders.created_at', [$start, $end])
            ->where('products.is_service', false)
            ->where('products.is_prepared', false)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('stock_movements')
                    ->where('stock_movements.reference_type', 'order')
                    ->whereColumn('stock_movements.reference_id', 'orders.id')
                    ->whereColumn('stock_movements.product_id', 'order_items.product_id');
            })
            ->groupBy('products.id', 'products.name')
            ->selectRaw('products.name, SUM(order_items.quantity) as qty')
            ->orderBy('products.name')
            ->get();
        if ($untracked->isNotEmpty()) {
            $warnings[] = ['level' => 'warning', 'text' => 'Vendidos sin descontar inventario (no aparecen en el libro): '
                . $untracked->map(fn ($u) => $u->name . ' (' . rtrim(rtrim(number_format((float) $u->qty, 3, ',', '.'), '0'), ',') . ')')->implode(', ')
                . '. Marca «Controla inventario» o «Servicio» en esos productos.'];
        }

        $negative = array_filter($rows, fn ($r) => $r['final']['qty'] < -0.0005);
        if ($negative) {
            $warnings[] = ['level' => 'warning', 'text' => 'Existencia final negativa: ' . implode(', ', array_column($negative, 'name')) . '. Revisa compras sin cargar o conteos.'];
        }

        // Mes en curso: el libro debe coincidir con las existencias actuales
        if ($end->isFuture() || $end->isToday()) {
            $book = collect($rows)->pluck('final', 'product_id')->map(fn ($f) => $f['qty']);
            $stock = StockItem::groupBy('product_id')->selectRaw('product_id, SUM(quantity) as qty')->pluck('qty', 'product_id');
            $diff = [];
            foreach ($stock->keys()->merge($book->keys())->unique() as $id) {
                $d = round((float) ($stock[$id] ?? 0) - (float) ($book[$id] ?? 0), 3);
                if (abs($d) > 0.001) {
                    $diff[] = $id;
                }
            }
            if ($diff) {
                $names = Product::whereIn('id', $diff)->orderBy('name')->limit(15)->pluck('name');
                $warnings[] = ['level' => 'warning', 'text' => 'La existencia actual no coincide con los movimientos registrados en ' . count($diff) . ' producto(s): '
                    . $names->implode(', ') . (count($diff) > 15 ? '…' : '') . '. Haz un conteo físico para regularizarlos.'];
            }
        }

        return $warnings;
    }
}

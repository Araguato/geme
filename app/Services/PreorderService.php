<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\DeliveryInfo;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Warehouse;
use App\Models\StockItem;
use App\Models\User;
use App\Services\Fiscal\FiscalEmissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos web y encargos. Mientras están pendientes no tocan inventario ni libro de ventas;
 * los abonos sí entran en la caja del turno. Al entregar se convierten en una venta normal.
 */
class PreorderService
{
    public const METHODS = [
        'pagomovil' => 'Pago móvil',
        'transfer' => 'Transferencia',
        'cash' => 'Efectivo',
        'punto' => 'Punto de venta',
        'card' => 'Tarjeta',
        'other' => 'Otro',
    ];

    /** Formas de pago que se comprueban en el banco por su referencia. */
    public const BANK_METHODS = ['pagomovil', 'transfer'];

    public const BANKS = [
        '0102' => 'Banco de Venezuela',
        '0104' => 'Venezolano de Crédito',
        '0105' => 'Mercantil',
        '0108' => 'BBVA Provincial',
        '0114' => 'Bancaribe',
        '0115' => 'Exterior',
        '0128' => 'Caroní',
        '0134' => 'Banesco',
        '0137' => 'Sofitasa',
        '0138' => 'Plaza',
        '0151' => 'BFC Fondo Común',
        '0156' => '100% Banco',
        '0157' => 'DelSur',
        '0163' => 'Tesoro',
        '0168' => 'Bancrecer',
        '0169' => 'R4 / Mi Banco',
        '0171' => 'Activo',
        '0172' => 'Bancamiga',
        '0174' => 'Banplus',
        '0175' => 'Banco Digital de los Trabajadores',
        '0177' => 'Banfanb',
        '0191' => 'BNC',
    ];

    /** Importes de una línea; mismo cálculo que el TPV (el IVA se suma al precio). */
    public static function line(Product $product, float $quantity, float $price): array
    {
        $taxRate = (float) ($product->tax_rate ?? 0);
        $subtotal = round($quantity * $price, 2);
        $tax = round($subtotal * ($taxRate / 100), 2);

        return [
            'product_id' => $product->id,
            'name' => $product->name,
            'quantity' => $quantity,
            'unit_price' => $price,
            'tax_rate' => $taxRate,
            'tax_amount' => $tax,
            'discount' => 0,
            'total' => round($subtotal + $tax, 2),
        ];
    }

    /** Para productos que controlan inventario (no preparados): no aceptar más de lo que hay. */
    public static function assertAvailable(Product $product, float $quantity): void
    {
        if (!$product->is_stock_tracked || $product->is_prepared) {
            return;
        }

        $available = round((float) StockItem::where('product_id', $product->id)->sum('quantity'), 3);
        if (round($quantity, 3) > $available) {
            throw ValidationException::withMessages([
                'items' => "No hay suficiente de {$product->name} (disponibles: " . max($available, 0) . ').',
            ]);
        }
    }

    /**
     * @param array $data   customer_name, customer_phone, customer_document, customer_email, address, city, instructions, due_date, marketing_opt_in
     * @param array $lines  líneas calculadas con line()
     * @param string $type  «online» (pedido web) o «delivery» (encargo cargado por el personal)
     */
    public static function create(array $data, array $lines, string $type, ?User $user = null): Order
    {
        return DB::transaction(function () use ($data, $lines, $type, $user) {
            $delivery = DeliveryInfo::create([
                'address' => ($data['address'] ?? null) ?: 'Retiro en tienda',
                'city' => $data['city'] ?? null,
                'phone' => $data['customer_phone'],
                'instructions' => $data['instructions'] ?? null,
                'status' => 'pending',
            ]);

            $isPresupuesto = (bool) ($data['is_presupuesto'] ?? false);

            $order = Order::create([
                'order_number' => ($isPresupuesto ? 'PRES-' : ($type === 'online' ? 'WEB-' : 'ENC-')) . strtoupper(Str::random(8)),
                'user_id' => $user?->id,
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'] ?? null,
                'customer_phone' => $data['customer_phone'],
                'customer_document' => $data['customer_document'] ?? null,
                'type' => $type,
                'is_presupuesto' => $isPresupuesto,
                'status' => 'pending',
                'payment_status' => 'pending',
                'notes' => $data['instructions'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'ordered_at' => now(),
                'marketing_opt_in' => (bool) ($data['marketing_opt_in'] ?? false),
                'delivery_info_id' => $delivery->id,
            ]);

            $delivery->update(['order_id' => $order->id]);

            foreach ($lines as $line) {
                OrderItem::create(['order_id' => $order->id] + $line);
            }

            self::recalculate($order);

            return $order;
        });
    }

    public static function paid(Order $order): float
    {
        return round((float) Payment::where('order_id', $order->id)->sum('amount'), 2);
    }

    private static function recalculate(Order $order): void
    {
        $items = OrderItem::where('order_id', $order->id)->get();
        $total = round((float) $items->sum('total'), 2);
        $tax = round((float) $items->sum('tax_amount'), 2);
        $paid = self::paid($order);

        $order->update([
            'subtotal' => round($total - $tax, 2),
            'tax' => $tax,
            'total' => $total,
            'payment_status' => $paid <= 0 ? 'pending' : ($paid >= $total - 0.005 ? 'paid' : 'partial'),
        ]);
    }

    /** Relee el pedido bloqueándolo y exige que siga pendiente. */
    private static function lockPending(Order $order): Order
    {
        $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (!$locked->isPreorder() || $locked->status !== 'pending') {
            throw ValidationException::withMessages(['order' => 'Este pedido ya fue entregado o cancelado.']);
        }

        return $locked;
    }

    private static function requireShift(User $user): CashShift
    {
        return CashShift::activeFor($user)
            ?? throw ValidationException::withMessages(['order' => 'Abre tu turno de caja (en el TPV) antes de registrar cobros o entregas.']);
    }

    /**
     * Cambia cantidades, precios, fecha y nota de un pedido pendiente. Cantidad 0 quita la línea.
     *
     * @param array $items [order_item_id => ['quantity' => x, 'unit_price' => y]]
     */
    public static function update(Order $order, User $user, array $items, ?array $newLine, ?string $dueDate, ?string $notes): void
    {
        DB::transaction(function () use ($order, $user, $items, $newLine, $dueDate, $notes) {
            $order = self::lockPending($order);
            $canChangePrice = $user->hasAnyRole(['admin', 'supervisor']);
            $before = ['total' => (float) $order->total, 'due_date' => $order->due_date?->toDateString()];

            foreach ($order->items()->with('product')->get() as $item) {
                if (!isset($items[$item->id])) {
                    continue;
                }

                $quantity = (float) $items[$item->id]['quantity'];
                if ($quantity <= 0) {
                    $item->delete();
                    continue;
                }

                $mayChange = $canChangePrice || $item->product?->is_price_change_allowed;
                $price = $mayChange ? (float) $items[$item->id]['unit_price'] : (float) $item->unit_price;
                $subtotal = round($quantity * $price, 2);
                $tax = round($subtotal * ((float) $item->tax_rate / 100), 2);

                $item->update([
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'tax_amount' => $tax,
                    'total' => round($subtotal + $tax, 2),
                ]);
            }

            if ($newLine) {
                $product = Product::sellable()->findOrFail($newLine['product_id']);
                $mayChange = $canChangePrice || $product->is_price_change_allowed;
                $price = $mayChange && ($newLine['unit_price'] ?? null) !== null
                    ? (float) $newLine['unit_price']
                    : (float) $product->price;
                OrderItem::create(['order_id' => $order->id] + self::line($product, (float) $newLine['quantity'], $price));
            }

            if (!$order->items()->exists()) {
                throw ValidationException::withMessages(['items' => 'El pedido debe tener al menos un producto. Si no procede, cancélalo.']);
            }

            $order->update(['due_date' => $dueDate, 'notes' => $notes]);
            self::recalculate($order);

            $paid = self::paid($order);
            if ((float) $order->total < $paid - 0.005) {
                throw ValidationException::withMessages([
                    'items' => 'El total no puede quedar por debajo de lo ya abonado ($ ' . number_format($paid, 2) . ').',
                ]);
            }

            self::audit($user, $order, 'preorder_updated', "Modificó el pedido {$order->order_number}", $before,
                ['total' => (float) $order->total, 'due_date' => $order->due_date?->toDateString()]);
        });
    }

    public static function confirmPhone(Order $order, User $user): void
    {
        DB::transaction(function () use ($order, $user) {
            $order = self::lockPending($order);
            if ($order->phone_confirmed_at) {
                return;
            }

            $order->update(['phone_confirmed_at' => now(), 'phone_confirmed_by' => $user->id]);
            self::linkCustomer($order);
            self::audit($user, $order, 'preorder_phone_confirmed', "Confirmó el teléfono del pedido {$order->order_number}");
        });
    }

    /**
     * Enlaza el pedido con la ficha del cliente. Solo se llama cuando el personal ya confirmó
     * el pedido: un dato escrito en la web no toca fichas existentes. Busca por cédula/RIF y
     * luego por teléfono; nunca cambia el nombre ni el consentimiento de una ficha existente.
     */
    public static function linkCustomer(Order $order): ?Party
    {
        if ($order->customer_party_id) {
            return $order->customerParty;
        }

        $document = CustomerIdentity::document($order->customer_document);
        $phone = CustomerIdentity::phone($order->customer_phone);
        $customers = Party::customers()->orderBy('id')->get();

        $party = $document
            ? $customers->first(fn (Party $p) => CustomerIdentity::document($p->document_number) === $document)
            : null;

        if (!$party && $phone) {
            $party = $customers->first(function (Party $p) use ($phone, $document) {
                $other = CustomerIdentity::document($p->document_number);

                return CustomerIdentity::phone($p->phone) === $phone && (!$document || !$other);
            });
        }

        if ($party) {
            $missing = [];
            if (!$party->phone) {
                $missing['phone'] = $order->customer_phone;
            }
            if (!$party->document_number && $document) {
                $missing['document_number'] = $document;
                $missing['document_type'] = CustomerIdentity::documentType($document);
            }
            if ($missing) {
                $party->update($missing);
            }
        } else {
            $party = Party::create([
                'type' => 'customer',
                'name' => $order->customer_name ?: 'Cliente ' . $order->customer_phone,
                'document_type' => $document ? CustomerIdentity::documentType($document) : null,
                'document_number' => $document,
                'phone' => $order->customer_phone,
                'email' => $order->customer_email,
                'notes' => 'Creado desde el pedido ' . $order->order_number . '.',
                'is_active' => true,
            ]);

            if ($order->marketing_opt_in) {
                $party->setMarketingConsent(true, 'pedido web');
            }
        }

        $order->update(['customer_party_id' => $party->id]);
        $order->setRelation('customerParty', $party);

        return $party;
    }

    /**
     * Registra un abono ya comprobado por el personal.
     *
     * @param array $data method, currency (usd|bs), amount, reference, payer_bank, payer_document, payer_phone, verified
     */
    public static function registerPayment(Order $order, User $user, array $data): Payment
    {
        return DB::transaction(function () use ($order, $user, $data) {
            $order = self::lockPending($order);
            $shift = self::requireShift($user);
            $balance = round((float) $order->total - self::paid($order), 2);

            if ($balance <= 0) {
                throw ValidationException::withMessages(['amount' => 'El pedido ya está pagado por completo.']);
            }

            $payment = self::createPayment($order, $user, $shift, $data, $balance, null);
            self::recalculate($order);

            self::audit($user, $order, 'preorder_payment',
                "Registró un abono de $ " . number_format((float) $payment->amount, 2) . " en el pedido {$order->order_number}");

            return $payment;
        });
    }

    /** @param float|null $exact importe en dólares que se cobra (saldo al entregar); si es null se lee de $data. */
    private static function createPayment(Order $order, User $user, CashShift $shift, array $data, float $balance, ?float $exact): Payment
    {
        $method = $data['method'] ?? null;
        if (!isset(self::METHODS[$method])) {
            throw ValidationException::withMessages(['method' => 'Elige la forma de pago.']);
        }

        $inBolivars = ($data['currency'] ?? 'usd') === 'bs';
        $rate = null;
        $amountBs = null;

        if ($inBolivars) {
            $rate = ExchangeRateService::getRateForDate(now());
            if ($rate <= 0) {
                throw ValidationException::withMessages(['amount' => 'Registra primero la tasa BCV para cobrar en bolívares.']);
            }
        }

        if ($exact !== null) {
            $amount = $exact;
            $amountBs = $inBolivars ? round($exact * $rate, 2) : null;
        } else {
            $entered = round((float) ($data['amount'] ?? 0), 2);
            $amountBs = $inBolivars ? $entered : null;
            $amount = $inBolivars ? round($entered / $rate, 2) : $entered;
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor que cero.']);
        }

        // Al convertir bolívares puede sobrar o faltar algún céntimo de dólar
        if ($inBolivars && abs($amount - $balance) <= 0.02) {
            $amount = $balance;
        }
        if ($amount > $balance + 0.001) {
            throw ValidationException::withMessages([
                'amount' => 'El monto supera el saldo pendiente ($ ' . number_format($balance, 2) . ').',
            ]);
        }

        $reference = trim((string) ($data['reference'] ?? '')) ?: null;
        $bank = null;
        $payerDocument = null;
        $payerPhone = null;

        if (in_array($method, self::BANK_METHODS, true)) {
            $errors = [];
            $digits = preg_replace('/\D+/', '', (string) $reference);
            if (strlen($digits) < 6) {
                $errors['reference'] = 'Escribe la referencia (al menos los últimos 6 dígitos).';
            }
            $bank = $data['payer_bank'] ?? null;
            if (!isset(self::BANKS[$bank])) {
                $errors['payer_bank'] = 'Elige el banco del que paga.';
            }
            $payerDocument = CustomerIdentity::document($data['payer_document'] ?? null);
            if (!$payerDocument) {
                $errors['payer_document'] = 'Escribe la cédula o RIF de quien paga.';
            }
            $payerPhone = CustomerIdentity::phone($data['payer_phone'] ?? null);
            if ($method === 'pagomovil' && !$payerPhone) {
                $errors['payer_phone'] = 'Escribe el teléfono desde el que hizo el pago móvil.';
            }
            if (empty($data['verified'])) {
                $errors['verified'] = 'Comprueba en tu banco que el dinero llegó y marca la casilla.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $reference = $digits;
            self::assertReferenceUnused($digits, $bank);
        }

        return Payment::create([
            'order_id' => $order->id,
            'cash_shift_id' => $shift->id,
            'method' => $method,
            'amount' => $amount,
            'reference' => $reference,
            'payer_bank' => $bank,
            'payer_document' => $payerDocument,
            'payer_phone' => $payerPhone,
            'amount_bs' => $amountBs,
            'exchange_rate' => $rate,
            'registered_by' => $user->id,
        ]);
    }

    /**
     * Rechaza una referencia ya usada en otro cobro (mismo banco, o cobro del TPV sin banco).
     * Compara también referencias recortadas: los últimos dígitos de una completa.
     */
    public static function assertReferenceUnused(string $digits, string $bank): void
    {
        $used = Payment::with('order:id,order_number')
            ->whereIn('method', self::BANK_METHODS)
            ->where('amount', '>', 0)
            ->where('reference', 'like', '%' . substr($digits, -6))
            ->lockForUpdate()
            ->get()
            ->first(function (Payment $p) use ($digits, $bank) {
                $other = preg_replace('/\D+/', '', (string) $p->reference);

                return strlen($other) >= 6
                    && (str_ends_with($other, $digits) || str_ends_with($digits, $other))
                    && (!$p->payer_bank || $p->payer_bank === $bank);
            });

        if ($used) {
            throw ValidationException::withMessages([
                'reference' => 'Esa referencia ya se usó en ' . ($used->order?->order_number ?? 'otro cobro')
                    . ' el ' . $used->created_at->format('d/m/Y') . '. Verifica en tu banco antes de aceptar el pago.',
            ]);
        }
    }

    /**
     * Entrega el pedido: cobra el saldo, descuenta inventario y lo convierte en venta
     * (factura o nota de entrega) con fecha de hoy.
     */
    public static function deliver(Order $order, User $user, array $payment, bool $asDeliveryNote): Order
    {
        $order = DB::transaction(function () use ($order, $user, $payment, $asDeliveryNote) {
            $order = self::lockPending($order);
            $shift = self::requireShift($user);
            $balance = round((float) $order->total - self::paid($order), 2);

            if ($balance > 0.001) {
                self::createPayment($order, $user, $shift, $payment, $balance, $balance);
            }

            $shopWarehouseId = $shift->salesLocation?->warehouse_id ?? Warehouse::soleActiveId();

            foreach ($order->items()->with('product')->get() as $item) {
                if (!$item->product) {
                    continue;
                }

                $stockItem = InventoryService::consumeSaleItem(
                    $item->product, (float) $item->quantity, null, null, $order, $user->id, $shopWarehouseId
                );
                // La garantía corre desde la entrega; los seriales se registran en el ticket
                $item->update(array_merge([
                    'warehouse_id' => $stockItem?->warehouse_id,
                    'location_id' => $stockItem?->location_id,
                ], WarrantyService::snapshot($item->product)));
            }

            self::linkCustomer($order);

            $order->fill([
                'status' => 'completed',
                'payment_status' => 'paid',
                'user_id' => $user->id,
                'cash_shift_id' => $shift->id,
                'sales_location_id' => $shift->sales_location_id,
                'exchange_rate' => ExchangeRateService::getRateForDate(now()) ?: null,
                'is_delivery_note' => $asDeliveryNote,
                'delivery_note_number' => $asDeliveryNote ? 'NE-' . now()->format('Ymd') . '-' . strtoupper(uniqid()) : null,
                'ordered_at' => $order->ordered_at ?? $order->created_at,
            ]);
            // La venta cuenta en informes y libro con la fecha de entrega
            $order->created_at = now();
            $order->save();

            DeliveryInfo::whereKey($order->delivery_info_id)->update(['status' => 'delivered']);

            self::audit($user, $order, 'preorder_delivered', "Entregó el pedido {$order->order_number}");

            return $order;
        });

        if (!$order->is_delivery_note) {
            $order = $order->fresh();
            FiscalIntegrityService::signFinalOrder($order);
            FiscalLedgerService::recordSale($order);
            FiscalEmissionService::enqueue($order);
        }

        return $order;
    }

    /** Cancela un pedido pendiente; si tenía abonos, registra su devolución (solo gerencia). */
    public static function cancel(Order $order, User $user, string $reason): void
    {
        DB::transaction(function () use ($order, $user, $reason) {
            $order = self::lockPending($order);
            $paid = self::paid($order);

            if ($paid > 0.001) {
                if (!$user->hasAnyRole(['admin', 'supervisor'])) {
                    throw ValidationException::withMessages([
                        'order' => 'El pedido tiene abonos: solo un administrador o supervisor puede cancelarlo y devolverlos.',
                    ]);
                }
                $shift = self::requireShift($user);

                foreach ($order->payments()->where('amount', '>', 0)->get() as $payment) {
                    Payment::create([
                        'order_id' => $order->id,
                        'cash_shift_id' => $shift->id,
                        'method' => $payment->method,
                        'amount' => -1 * (float) $payment->amount,
                        'amount_bs' => $payment->amount_bs !== null ? -1 * (float) $payment->amount_bs : null,
                        'exchange_rate' => $payment->exchange_rate,
                        'reference' => 'Devolución ' . $order->order_number,
                        'registered_by' => $user->id,
                    ]);
                }
            }

            $order->update([
                'status' => 'cancelled',
                'payment_status' => $paid > 0.001 ? 'refunded' : 'pending',
                'void_reason' => $reason,
            ]);

            DeliveryInfo::whereKey($order->delivery_info_id)->update(['status' => 'cancelled']);

            self::audit($user, $order, 'preorder_cancelled', "Canceló el pedido {$order->order_number}: {$reason}",
                ['paid' => $paid]);
        });
    }

    /**
     * Convierte un presupuesto web en pedido: reserva disponibilidad y queda listo para abonos y entrega.
     */
    public static function convertPresupuesto(Order $order, ?User $user): Order
    {
        return DB::transaction(function () use ($order, $user) {
            if (!$order->is_presupuesto || $order->status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Solo un presupuesto pendiente se puede convertir en pedido.',
                ]);
            }

            foreach ($order->items()->with('product')->get() as $item) {
                if ($item->product) {
                    self::assertAvailable($item->product, (float) $item->quantity);
                }
            }

            $order->update(['is_presupuesto' => false]);

            self::audit($user, $order, 'presupuesto_convertido', "Convirtió el presupuesto {$order->order_number} en pedido.");

            return $order;
        });
    }

    private static function audit(User $user, Order $order, string $action, string $description, ?array $before = null, ?array $after = null): void
    {
        AuditLog::create([
            'user_id' => $user->id,
            'action' => $action,
            'entity_type' => 'Order',
            'entity_id' => $order->id,
            'description' => $description,
            'data_before' => $before,
            'data_after' => $after,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }
}

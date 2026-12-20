<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\FiscalDocument;
use App\Models\OrderItem;
use App\Models\OrderItemSerial;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RmaCase;
use App\Models\RmaCaseEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Casos de garantía (RMA): recepción, diagnóstico, envío y retorno del proveedor,
 * resolución (reparar, cambiar, reembolsar o rechazar) y entrega al cliente.
 * Cada paso queda en el historial del caso y en la auditoría.
 */
class RmaService
{
    /** Roles que pueden resolver con reembolso (mueve dinero y libro de ventas). */
    public const REFUND_ROLES = ['admin', 'supervisor'];

    public static function open(array $data, User $user, ?string $ip = null, ?string $userAgent = null): RmaCase
    {
        return DB::transaction(function () use ($data, $user, $ip, $userAgent) {
            $serial = isset($data['serial']) ? (WarrantyService::parseSerials($data['serial'])[0] ?? null) : null;
            $item = null;

            if (!empty($data['order_item_id'])) {
                $item = OrderItem::with(['order', 'product.category', 'serials'])->findOrFail($data['order_item_id']);
            } elseif ($serial) {
                $item = WarrantyService::findSoldSerial($serial)?->orderItem;
                $item?->load(['order', 'product.category', 'serials']);
            }

            $quantity = (float) ($data['quantity'] ?? 1);
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['quantity' => 'La cantidad debe ser mayor que cero.']);
            }

            if ($item) {
                if (!$item->order || $item->order->status !== 'completed') {
                    throw ValidationException::withMessages(['order_item_id' => 'La venta no está completada (anulada o pendiente): no admite garantía.']);
                }
                if ($quantity > (float) $item->quantity) {
                    throw ValidationException::withMessages(['quantity' => 'No se pueden recibir más unidades de las vendidas en esa línea (' . (float) $item->quantity . ').']);
                }
                if ($serial && $item->serials->isNotEmpty() && !$item->serials->contains('serial', $serial)) {
                    throw ValidationException::withMessages(['serial' => "El serial {$serial} no corresponde a esa venta."]);
                }
                if ($item->product?->requires_serial && !$serial) {
                    throw ValidationException::withMessages(['serial' => 'Este producto se controla por serial/IMEI: indica el serial del equipo recibido.']);
                }
                $product = $item->product;
                $warranty = WarrantyService::statusFor($item);
            } else {
                if (empty($data['product_id'])) {
                    throw ValidationException::withMessages(['product_id' => 'Busca la venta (número o serial) o elige el producto recibido.']);
                }
                $product = Product::findOrFail($data['product_id']);
                $warranty = ['status' => 'unknown', 'until' => null];
            }

            // Un mismo equipo no puede tener dos casos abiertos
            $duplicate = $serial
                ? RmaCase::whereIn('status', [...RmaCase::OPEN_STATUSES, 'resolved'])->where('serial', $serial)->first()
                : null;
            if ($duplicate) {
                throw ValidationException::withMessages(['serial' => "Ese equipo ya tiene el caso {$duplicate->number} abierto."]);
            }

            $order = $item?->order;
            $case = RmaCase::create([
                'number' => self::nextNumber(),
                'status' => 'received',
                'order_id' => $order?->id,
                'order_item_id' => $item?->id,
                'product_id' => $product?->id,
                'product_name' => $item?->name ?? $product->name,
                'serial' => $serial,
                'quantity' => $quantity,
                'customer_party_id' => $data['customer_party_id'] ?? $order?->customer_party_id,
                'customer_name' => ($data['customer_name'] ?? null) ?: ($order?->customerParty?->name ?? $order?->customer_name),
                'customer_phone' => ($data['customer_phone'] ?? null) ?: ($order?->customerParty?->phone ?? $order?->customer_phone),
                'warranty_status' => $warranty['status'],
                'warranty_until' => $warranty['until'],
                'failure_description' => trim($data['failure_description']),
                'received_condition' => $data['received_condition'] ?? null,
                'created_by' => $user->id,
                'received_at' => now(),
            ]);

            self::event($case, $user, null, 'received', 'Equipo recibido. ' . RmaCase::WARRANTY_LABELS[$case->warranty_status] . '.');
            self::audit($user, 'rma_opened', $case, "Abrió el caso de garantía {$case->number} ({$case->product_name})", null, [
                'warranty_status' => $case->warranty_status,
                'serial' => $case->serial,
                'order' => $order?->order_number,
            ], $ip, $userAgent);

            return $case;
        });
    }

    public static function review(RmaCase $case, User $user, ?string $diagnosis): RmaCase
    {
        return self::locked($case, function (RmaCase $case) use ($user, $diagnosis) {
            self::assertStatus($case, ['received', 'in_review'], 'pasar a revisión');
            $from = $case->status;
            $case->update(['status' => 'in_review', 'diagnosis' => $diagnosis ?: $case->diagnosis]);
            self::event($case, $user, $from, 'in_review', $diagnosis ? "Diagnóstico: {$diagnosis}" : null);

            return $case;
        });
    }

    public static function sendToSupplier(RmaCase $case, User $user, int $supplierId, ?string $reference, ?string $note): RmaCase
    {
        return self::locked($case, function (RmaCase $case) use ($user, $supplierId, $reference, $note) {
            self::assertStatus($case, ['received', 'in_review'], 'enviar al proveedor');
            $from = $case->status;
            $case->update([
                'status' => 'at_supplier',
                'supplier_id' => $supplierId,
                'supplier_reference' => $reference,
                'supplier_sent_at' => now(),
                'supplier_returned_at' => null,
                'supplier_result' => null,
            ]);
            $case->load('supplier.party');
            self::event($case, $user, $from, 'at_supplier', trim('Enviado a ' . ($case->supplier?->party?->name ?? 'proveedor')
                . ($reference ? " (ref. {$reference})" : '') . '. ' . ($note ?? '')));
            self::audit($user, 'rma_sent_to_supplier', $case, "Envió el caso {$case->number} al proveedor");

            return $case;
        });
    }

    public static function supplierReturn(RmaCase $case, User $user, string $result, ?float $creditAmount, ?string $note): RmaCase
    {
        return self::locked($case, function (RmaCase $case) use ($user, $result, $creditAmount, $note) {
            self::assertStatus($case, ['at_supplier'], 'registrar la respuesta del proveedor');
            $case->update([
                'status' => 'in_review',
                'supplier_result' => $result,
                'supplier_credit_amount' => $result === 'credited' ? $creditAmount : null,
                'supplier_returned_at' => now(),
            ]);
            self::event($case, $user, 'at_supplier', 'in_review', 'Proveedor: ' . RmaCase::SUPPLIER_RESULT_LABELS[$result]
                . ($result === 'credited' && $creditAmount ? ' por $ ' . number_format($creditAmount, 2) : '') . '. ' . ($note ?? ''));
            self::audit($user, 'rma_supplier_return', $case, "Registró la respuesta del proveedor en {$case->number}: {$result}");

            return $case;
        });
    }

    /**
     * Resolución para el cliente.
     *
     * @param array{resolution: string, notes?: ?string, disposition?: ?string, replacement_serial?: ?string, refund_amount?: ?float, refund_method?: ?string} $data
     */
    public static function resolve(RmaCase $case, User $user, array $data, ?string $ip = null, ?string $userAgent = null): RmaCase
    {
        return self::locked($case, function (RmaCase $case) use ($user, $data, $ip, $userAgent) {
            self::assertStatus($case, ['received', 'in_review'], 'resolver');

            $from = $case->status;
            $resolution = $data['resolution'];
            $notes = trim((string) ($data['notes'] ?? ''));
            $disposition = in_array($resolution, ['replace', 'refund'], true) ? ($data['disposition'] ?? 'scrap') : null;
            $product = $case->product;
            $item = $case->orderItem;
            $qty = (float) $case->quantity;
            $changes = ['resolution' => $resolution, 'resolution_notes' => $notes ?: null, 'defective_disposition' => $disposition];

            if ($resolution === 'rejected' && mb_strlen($notes) < 5) {
                throw ValidationException::withMessages(['notes' => 'Explica por qué se rechaza la garantía (lo verá el cliente en el comprobante).']);
            }

            if ($resolution === 'replace') {
                if (!$product) {
                    throw ValidationException::withMessages(['resolution' => 'El producto ya no existe: no se puede entregar un cambio.']);
                }
                $newSerial = WarrantyService::parseSerials($data['replacement_serial'] ?? null)[0] ?? null;
                if ($product->requires_serial && !$newSerial) {
                    throw ValidationException::withMessages(['replacement_serial' => 'Indica el serial/IMEI de la unidad que se entrega.']);
                }
                if ($newSerial) {
                    if ($newSerial === $case->serial) {
                        throw ValidationException::withMessages(['replacement_serial' => 'El serial nuevo es igual al del equipo recibido.']);
                    }
                    WarrantyService::assertSerials($product, 1, [$newSerial], 'replacement_serial');
                }

                InventoryService::rmaReplacementOut($product, $qty, $case, $user->id);

                if ($case->serial && $item) {
                    OrderItemSerial::where('order_item_id', $item->id)->where('serial', $case->serial)
                        ->update(['status' => 'replaced', 'rma_case_id' => $case->id]);
                }
                if ($newSerial && $item) {
                    OrderItemSerial::create([
                        'order_item_id' => $item->id,
                        'product_id' => $product->id,
                        'serial' => $newSerial,
                        'status' => 'sold',
                        'rma_case_id' => $case->id,
                    ]);
                }
                $changes['replacement_serial'] = $newSerial;
            }

            if ($resolution === 'refund') {
                $changes = array_merge($changes, self::refund($case, $user, $data, $notes));
            }

            if ($disposition === 'restock' && $product) {
                InventoryService::rmaRestockIn($product, $qty, $case, $user->id);
            }

            $case->update(array_merge($changes, [
                'status' => 'resolved',
                'resolved_by' => $user->id,
                'resolved_at' => now(),
            ]));

            $summary = RmaCase::RESOLUTION_LABELS[$resolution]
                . ($resolution === 'replace' && $case->replacement_serial ? " (serial nuevo {$case->replacement_serial})" : '')
                . ($resolution === 'refund' ? ' por $ ' . number_format((float) $case->refund_amount, 2) : '')
                . ($disposition ? '. Equipo recibido: ' . RmaCase::DISPOSITION_LABELS[$disposition] : '')
                . ($notes ? ". {$notes}" : '');
            self::event($case, $user, $from, 'resolved', $summary);
            self::audit($user, 'rma_resolved', $case, "Resolvió el caso {$case->number}: {$summary}", null, [
                'resolution' => $resolution,
                'refund_amount' => $case->refund_amount,
                'credit_note' => $case->creditNote?->number,
                'disposition' => $disposition,
            ], $ip, $userAgent);

            return $case;
        });
    }

    public static function deliver(RmaCase $case, User $user, ?string $note): RmaCase
    {
        return self::locked($case, function (RmaCase $case) use ($user, $note) {
            self::assertStatus($case, ['resolved'], 'entregar');
            $case->update(['status' => 'closed', 'delivered_at' => now()]);
            self::event($case, $user, 'resolved', 'closed', $note ?: 'Entregado al cliente.');
            self::audit($user, 'rma_closed', $case, "Cerró el caso {$case->number} (entregado al cliente)");

            return $case;
        });
    }

    public static function cancel(RmaCase $case, User $user, string $reason): RmaCase
    {
        return self::locked($case, function (RmaCase $case) use ($user, $reason) {
            self::assertStatus($case, ['received', 'in_review'], 'cancelar');
            $from = $case->status;
            $case->update(['status' => 'cancelled']);
            self::event($case, $user, $from, 'cancelled', $reason);
            self::audit($user, 'rma_cancelled', $case, "Canceló el caso {$case->number}: {$reason}");

            return $case;
        });
    }

    /** Importe máximo que aún se puede reembolsar por este caso (línea menos reembolsos previos). */
    public static function maxRefund(RmaCase $case): float
    {
        $item = $case->orderItem;
        if (!$item || (float) $item->quantity <= 0) {
            return 0.0;
        }

        $byQuantity = round((float) $item->total / (float) $item->quantity * (float) $case->quantity, 2);
        $alreadyRefunded = (float) RmaCase::where('order_item_id', $item->id)
            ->where('id', '!=', $case->id)
            ->where('resolution', 'refund')
            ->sum('refund_amount');

        return max(0, round(min($byQuantity, (float) $item->total - $alreadyRefunded), 2));
    }

    /** Nota de crédito parcial, asiento en el libro y devolución del dinero en la caja. */
    private static function refund(RmaCase $case, User $user, array $data, string $notes): array
    {
        if (!$user->hasAnyRole(self::REFUND_ROLES)) {
            throw ValidationException::withMessages(['resolution' => 'Solo administración o supervisión pueden resolver con reembolso.']);
        }

        $item = $case->orderItem;
        $order = $case->order;
        if (!$item || !$order) {
            throw ValidationException::withMessages(['resolution' => 'Sin venta registrada no se puede reembolsar.']);
        }
        if ($order->status !== 'completed') {
            throw ValidationException::withMessages(['resolution' => 'La venta ya no está completada (¿anulada?): no se puede reembolsar.']);
        }

        $fiscal = FiscalDocument::where('order_id', $order->id)->where('document_type', 'FACTURA')->first();
        if ($fiscal && in_array($fiscal->status, ['issued', 'contingency'], true) && $fiscal->provider !== 'sandbox') {
            throw ValidationException::withMessages([
                'resolution' => 'La venta tiene factura fiscal emitida (N° ' . ($fiscal->invoice_number ?: 's/n') . '). '
                    . 'El reembolso requiere una nota de crédito emitida por la imprenta, función aún no disponible. Usa cambio o reparación.',
            ]);
        }

        $max = self::maxRefund($case);
        $amount = round((float) ($data['refund_amount'] ?? $max), 2);
        if ($amount <= 0 || $amount > $max) {
            throw ValidationException::withMessages(['refund_amount' => 'El reembolso debe ser mayor que cero y como máximo $ ' . number_format($max, 2) . '.']);
        }

        $shift = CashShift::activeFor($user);
        if (!$shift) {
            throw ValidationException::withMessages(['resolution' => 'Abre tu turno de caja para registrar la devolución del dinero.']);
        }

        $note = null;
        if (!$order->isPendingDeliveryNote()) {
            FiscalLedgerService::recordSale($order); // asegura el asiento original
            $note = CreditNote::create([
                'number' => 'NC-' . now()->format('Ymd') . '-' . strtoupper(uniqid()),
                'order_id' => $order->id,
                'user_id' => $user->id,
                'customer_name' => $case->customer_name,
                'amount' => $amount,
                'reason' => "Garantía {$case->number}" . ($notes ? ": {$notes}" : ''),
                'status' => 'applied',
                'affected_document_number' => $fiscal?->invoice_number ?: ($order->external_invoice_number ?: $order->order_number),
            ]);
            CreditNoteItem::create([
                'credit_note_id' => $note->id,
                'order_item_id' => $item->id,
                'name' => $item->name,
                'quantity' => $case->quantity,
                'unit_price' => $item->unit_price,
                'total' => $amount,
            ]);
            FiscalIntegrityService::signCreditNote($note);
            FiscalLedgerService::recordLineCreditNote($note, $order, $item, $amount, ['rma_case' => $case->number]);
        }

        Payment::create([
            'order_id' => $order->id,
            'cash_shift_id' => $shift->id,
            'method' => $data['refund_method'] ?? 'cash',
            'amount' => -1 * $amount,
            'reference' => 'Garantía ' . $case->number . ($note ? " / {$note->number}" : ''),
        ]);

        if ($case->serial) {
            OrderItemSerial::where('order_item_id', $item->id)->where('serial', $case->serial)
                ->update(['status' => 'returned', 'rma_case_id' => $case->id]);
        }

        return ['refund_amount' => $amount, 'credit_note_id' => $note?->id];
    }

    private static function locked(RmaCase $case, callable $callback): RmaCase
    {
        return DB::transaction(function () use ($case, $callback) {
            $fresh = RmaCase::whereKey($case->id)->lockForUpdate()->firstOrFail();
            $fresh->load(['orderItem', 'order', 'product']);

            return $callback($fresh);
        });
    }

    private static function assertStatus(RmaCase $case, array $allowed, string $action): void
    {
        if (!in_array($case->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "No se puede {$action}: el caso está «{$case->statusLabel()}».",
            ]);
        }
    }

    private static function event(RmaCase $case, User $user, ?string $from, string $to, ?string $note = null): void
    {
        RmaCaseEvent::create([
            'rma_case_id' => $case->id,
            'user_id' => $user->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note ? trim($note) : null,
        ]);
    }

    private static function audit(User $user, string $action, RmaCase $case, string $description, ?array $before = null, ?array $after = null, ?string $ip = null, ?string $userAgent = null): void
    {
        AuditLog::create([
            'user_id' => $user->id,
            'action' => $action,
            'entity_type' => 'RmaCase',
            'entity_id' => $case->id,
            'description' => $description,
            'data_before' => $before,
            'data_after' => $after ?? ['status' => $case->status],
            'ip_address' => $ip ?? request()?->ip(),
            'user_agent' => $userAgent ?? request()?->userAgent(),
        ]);
    }

    private static function nextNumber(): string
    {
        $prefix = 'RMA-' . now()->format('Ymd') . '-';
        $last = RmaCase::where('number', 'like', $prefix . '%')->orderByDesc('number')->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }
}

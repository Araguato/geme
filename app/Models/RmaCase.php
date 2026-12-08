<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Caso de garantía (RMA). Flujo:
 * received → in_review ⇄ at_supplier → resolved → closed; cancelled mientras siga abierto.
 */
class RmaCase extends Model
{
    public const STATUS_LABELS = [
        'received' => 'Recibido',
        'in_review' => 'En revisión',
        'at_supplier' => 'En el proveedor',
        'resolved' => 'Resuelto (por entregar)',
        'closed' => 'Entregado / cerrado',
        'cancelled' => 'Cancelado',
    ];

    public const STATUS_COLORS = [
        'received' => 'secondary',
        'in_review' => 'info',
        'at_supplier' => 'warning',
        'resolved' => 'primary',
        'closed' => 'success',
        'cancelled' => 'dark',
    ];

    public const OPEN_STATUSES = ['received', 'in_review', 'at_supplier'];

    public const WARRANTY_LABELS = [
        'in_warranty' => 'En garantía',
        'expired' => 'Garantía vencida',
        'no_warranty' => 'Sin garantía',
        'unknown' => 'Sin venta registrada',
    ];

    public const WARRANTY_COLORS = [
        'in_warranty' => 'success',
        'expired' => 'danger',
        'no_warranty' => 'secondary',
        'unknown' => 'warning',
    ];

    public const RESOLUTION_LABELS = [
        'repair' => 'Reparado / devuelto el mismo equipo',
        'replace' => 'Cambio por otra unidad',
        'refund' => 'Reembolso (nota de crédito)',
        'rejected' => 'Rechazado (sin cobertura)',
    ];

    public const SUPPLIER_RESULT_LABELS = [
        'repaired' => 'Lo reparó',
        'replaced' => 'Lo cambió por otra unidad',
        'credited' => 'Dio nota de crédito',
        'rejected' => 'Rechazó la garantía',
    ];

    public const DISPOSITION_LABELS = [
        'scrap' => 'Merma (no vuelve al inventario)',
        'restock' => 'Vuelve al inventario para la venta',
    ];

    protected $fillable = [
        'number', 'status', 'order_id', 'order_item_id', 'product_id', 'product_name', 'serial', 'quantity',
        'customer_party_id', 'customer_name', 'customer_phone', 'warranty_status', 'warranty_until',
        'failure_description', 'received_condition', 'diagnosis',
        'supplier_id', 'supplier_sent_at', 'supplier_reference', 'supplier_returned_at', 'supplier_result', 'supplier_credit_amount',
        'resolution', 'resolution_notes', 'defective_disposition', 'replacement_serial', 'refund_amount', 'credit_note_id',
        'created_by', 'resolved_by', 'received_at', 'resolved_at', 'delivered_at',
    ];

    protected $casts = [
        'warranty_until' => 'date',
        'received_at' => 'datetime',
        'resolved_at' => 'datetime',
        'delivered_at' => 'datetime',
        'supplier_sent_at' => 'datetime',
        'supplier_returned_at' => 'datetime',
    ];

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function daysOpen(): int
    {
        $end = $this->resolved_at ?? now();

        return (int) $this->received_at->diffInDays($end);
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function customerParty()
    {
        return $this->belongsTo(Party::class, 'customer_party_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creditNote()
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function events()
    {
        return $this->hasMany(RmaCaseEvent::class)->orderBy('id');
    }
}

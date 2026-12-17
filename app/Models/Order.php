<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'user_id',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_party_id',
        'document_type',
        'external_invoice_number',
        'affected_document_number',
        'type',
        'status',
        'payment_status',
        'subtotal',
        'tax',
        'discount',
        'total',
        'exchange_rate',
        'notes',
        'delivery_info_id',
        'cash_shift_id',
        'sales_location_id',
        'voided_at',
        'voided_by',
        'void_reason',
        'is_delivery_note',
        'delivery_note_number',
        'invoiced_at',
        'invoiced_by',
        'customer_document',
        'due_date',
        'ordered_at',
        'phone_confirmed_at',
        'phone_confirmed_by',
        'marketing_opt_in',
        'is_presupuesto',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'voided_at' => 'datetime',
        'invoiced_at' => 'datetime',
        'is_delivery_note' => 'boolean',
        'is_presupuesto' => 'boolean',
        'due_date' => 'date',
        'ordered_at' => 'datetime',
        'phone_confirmed_at' => 'datetime',
        'marketing_opt_in' => 'boolean',
    ];

    /** Pedidos web («online») y encargos cargados por el personal («delivery»). */
    public const PREORDER_TYPES = ['online', 'delivery'];

    public function isPreorder(): bool
    {
        return in_array($this->type, self::PREORDER_TYPES, true);
    }

    public function scopePreorders($query)
    {
        return $query->whereIn('type', self::PREORDER_TYPES);
    }

    /**
     * Verificación de un pedido pendiente: [etiqueta, color Bootstrap].
     * «Anticipo verificado» significa que hay abonos que el personal comprobó.
     */
    public function verificationState(float $paid): array
    {
        return match (true) {
            $paid > 0.001 && $paid >= (float) $this->total - 0.005 => ['Pagado', 'success'],
            $paid > 0.001 => ['Anticipo verificado', 'success'],
            $this->phone_confirmed_at !== null => ['Teléfono confirmado', 'info'],
            default => ['Sin verificar', 'warning'],
        };
    }

    public function fiscalDocument()
    {
        return $this->hasOne(FiscalDocument::class)->where('document_type', 'FACTURA');
    }

    public function voider()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function invoicer()
    {
        return $this->belongsTo(User::class, 'invoiced_by');
    }

    /** Nota de entrega aún sin facturar. */
    public function isPendingDeliveryNote(): bool
    {
        return $this->is_delivery_note && $this->status === 'completed';
    }

    public function isVoided(): bool
    {
        return $this->status === 'cancelled' && $this->voided_at !== null;
    }

    public function customerParty()
    {
        return $this->belongsTo(Party::class, 'customer_party_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function pagoMovilReports()
    {
        return $this->hasMany(PagoMovilReport::class)->latest('id');
    }

    public function deliveryInfo()
    {
        return $this->belongsTo(DeliveryInfo::class);
    }

    public function cashShift()
    {
        return $this->belongsTo(CashShift::class);
    }

    public function salesLocation()
    {
        return $this->belongsTo(SalesLocation::class);
    }

    public function creditNotes()
    {
        return $this->hasMany(CreditNote::class);
    }

    public function debitNotes()
    {
        return $this->hasMany(DebitNote::class);
    }
}

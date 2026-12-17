<?php

namespace App\Models;

use App\Services\PreorderService;
use Illuminate\Database\Eloquent\Model;

class PagoMovilReport extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'order_id',
        'status',
        'verifier_driver',
        'payer_bank',
        'payer_document',
        'payer_phone',
        'reference',
        'payment_date',
        'amount_bs',
        'exchange_rate',
        'amount_usd',
        'payment_id',
        'notes',
        'verifier_message',
        'verifier_payload',
        'reviewed_by',
        'reviewed_at',
        'ip_address',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount_bs' => 'float',
        'exchange_rate' => 'float',
        'amount_usd' => 'float',
        'verifier_payload' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function bankName(): string
    {
        return PreorderService::BANKS[$this->payer_bank] ?? $this->payer_bank;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function statusBadge(): array
    {
        return match ($this->status) {
            self::STATUS_VERIFIED => ['Verificado', 'success'],
            self::STATUS_REJECTED => ['Rechazado', 'danger'],
            default => ['Pendiente de verificar', 'warning'],
        };
    }
}

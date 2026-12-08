<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Serial o IMEI de una unidad vendida. */
class OrderItemSerial extends Model
{
    public const STATUS_LABELS = [
        'sold' => 'Vendido',
        'returned' => 'Devuelto',
        'replaced' => 'Cambiado',
    ];

    protected $fillable = ['order_item_id', 'product_id', 'serial', 'status', 'rma_case_id'];

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function rmaCase()
    {
        return $this->belongsTo(RmaCase::class);
    }
}

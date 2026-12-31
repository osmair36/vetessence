<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceRefundItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_refund_id',
        'invoice_item_id',
        'product_id',
        'quantity',
        'unit_price',
        'total',
        'restocked',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
        'restocked' => 'boolean',
    ];

    public function refund(): BelongsTo
    {
        return $this->belongsTo(InvoiceRefund::class, 'invoice_refund_id');
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}

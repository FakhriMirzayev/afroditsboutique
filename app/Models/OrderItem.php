<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        // Name at the time of purchase: the line keeps it even if the
        // product is renamed or deleted later.
        'product_name',
        'quantity',
        'price',
    ];

    protected $casts = [
        'price' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->product_name !== '' && $this->product_name !== null
            ? $this->product_name
            : ($this->product?->name ?? 'Məhsul');
    }
    public function getSubtotalAttribute()
    {
        return $this->price * $this->quantity;
    }
}

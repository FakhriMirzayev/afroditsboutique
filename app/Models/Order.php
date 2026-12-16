<?php

namespace App\Models;

use App\Observers\OrderObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy([OrderObserver::class])]
class Order extends Model
{
    protected $fillable = [
        'customer_id',
        'customer_event_id',
        'occasion_event_type_id',
        'occasion_relationship',

        // Snapshot of what was typed at checkout; the CRM profile is customer_id.
        'customer_name',
        'customer_phone',

        'recipient_name',
        'recipient_phone',

        'delivery_address',

        'delivery_date',
        'delivery_time',

        'card_message',

        // total_price = subtotal - discount_amount + delivery_fee
        'subtotal',
        'discount_amount',
        'discount_percent',
        'discount_reason',
        'delivery_fee',
        'total_price',

        'status',
    ];

    protected $casts = [
        'delivery_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'discount_percent' => 'integer',
        'delivery_fee' => 'decimal:2',
        'total_price' => 'decimal:2',
    ];

    public const DISCOUNT_REASONS = [
        'first_order' => 'İlk sifariş endirimi',
    ];

    public function hasDiscount(): bool
    {
        return (float) $this->discount_amount > 0;
    }

    /** "İlk sifariş endirimi · 15%" for the order pages. */
    public function discountLabel(): ?string
    {
        if (! $this->hasDiscount()) {
            return null;
        }

        $name = self::DISCOUNT_REASONS[$this->discount_reason] ?? 'Endirim';

        return $this->discount_percent ? $name . ' · ' . $this->discount_percent . '%' : $name;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The customer's special day this order was placed for, if any. */
    public function customerEvent(): BelongsTo
    {
        return $this->belongsTo(CustomerEvent::class);
    }

    public function occasionEventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class, 'occasion_event_type_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class)->with('product');
    }

    /** Order statuses in workflow order, with their labels. */
    public const STATUSES = [
        'pending' => 'Gözləyir',
        'confirmed' => 'Təsdiqlənib',
        'preparing' => 'Hazırlanır',
        'delivering' => 'Çatdırılır',
        'completed' => 'Tamamlandı',
        'cancelled' => 'Ləğv edildi',
    ];

    public function getStatusLabelAttribute()
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function products()
    {
        return $this->belongsToMany(
            Product::class,
            'order_items'
        )->withPivot('quantity', 'price');
    }

    public function getFormattedTotalAttribute()
    {
        return number_format((float) $this->total_price, 2);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }
}

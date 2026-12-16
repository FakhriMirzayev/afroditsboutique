<?php

namespace App\Models;

use App\Enums\AudienceType;
use App\Enums\CampaignRunStatus;
use App\Enums\CampaignStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * A holiday campaign. It sends nothing until an administrator activates it;
 * each year (or once) the planner turns it into a CampaignRun for the
 * holiday's date. Deleting archives it - runs and messages stay as history.
 */
class Campaign extends Model
{
    use SoftDeletes;

    public const MAX_DAYS_BEFORE = 30;

    protected $fillable = [
        'name',
        'holiday_id',
        'message_template_id',
        'variables',
        'image_path',
        'product_id',
        'link_url',
        'days_before',
        'send_time',
        'repeats_yearly',
        'audience_type',
        'audience_filters',
        'status',
        'created_by_admin_id',
        'updated_by_admin_id',
        'activated_by_admin_id',
        'activated_at',
    ];

    protected $casts = [
        'variables' => 'array',
        'audience_filters' => 'array',
        'days_before' => 'integer',
        'repeats_yearly' => 'boolean',
        'audience_type' => AudienceType::class,
        'status' => CampaignStatus::class,
        'activated_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    public function holiday(): BelongsTo
    {
        return $this->belongsTo(Holiday::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function runs(): HasMany
    {
        return $this->hasMany(CampaignRun::class);
    }

    public function selectedCustomers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'campaign_customers')
            ->withPivot(['added_by_admin_id', 'created_at']);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by_admin_id');
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'activated_by_admin_id');
    }

    public function isDraft(): bool
    {
        return $this->status === CampaignStatus::Draft;
    }

    public function isActive(): bool
    {
        return $this->status === CampaignStatus::Active && ! $this->trashed();
    }

    /** The run of this campaign that has not finished yet, if any. */
    public function openRun(): ?CampaignRun
    {
        return $this->runs()
            ->whereIn('status', CampaignRunStatus::openValues())
            ->orderBy('holiday_date')
            ->first();
    }

    /** Text the campaign gives a "campaign text" variable. */
    public function variableValue(int $number): ?string
    {
        $value = (is_array($this->variables) ? $this->variables : [])[(string) $number] ?? null;

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    public function filter(string $key): mixed
    {
        return (is_array($this->audience_filters) ? $this->audience_filters : [])[$key] ?? null;
    }

    /** The link the campaign points to: its product page or a typed address. */
    public function link(): ?string
    {
        if ($this->product_id && $this->product && ! $this->product->trashed()) {
            return route('product', $this->product);
        }

        return $this->link_url ?: null;
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}

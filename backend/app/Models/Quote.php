<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'quote_no',
        'customer_id',
        'opportunity_id',
        'quote_date',
        'valid_until',
        'subtotal',
        'discount_amount',
        'total_amount',
        'status',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'quote_date' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'status' => QuoteStatus::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('id');
    }

    /**
     * 数据范围过滤：关联客户或商机在当前用户可见范围内
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $customerIds = Customer::query()->visibleTo($user)->pluck('id');
        $opportunityIds = Opportunity::query()->visibleTo($user)->pluck('id');

        return $query->where(function (Builder $sub) use ($customerIds, $opportunityIds) {
            if ($customerIds->isNotEmpty()) {
                $sub->whereIn('quotes.customer_id', $customerIds);
            }
            if ($opportunityIds->isNotEmpty()) {
                $customerIds->isNotEmpty()
                    ? $sub->orWhereIn('quotes.opportunity_id', $opportunityIds)
                    : $sub->whereIn('quotes.opportunity_id', $opportunityIds);
            }
            if ($customerIds->isEmpty() && $opportunityIds->isEmpty()) {
                $sub->whereRaw('1 = 0');
            }
        });
    }
}

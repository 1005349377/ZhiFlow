<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Services\DataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'payment_no',
        'customer_id',
        'order_id',
        'amount',
        'payment_method',
        'paid_at',
        'status',
        'reference_no',
        'received_by',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'payment_method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    /**
     * 数据范围过滤：按关联订单（优先）或关联客户的数据范围判断可见性
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (app(DataScopeService::class)->visibleUserIds($user) === null) {
            return $query;
        }

        $table = $this->getTable();

        return $query->where(function (Builder $sub) use ($user, $table) {
            $sub->whereHas('order', function (Builder $orderQuery) use ($user) {
                $orderQuery->visibleTo($user);
            })->orWhere(function (Builder $noOrder) use ($user, $table) {
                $noOrder->whereNull($table.'.order_id')
                    ->whereHas('customer', function (Builder $customerQuery) use ($user) {
                        $customerQuery->visibleTo($user);
                    });
            });
        });
    }
}

<?php

namespace App\Models;

use App\Enums\RefundStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Services\DataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Refund extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'refund_no',
        'payment_id',
        'order_id',
        'amount',
        'reason',
        'status',
        'requested_by',
        'approved_by',
        'approved_at',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => RefundStatus::class,
            'approved_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * 数据范围过滤：跟随原收款记录的数据范围
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (app(DataScopeService::class)->visibleUserIds($user) === null) {
            return $query;
        }

        return $query->whereHas('payment', function (Builder $paymentQuery) use ($user) {
            $paymentQuery->visibleTo($user);
        });
    }
}

<?php

namespace App\Models;

use App\Enums\FollowUpType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUp extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'lead_id',
        'opportunity_id',
        'contact_id',
        'user_id',
        'type',
        'content',
        'next_follow_at',
        'result',
    ];

    protected function casts(): array
    {
        return [
            'type' => FollowUpType::class,
            'next_follow_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 数据范围过滤：仅返回关联客户、线索或商机在当前用户可见范围内的记录
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $groups = [
            ['customer_id', Customer::query()->visibleTo($user)->pluck('id')],
            ['lead_id', Lead::query()->visibleToWithCreator($user)->pluck('id')],
            ['opportunity_id', Opportunity::query()->visibleTo($user)->pluck('id')],
        ];

        return $query->where(function (Builder $sub) use ($groups) {
            $applied = false;
            foreach ($groups as [$column, $ids]) {
                if ($ids->isEmpty()) {
                    continue;
                }
                $method = $applied ? 'orWhereIn' : 'whereIn';
                $sub->{$method}('follow_ups.'.$column, $ids);
                $applied = true;
            }
            if (! $applied) {
                $sub->whereRaw('1 = 0');
            }
        });
    }
}

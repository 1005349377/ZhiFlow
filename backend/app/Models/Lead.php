<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\ScopesByDataScope;
use App\Services\DataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use BelongsToTenant, ScopesByDataScope, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'lead_no',
        'company_name',
        'contact_name',
        'phone',
        'email',
        'source',
        'demand',
        'status',
        'owner_user_id',
        'department_id',
        'customer_id',
        'converted_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'converted_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class)->orderByDesc('id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    /**
     * 数据范围过滤：在负责人/部门范围基础上，创建人始终可见自己创建的线索
     */
    public function scopeVisibleToWithCreator(Builder $query, User $user): Builder
    {
        if (app(DataScopeService::class)->visibleUserIds($user) === null) {
            return $query;
        }

        $table = $this->getTable();

        return $query->where(function (Builder $sub) use ($user, $table) {
            $sub->visibleTo($user)->orWhere($table.'.created_by', $user->id);
        });
    }
}

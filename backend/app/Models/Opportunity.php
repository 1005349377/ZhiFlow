<?php

namespace App\Models;

use App\Enums\OpportunityStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\ScopesByDataScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Opportunity extends Model
{
    use BelongsToTenant, ScopesByDataScope, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'opportunity_no',
        'customer_id',
        'contact_id',
        'name',
        'service_type',
        'amount',
        'probability',
        'stage',
        'expected_close_date',
        'owner_user_id',
        'department_id',
        'status',
        'lost_reason',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'probability' => 'integer',
            'status' => OpportunityStatus::class,
            'expected_close_date' => 'date:Y-m-d',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function stageConfig(): BelongsTo
    {
        return $this->belongsTo(OpportunityStage::class, 'stage', 'code');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }
}

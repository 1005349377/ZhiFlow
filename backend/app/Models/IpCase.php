<?php

namespace App\Models;

use App\Enums\IpCaseStatus;
use App\Enums\ServiceCategory;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\ScopesByDataScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class IpCase extends Model
{
    use BelongsToTenant, ScopesByDataScope, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'case_no',
        'case_type',
        'customer_id',
        'order_id',
        'order_item_id',
        'case_name',
        'applicant_name',
        'application_no',
        'category_or_class',
        'jurisdiction',
        'filing_date',
        'status',
        'handler_user_id',
        'owner_user_id',
        'department_id',
        'next_deadline_at',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'case_type' => ServiceCategory::class,
            'filing_date' => 'date:Y-m-d',
            'next_deadline_at' => 'datetime',
            'status' => IpCaseStatus::class,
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

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_user_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(IpCaseParty::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(IpCaseEvent::class)->orderByDesc('event_date')->orderByDesc('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(IpCaseAttachment::class)->orderBy('id');
    }
}

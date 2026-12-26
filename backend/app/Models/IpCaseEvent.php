<?php

namespace App\Models;

use App\Enums\IpCaseEventType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpCaseEvent extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'ip_case_id',
        'event_type',
        'event_date',
        'title',
        'content',
        'operator_user_id',
        'next_deadline_at',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => IpCaseEventType::class,
            'event_date' => 'date:Y-m-d',
            'next_deadline_at' => 'datetime',
        ];
    }

    public function ipCase(): BelongsTo
    {
        return $this->belongsTo(IpCase::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }
}

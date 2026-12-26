<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class OpportunityStage extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'sort',
        'is_won',
        'is_lost',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_won' => 'boolean',
            'is_lost' => 'boolean',
        ];
    }
}

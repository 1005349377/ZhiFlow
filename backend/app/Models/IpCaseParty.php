<?php

namespace App\Models;

use App\Enums\IpCasePartyType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpCaseParty extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'ip_case_id',
        'party_type',
        'name',
        'identifier',
        'contact_info',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'party_type' => IpCasePartyType::class,
        ];
    }

    public function ipCase(): BelongsTo
    {
        return $this->belongsTo(IpCase::class);
    }
}

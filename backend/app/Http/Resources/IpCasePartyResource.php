<?php

namespace App\Http\Resources;

use App\Enums\IpCasePartyType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\IpCaseParty
 */
class IpCasePartyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = $this->party_type instanceof IpCasePartyType
            ? $this->party_type
            : IpCasePartyType::from((string) $this->party_type);

        return [
            'id' => $this->id,
            'ip_case_id' => $this->ip_case_id,
            'party_type' => $type->value,
            'party_type_label' => $type->label(),
            'name' => $this->name,
            'identifier' => $this->identifier,
            'contact_info' => $this->contact_info,
            'remark' => $this->remark,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

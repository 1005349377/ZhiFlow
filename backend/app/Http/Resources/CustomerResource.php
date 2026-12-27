<?php

namespace App\Http\Resources;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = $this->customer_type instanceof CustomerType
            ? $this->customer_type
            : CustomerType::from((string) $this->customer_type);
        $status = $this->status instanceof CustomerStatus
            ? $this->status
            : CustomerStatus::from((string) $this->status);

        $lastFollowUpAt = $this->getAttribute('last_follow_up_at');

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'customer_no' => $this->customer_no,
            'name' => $this->name,
            'customer_type' => $type->value,
            'customer_type_label' => $type->label(),
            'source' => $this->source,
            'industry' => $this->industry,
            'credit_code' => $this->credit_code,
            'phone' => $this->phone,
            'email' => $this->email,
            'province' => $this->province,
            'city' => $this->city,
            'district' => $this->district,
            'province_code' => $this->province_code,
            'city_code' => $this->city_code,
            'district_code' => $this->district_code,
            'address' => $this->address,
            'owner_user_id' => $this->owner_user_id,
            'owner' => $this->whenLoaded('owner', fn () => $this->owner ? [
                'id' => $this->owner->id,
                'name' => $this->owner->name,
            ] : null),
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn () => $this->department ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
            ] : null),
            'level' => $this->level,
            'status' => $status->value,
            'status_label' => $status->label(),
            'remark' => $this->remark,
            'tags' => $this->whenLoaded('tags', fn () => CustomerTagResource::collection($this->tags)),
            'contacts' => $this->whenLoaded('contacts', fn () => ContactResource::collection($this->contacts)),
            'primary_contact' => $this->whenLoaded('primaryContact', fn () => $this->primaryContact
                ? new ContactResource($this->primaryContact)
                : null),
            'last_follow_up_at' => $lastFollowUpAt ? Carbon::parse($lastFollowUpAt)->toIso8601String() : null,
            'owner_histories' => $this->whenLoaded('ownerHistories', fn () => $this->ownerHistories->map(fn ($log) => [
                'id' => $log->id,
                'before' => $log->before,
                'after' => $log->after,
                'operator' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name] : null,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

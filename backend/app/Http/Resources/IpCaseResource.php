<?php

namespace App\Http\Resources;

use App\Enums\IpCaseStatus;
use App\Enums\ServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\IpCase
 */
class IpCaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof IpCaseStatus
            ? $this->status
            : IpCaseStatus::from((string) $this->status);
        $type = $this->case_type instanceof ServiceCategory
            ? $this->case_type
            : ServiceCategory::from((string) $this->case_type);

        return [
            'id' => $this->id,
            'case_no' => $this->case_no,
            'case_type' => $type->value,
            'case_type_label' => $type->label(),
            'customer_id' => $this->customer_id,
            'order_id' => $this->order_id,
            'order_item_id' => $this->order_item_id,
            'case_name' => $this->case_name,
            'applicant_name' => $this->applicant_name,
            'status' => $status->value,
            'status_label' => $status->label(),
            'handler_user_id' => $this->handler_user_id,
            'owner_user_id' => $this->owner_user_id,
            'next_deadline_at' => $this->next_deadline_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

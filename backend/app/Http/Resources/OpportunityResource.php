<?php

namespace App\Http\Resources;

use App\Enums\OpportunityStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Opportunity
 */
class OpportunityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof OpportunityStatus
            ? $this->status
            : OpportunityStatus::from((string) $this->status);

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'opportunity_no' => $this->opportunity_no,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'customer_no' => $this->customer->customer_no,
            ] : null),
            'contact_id' => $this->contact_id,
            'contact' => $this->whenLoaded('contact', fn () => $this->contact ? [
                'id' => $this->contact->id,
                'name' => $this->contact->name,
            ] : null),
            'name' => $this->name,
            'service_type' => $this->service_type,
            'amount' => (string) $this->amount,
            'probability' => (int) $this->probability,
            'stage' => $this->stage,
            'stage_name' => $this->whenLoaded('stageConfig', fn () => $this->stageConfig?->name ?? $this->stage),
            'stage_config' => $this->whenLoaded('stageConfig', fn () => $this->stageConfig ? [
                'code' => $this->stageConfig->code,
                'name' => $this->stageConfig->name,
                'is_won' => (bool) $this->stageConfig->is_won,
                'is_lost' => (bool) $this->stageConfig->is_lost,
            ] : null),
            'expected_close_date' => $this->expected_close_date?->format('Y-m-d'),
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
            'status' => $status->value,
            'status_label' => $status->label(),
            'lost_reason' => $this->lost_reason,
            'remark' => $this->remark,
            'quotes_count' => $this->whenCounted('quotes'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

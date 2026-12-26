<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof OrderStatus
            ? $this->status
            : OrderStatus::from((string) $this->status);

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_no' => $this->order_no,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'customer_no' => $this->customer->customer_no,
            ] : null),
            'contract_id' => $this->contract_id,
            'contract' => $this->whenLoaded('contract', fn () => $this->contract ? [
                'id' => $this->contract->id,
                'contract_no' => $this->contract->contract_no,
                'name' => $this->contract->name,
            ] : null),
            'order_date' => $this->order_date?->format('Y-m-d'),
            'total_amount' => (string) $this->total_amount,
            'received_amount' => (string) $this->received_amount,
            'status' => $status->value,
            'status_label' => $status->label(),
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
            'remark' => $this->remark,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'items' => $this->whenLoaded('items', fn () => OrderItemResource::collection($this->items)),
            'cases' => $this->whenLoaded('cases', fn () => IpCaseResource::collection($this->cases)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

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
            'tenant_id' => $this->tenant_id,
            'case_no' => $this->case_no,
            'case_type' => $type->value,
            'case_type_label' => $type->label(),
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'customer_no' => $this->customer->customer_no,
            ] : null),
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_no' => $this->order->order_no,
                'order_date' => $this->order->order_date?->format('Y-m-d'),
            ] : null),
            'order_item_id' => $this->order_item_id,
            'order_item' => $this->whenLoaded('orderItem', fn () => $this->orderItem ? [
                'id' => $this->orderItem->id,
                'item_name' => $this->orderItem->item_name,
            ] : null),
            'case_name' => $this->case_name,
            'applicant_name' => $this->applicant_name,
            'application_no' => $this->application_no,
            'category_or_class' => $this->category_or_class,
            'jurisdiction' => $this->jurisdiction,
            'filing_date' => $this->filing_date?->format('Y-m-d'),
            'status' => $status->value,
            'status_label' => $status->label(),
            'handler_user_id' => $this->handler_user_id,
            'handler' => $this->whenLoaded('handler', fn () => $this->handler ? [
                'id' => $this->handler->id,
                'name' => $this->handler->name,
            ] : null),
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
            'next_deadline_at' => $this->next_deadline_at?->toIso8601String(),
            'remark' => $this->remark,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'parties' => $this->whenLoaded('parties', fn () => IpCasePartyResource::collection($this->parties)),
            'events' => $this->whenLoaded('events', fn () => IpCaseEventResource::collection($this->events)),
            'attachments' => $this->whenLoaded('attachments', fn () => IpCaseAttachmentResource::collection($this->attachments)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

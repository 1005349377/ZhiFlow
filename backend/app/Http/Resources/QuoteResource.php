<?php

namespace App\Http\Resources;

use App\Enums\QuoteStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Quote
 */
class QuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof QuoteStatus
            ? $this->status
            : QuoteStatus::from((string) $this->status);

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'quote_no' => $this->quote_no,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'customer_no' => $this->customer->customer_no,
            ] : null),
            'opportunity_id' => $this->opportunity_id,
            'opportunity' => $this->whenLoaded('opportunity', fn () => $this->opportunity ? [
                'id' => $this->opportunity->id,
                'opportunity_no' => $this->opportunity->opportunity_no,
                'name' => $this->opportunity->name,
            ] : null),
            'quote_date' => $this->quote_date?->format('Y-m-d'),
            'valid_until' => $this->valid_until?->format('Y-m-d'),
            'subtotal' => (string) $this->subtotal,
            'discount_amount' => (string) $this->discount_amount,
            'total_amount' => (string) $this->total_amount,
            'status' => $status->value,
            'status_label' => $status->label(),
            'remark' => $this->remark,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'items' => $this->whenLoaded('items', fn () => QuoteItemResource::collection($this->items)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Enums\ServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $category = $this->service_category instanceof ServiceCategory
            ? $this->service_category
            : ServiceCategory::from((string) $this->service_category);

        return [
            'id' => $this->id,
            'service_item_id' => $this->service_item_id,
            'item_name' => $this->item_name,
            'quantity' => (string) $this->quantity,
            'unit_price' => (string) $this->unit_price,
            'amount' => (string) $this->amount,
            'service_category' => $category->value,
            'service_category_label' => $category->label(),
            'delivery_note' => $this->delivery_note,
            'cases_count' => $this->whenCounted('cases'),
        ];
    }
}

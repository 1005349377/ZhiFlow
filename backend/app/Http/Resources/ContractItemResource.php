<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\ContractItem
 */
class ContractItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'service_item_id' => $this->service_item_id,
            'item_name' => $this->item_name,
            'quantity' => (string) $this->quantity,
            'unit_price' => (string) $this->unit_price,
            'amount' => (string) $this->amount,
            'description' => $this->description,
        ];
    }
}

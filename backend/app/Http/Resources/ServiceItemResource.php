<?php

namespace App\Http\Resources;

use App\Enums\CommonStatus;
use App\Enums\ServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\ServiceItem
 */
class ServiceItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $category = $this->category instanceof ServiceCategory
            ? $this->category
            : ServiceCategory::from((string) $this->category);
        $status = $this->status instanceof CommonStatus
            ? $this->status
            : CommonStatus::from((string) $this->status);

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'code' => $this->code,
            'name' => $this->name,
            'category' => $category->value,
            'category_label' => $category->label(),
            'description' => $this->description,
            'default_price' => (string) $this->default_price,
            'status' => $status->value,
            'status_label' => $status->label(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

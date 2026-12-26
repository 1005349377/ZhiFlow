<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\OpportunityStage
 */
class OpportunityStageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'sort' => (int) $this->sort,
            'is_won' => (bool) $this->is_won,
            'is_lost' => (bool) $this->is_lost,
            'status' => $this->status,
            'status_label' => $this->status === 'active' ? '启用' : '停用',
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Enums\CommonStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Department
 */
class DepartmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status === 'active' ? CommonStatus::Active : CommonStatus::Disabled;

        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'code' => $this->code,
            'leader_user_id' => $this->leader_user_id,
            'leader' => $this->whenLoaded('leader', fn () => $this->leader ? [
                'id' => $this->leader->id,
                'name' => $this->leader->name,
            ] : null),
            'sort' => $this->sort,
            'status' => $status->value,
            'status_label' => $status->label(),
            'users_count' => $this->whenCounted('users', fn () => (int) $this->users_count),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

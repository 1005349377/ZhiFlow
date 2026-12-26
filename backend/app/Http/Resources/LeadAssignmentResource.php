<?php

namespace App\Http\Resources;

use App\Enums\LeadAssignmentAction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\LeadAssignment
 */
class LeadAssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $action = $this->action instanceof LeadAssignmentAction
            ? $this->action
            : LeadAssignmentAction::from((string) $this->action);

        return [
            'id' => $this->id,
            'lead_id' => $this->lead_id,
            'from_user_id' => $this->from_user_id,
            'from_user' => $this->whenLoaded('fromUser', fn () => $this->fromUser ? [
                'id' => $this->fromUser->id,
                'name' => $this->fromUser->name,
            ] : null),
            'to_user_id' => $this->to_user_id,
            'to_user' => $this->whenLoaded('toUser', fn () => $this->toUser ? [
                'id' => $this->toUser->id,
                'name' => $this->toUser->name,
            ] : null),
            'action' => $action->value,
            'action_label' => $action->label(),
            'reason' => $this->reason,
            'assigned_by' => $this->assigned_by,
            'operator' => $this->whenLoaded('assignedByUser', fn () => $this->assignedByUser ? [
                'id' => $this->assignedByUser->id,
                'name' => $this->assignedByUser->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

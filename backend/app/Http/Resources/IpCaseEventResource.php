<?php

namespace App\Http\Resources;

use App\Enums\IpCaseEventType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\IpCaseEvent
 */
class IpCaseEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = $this->event_type instanceof IpCaseEventType
            ? $this->event_type
            : IpCaseEventType::from((string) $this->event_type);

        return [
            'id' => $this->id,
            'ip_case_id' => $this->ip_case_id,
            'event_type' => $type->value,
            'event_type_label' => $type->label(),
            'event_date' => $this->event_date?->format('Y-m-d'),
            'title' => $this->title,
            'content' => $this->content,
            'operator_user_id' => $this->operator_user_id,
            'operator' => $this->whenLoaded('operator', fn () => $this->operator ? [
                'id' => $this->operator->id,
                'name' => $this->operator->name,
            ] : null),
            'next_deadline_at' => $this->next_deadline_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

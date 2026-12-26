<?php

namespace App\Http\Resources;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Refund
 */
class RefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof RefundStatus
            ? $this->status
            : RefundStatus::from((string) $this->status);

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'refund_no' => $this->refund_no,
            'payment_id' => $this->payment_id,
            'payment' => $this->whenLoaded('payment', function () {
                if (! $this->payment) {
                    return null;
                }

                $paymentStatus = $this->payment->status instanceof PaymentStatus
                    ? $this->payment->status
                    : PaymentStatus::from((string) $this->payment->status);
                $method = $this->payment->payment_method instanceof PaymentMethod
                    ? $this->payment->payment_method
                    : PaymentMethod::from((string) $this->payment->payment_method);

                return [
                    'id' => $this->payment->id,
                    'payment_no' => $this->payment->payment_no,
                    'amount' => (string) $this->payment->amount,
                    'payment_method' => $method->value,
                    'payment_method_label' => $method->label(),
                    'paid_at' => $this->payment->paid_at?->toIso8601String(),
                    'status' => $paymentStatus->value,
                    'status_label' => $paymentStatus->label(),
                    'customer' => $this->payment->relationLoaded('customer') && $this->payment->customer ? [
                        'id' => $this->payment->customer->id,
                        'name' => $this->payment->customer->name,
                        'customer_no' => $this->payment->customer->customer_no,
                    ] : null,
                ];
            }),
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_no' => $this->order->order_no,
                'order_date' => $this->order->order_date?->format('Y-m-d'),
            ] : null),
            'amount' => (string) $this->amount,
            'reason' => $this->reason,
            'status' => $status->value,
            'status_label' => $status->label(),
            'requested_by' => $this->requested_by,
            'requester' => $this->whenLoaded('requester', fn () => $this->requester ? [
                'id' => $this->requester->id,
                'name' => $this->requester->name,
            ] : null),
            'approved_by' => $this->approved_by,
            'approver' => $this->whenLoaded('approver', fn () => $this->approver ? [
                'id' => $this->approver->id,
                'name' => $this->approver->name,
            ] : null),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

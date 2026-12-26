<?php

namespace App\Http\Resources;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof PaymentStatus
            ? $this->status
            : PaymentStatus::from((string) $this->status);
        $method = $this->payment_method instanceof PaymentMethod
            ? $this->payment_method
            : PaymentMethod::from((string) $this->payment_method);

        $amount = (float) $this->amount;
        $reserved = $this->reservedRefundAmount();
        $paid = $this->paidRefundAmount();

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'payment_no' => $this->payment_no,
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
                'total_amount' => (string) $this->order->total_amount,
            ] : null),
            'amount' => (string) $this->amount,
            'payment_method' => $method->value,
            'payment_method_label' => $method->label(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'reference_no' => $this->reference_no,
            'received_by' => $this->received_by,
            'receiver' => $this->whenLoaded('receiver', fn () => $this->receiver ? [
                'id' => $this->receiver->id,
                'name' => $this->receiver->name,
            ] : null),
            'remark' => $this->remark,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'refunded_amount' => number_format($paid, 2, '.', ''),
            'reserved_refund_amount' => number_format($reserved, 2, '.', ''),
            'refundable_amount' => number_format(max(round($amount - $reserved, 2), 0), 2, '.', ''),
            'refunds' => $this->whenLoaded('refunds', fn () => RefundResource::collection($this->refunds)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function reservedRefundAmount(): float
    {
        if ($this->relationLoaded('refunds')) {
            return (float) $this->refunds
                ->filter(function ($refund) {
                    $value = $refund->status instanceof RefundStatus
                        ? $refund->status->value
                        : (string) $refund->status;

                    return in_array($value, RefundStatus::reservedValues(), true);
                })
                ->sum('amount');
        }

        $attributes = $this->resource->getAttributes();
        if (array_key_exists('reserved_refund_amount', $attributes)) {
            return (float) $attributes['reserved_refund_amount'];
        }

        return 0.0;
    }

    private function paidRefundAmount(): float
    {
        if ($this->relationLoaded('refunds')) {
            return (float) $this->refunds
                ->filter(function ($refund) {
                    $value = $refund->status instanceof RefundStatus
                        ? $refund->status->value
                        : (string) $refund->status;

                    return $value === RefundStatus::Paid->value;
                })
                ->sum('amount');
        }

        $attributes = $this->resource->getAttributes();
        if (array_key_exists('paid_refund_amount', $attributes)) {
            return (float) $attributes['paid_refund_amount'];
        }

        return 0.0;
    }
}

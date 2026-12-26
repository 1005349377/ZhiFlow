<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Exceptions\BusinessException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(private readonly NumberSequenceService $numberSequence)
    {
    }

    /**
     * 登记收款：写入收款记录并同步订单已收金额
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, Customer $customer, ?Order $order = null): Payment
    {
        $tenantId = (int) app(TenantContext::class)->id();

        return DB::transaction(function () use ($data, $actor, $tenantId, $customer, $order) {
            $lockedOrder = null;
            if ($order) {
                $lockedOrder = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            }

            $payment = Payment::query()->create([
                'tenant_id' => $tenantId,
                'payment_no' => $this->numberSequence->next($tenantId, 'payment', 'SK'),
                'customer_id' => $customer->id,
                'order_id' => $lockedOrder?->id,
                'amount' => round((float) $data['amount'], 2),
                'payment_method' => $data['payment_method'],
                'paid_at' => $data['paid_at'],
                'status' => PaymentStatus::Confirmed,
                'reference_no' => $data['reference_no'] ?? null,
                'received_by' => $actor->id,
                'remark' => $data['remark'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($lockedOrder) {
                $this->recalculateOrderReceived($lockedOrder);
            }

            AuditLogger::log('payment.created', $payment, null, $this->snapshot($payment->fresh()));

            return $payment;
        });
    }

    /**
     * 作废收款：已确认且无未驳回退款时可作废，不物理删除
     */
    public function void(Payment $payment, User $actor): Payment
    {
        return DB::transaction(function () use ($payment, $actor) {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            $status = $locked->status instanceof PaymentStatus
                ? $locked->status
                : PaymentStatus::from((string) $locked->status);

            if ($status !== PaymentStatus::Confirmed) {
                throw new BusinessException('PAYMENT_STATUS_INVALID', '仅已确认的收款记录可以作废');
            }

            $hasRefunds = Refund::query()
                ->where('payment_id', $locked->id)
                ->whereIn('status', RefundStatus::reservedValues())
                ->exists();

            if ($hasRefunds) {
                throw new BusinessException('PAYMENT_HAS_REFUNDS', '该收款存在待审批、已批准或已退款的退款记录，不能作废');
            }

            $before = $this->snapshot($locked);

            $locked->update([
                'status' => PaymentStatus::Voided,
                'updated_by' => $actor->id,
            ]);

            if ($locked->order_id) {
                $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->first();
                if ($order) {
                    $this->recalculateOrderReceived($order);
                }
            }

            AuditLogger::log('payment.voided', $locked, $before, $this->snapshot($locked->fresh()));

            return $locked->fresh();
        });
    }

    /**
     * 同步订单已收金额 = Σ已确认收款 - Σ已退款
     */
    public function recalculateOrderReceived(Order $order): void
    {
        $confirmedPayments = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Confirmed->value)
            ->sum('amount');

        $paidRefunds = Refund::query()
            ->where('order_id', $order->id)
            ->where('status', RefundStatus::Paid->value)
            ->sum('amount');

        $received = max(round((float) $confirmedPayments - (float) $paidRefunds, 2), 0);

        $order->update(['received_amount' => $received]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Payment $payment): array
    {
        $status = $payment->status instanceof PaymentStatus
            ? $payment->status->value
            : (string) $payment->status;

        return [
            'payment_no' => $payment->payment_no,
            'customer_id' => $payment->customer_id,
            'order_id' => $payment->order_id,
            'amount' => (string) $payment->amount,
            'payment_method' => $payment->payment_method instanceof \App\Enums\PaymentMethod
                ? $payment->payment_method->value
                : (string) $payment->payment_method,
            'paid_at' => $payment->paid_at?->format('Y-m-d H:i:s'),
            'status' => $status,
            'reference_no' => $payment->reference_no,
        ];
    }
}

<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

class RefundService
{
    public function __construct(
        private readonly NumberSequenceService $numberSequence,
        private readonly PaymentService $paymentService
    ) {
    }

    /**
     * 申请退款：校验原收款状态与可退余额（行锁防并发超额）
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, Payment $payment): Refund
    {
        $tenantId = (int) app(TenantContext::class)->id();

        return DB::transaction(function () use ($data, $actor, $tenantId, $payment) {
            $lockedPayment = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            $paymentStatus = $lockedPayment->status instanceof PaymentStatus
                ? $lockedPayment->status
                : PaymentStatus::from((string) $lockedPayment->status);

            if ($paymentStatus !== PaymentStatus::Confirmed) {
                throw new BusinessException('PAYMENT_NOT_REFUNDABLE', '仅已确认的收款记录可以申请退款');
            }

            $reserved = (float) Refund::query()
                ->where('payment_id', $lockedPayment->id)
                ->whereIn('status', RefundStatus::reservedValues())
                ->sum('amount');

            $remaining = round((float) $lockedPayment->amount - $reserved, 2);
            $amount = round((float) $data['amount'], 2);

            if ($amount > $remaining) {
                throw new BusinessException(
                    'REFUND_EXCEEDS_BALANCE',
                    '退款金额超过原收款可退余额（当前可退 '.number_format(max($remaining, 0), 2, '.', '').' 元）'
                );
            }

            $refund = Refund::query()->create([
                'tenant_id' => $tenantId,
                'refund_no' => $this->numberSequence->next($tenantId, 'refund', 'TK'),
                'payment_id' => $lockedPayment->id,
                'order_id' => $lockedPayment->order_id,
                'amount' => $amount,
                'reason' => $data['reason'],
                'status' => RefundStatus::Pending,
                'requested_by' => $actor->id,
            ]);

            AuditLogger::log('refund.created', $refund, null, $this->snapshot($refund->fresh()));

            return $refund;
        });
    }

    /**
     * 退款审批：待审批 → 已批准 / 已驳回
     */
    public function updateStatus(Refund $refund, RefundStatus $target, User $actor): Refund
    {
        if (! in_array($target, [RefundStatus::Approved, RefundStatus::Rejected], true)) {
            throw new BusinessException('REFUND_STATUS_INVALID', '退款审批结果不合法');
        }

        return DB::transaction(function () use ($refund, $target, $actor) {
            $locked = Refund::query()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            $current = $locked->status instanceof RefundStatus
                ? $locked->status
                : RefundStatus::from((string) $locked->status);

            if ($current !== RefundStatus::Pending) {
                throw new BusinessException(
                    'REFUND_STATUS_INVALID',
                    "退款状态不能从「{$current->label()}」变更为「{$target->label()}」"
                );
            }

            $before = $this->snapshot($locked);

            $locked->update([
                'status' => $target,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            AuditLogger::log(
                $target === RefundStatus::Approved ? 'refund.approved' : 'refund.rejected',
                $locked,
                $before,
                $this->snapshot($locked->fresh())
            );

            return $locked->fresh();
        });
    }

    /**
     * 登记退款完成：已批准 → 已退款，并回写订单已收金额
     */
    public function markPaid(Refund $refund, User $actor): Refund
    {
        return DB::transaction(function () use ($refund, $actor) {
            $locked = Refund::query()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            $current = $locked->status instanceof RefundStatus
                ? $locked->status
                : RefundStatus::from((string) $locked->status);

            if ($current !== RefundStatus::Approved) {
                throw new BusinessException(
                    'REFUND_STATUS_INVALID',
                    "退款状态不能从「{$current->label()}」变更为「已退款」"
                );
            }

            $before = $this->snapshot($locked);

            $locked->update([
                'status' => RefundStatus::Paid,
                'refunded_at' => now(),
            ]);

            if ($locked->order_id) {
                $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->first();
                if ($order) {
                    $this->paymentService->recalculateOrderReceived($order);
                }
            }

            AuditLogger::log('refund.paid', $locked, $before, $this->snapshot($locked->fresh()));

            return $locked->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Refund $refund): array
    {
        $status = $refund->status instanceof RefundStatus
            ? $refund->status->value
            : (string) $refund->status;

        return [
            'refund_no' => $refund->refund_no,
            'payment_id' => $refund->payment_id,
            'order_id' => $refund->order_id,
            'amount' => (string) $refund->amount,
            'status' => $status,
            'reason' => $refund->reason,
            'approved_by' => $refund->approved_by,
            'approved_at' => $refund->approved_at?->format('Y-m-d H:i:s'),
            'refunded_at' => $refund->refunded_at?->format('Y-m-d H:i:s'),
        ];
    }
}

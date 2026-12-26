<?php

namespace App\Services;

use App\Enums\QuoteStatus;
use App\Exceptions\BusinessException;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

class QuoteService
{
    public function __construct(private readonly NumberSequenceService $numberSequence)
    {
    }

    /**
     * 创建报价单（金额由后端根据明细计算，忽略前端提交的合计）
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Quote
    {
        $tenantId = (int) app(TenantContext::class)->id();
        [$itemRows, $subtotal, $discount, $total] = $this->calculate($data);

        return DB::transaction(function () use ($data, $actor, $tenantId, $itemRows, $subtotal, $discount, $total) {
            $quote = Quote::query()->create([
                'tenant_id' => $tenantId,
                'quote_no' => $this->numberSequence->next($tenantId, 'quote', 'BJ'),
                'customer_id' => $data['customer_id'],
                'opportunity_id' => $data['opportunity_id'] ?? null,
                'quote_date' => $data['quote_date'],
                'valid_until' => $data['valid_until'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total_amount' => $total,
                'status' => QuoteStatus::Draft,
                'remark' => $data['remark'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->insertItems($quote, $itemRows);

            AuditLogger::log('quote.created', $quote, null, $this->snapshot($quote->fresh(['items'])));

            return $quote;
        });
    }

    /**
     * 更新报价单（仅草稿可编辑，明细整体替换并重新计算金额）
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Quote $quote, array $data, User $actor): Quote
    {
        [$itemRows, $subtotal, $discount, $total] = $this->calculate($data);

        return DB::transaction(function () use ($quote, $data, $actor, $itemRows, $subtotal, $discount, $total) {
            $locked = Quote::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();

            $status = $locked->status instanceof QuoteStatus
                ? $locked->status
                : QuoteStatus::from((string) $locked->status);

            if ($status !== QuoteStatus::Draft) {
                throw new BusinessException('QUOTE_NOT_EDITABLE', '仅草稿状态的报价单可以编辑');
            }

            $before = $this->snapshot($locked->load('items'));

            $locked->update([
                'customer_id' => $data['customer_id'],
                'opportunity_id' => $data['opportunity_id'] ?? null,
                'quote_date' => $data['quote_date'],
                'valid_until' => $data['valid_until'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total_amount' => $total,
                'remark' => $data['remark'] ?? null,
                'updated_by' => $actor->id,
            ]);

            QuoteItem::query()->where('quote_id', $locked->id)->delete();
            $this->insertItems($locked, $itemRows);

            AuditLogger::log('quote.updated', $locked, $before, $this->snapshot($locked->fresh(['items'])));

            return $locked;
        });
    }

    /**
     * 报价状态流转：draft -> sent -> accepted / rejected / expired
     */
    public function changeStatus(Quote $quote, QuoteStatus $target, User $actor): Quote
    {
        return DB::transaction(function () use ($quote, $target, $actor) {
            $locked = Quote::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();

            $current = $locked->status instanceof QuoteStatus
                ? $locked->status
                : QuoteStatus::from((string) $locked->status);

            $allowed = match ($current) {
                QuoteStatus::Draft => [QuoteStatus::Sent],
                QuoteStatus::Sent => [QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Expired],
                default => [],
            };

            if (! in_array($target, $allowed, true)) {
                throw new BusinessException(
                    'QUOTE_STATUS_INVALID',
                    "报价状态不能从「{$current->label()}」变更为「{$target->label()}」"
                );
            }

            $locked->update([
                'status' => $target,
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('quote.status_changed', $locked, ['status' => $current->value], ['status' => $target->value]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<int, array<string, mixed>>, 1: float, 2: float, 3: float}
     */
    private function calculate(array $data): array
    {
        $itemRows = [];
        $subtotal = 0.0;

        foreach ($data['items'] as $item) {
            $quantity = round((float) $item['quantity'], 2);
            $unitPrice = round((float) $item['unit_price'], 2);
            $discount = round((float) ($item['discount'] ?? 0), 2);
            $amount = round($quantity * $unitPrice - $discount, 2);

            if ($amount < 0) {
                throw new BusinessException('QUOTE_ITEM_AMOUNT_INVALID', '明细金额不能小于 0（折扣不能超过数量×单价）');
            }

            $subtotal = round($subtotal + $amount, 2);

            $itemRows[] = [
                'service_item_id' => $item['service_item_id'] ?? null,
                'item_name' => $item['item_name'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'amount' => $amount,
                'remark' => $item['remark'] ?? null,
            ];
        }

        $discountAmount = round((float) ($data['discount_amount'] ?? 0), 2);

        if ($discountAmount > $subtotal) {
            throw new BusinessException('QUOTE_DISCOUNT_EXCEEDED', '整单折扣不能超过明细合计金额');
        }

        $total = round($subtotal - $discountAmount, 2);

        return [$itemRows, $subtotal, $discountAmount, $total];
    }

    /**
     * @param  array<int, array<string, mixed>>  $itemRows
     */
    private function insertItems(Quote $quote, array $itemRows): void
    {
        foreach ($itemRows as $row) {
            QuoteItem::query()->create([
                ...$row,
                'tenant_id' => $quote->tenant_id,
                'quote_id' => $quote->id,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Quote $quote): array
    {
        $status = $quote->status instanceof QuoteStatus ? $quote->status->value : (string) $quote->status;

        return [
            'quote_no' => $quote->quote_no,
            'customer_id' => $quote->customer_id,
            'opportunity_id' => $quote->opportunity_id,
            'subtotal' => (string) $quote->subtotal,
            'discount_amount' => (string) $quote->discount_amount,
            'total_amount' => (string) $quote->total_amount,
            'status' => $status,
            'items_count' => $quote->relationLoaded('items') ? $quote->items->count() : $quote->items()->count(),
        ];
    }
}

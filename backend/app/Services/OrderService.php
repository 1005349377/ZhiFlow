<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Enums\IpCaseStatus;
use App\Enums\OrderStatus;
use App\Enums\ServiceCategory;
use App\Exceptions\BusinessException;
use App\Models\Contract;
use App\Models\IpCase;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(private readonly NumberSequenceService $numberSequence)
    {
    }

    /**
     * 创建订单：可由已签署合同带出明细与金额，也支持手动录入明细
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?Contract $contract = null): Order
    {
        $tenantId = (int) app(TenantContext::class)->id();

        if ($contract) {
            $status = $contract->status instanceof ContractStatus
                ? $contract->status
                : ContractStatus::from((string) $contract->status);

            if ($status !== ContractStatus::Signed) {
                throw new BusinessException('CONTRACT_NOT_SIGNED', '仅已签署的合同可以生成订单');
            }

            $contract->loadMissing(['items.serviceItem']);
            $customerId = (int) $contract->customer_id;
            [$itemRows, $total] = $this->itemsFromContract($contract);
        } else {
            $customerId = (int) $data['customer_id'];
            [$itemRows, $total] = $this->calculate($data);
        }

        [$ownerId, $departmentId] = $this->resolveOwner($data, $actor);

        return DB::transaction(function () use ($data, $actor, $tenantId, $contract, $customerId, $itemRows, $total, $ownerId, $departmentId) {
            $order = Order::query()->create([
                'tenant_id' => $tenantId,
                'order_no' => $this->numberSequence->next($tenantId, 'order', 'DD'),
                'customer_id' => $customerId,
                'contract_id' => $contract?->id,
                'order_date' => $data['order_date'],
                'total_amount' => $total,
                'received_amount' => 0,
                'status' => OrderStatus::Pending,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'remark' => $data['remark'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->insertItems($order, $itemRows);

            AuditLogger::log('order.created', $order, null, $this->snapshot($order->fresh(['items'])));

            return $order;
        });
    }

    /**
     * 更新订单（仅待处理状态的手动订单可编辑）
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Order $order, array $data, User $actor): Order
    {
        [$itemRows, $total] = $this->calculate($data);
        [$ownerId, $departmentId] = $this->resolveOwner($data, $actor);

        return DB::transaction(function () use ($order, $data, $actor, $itemRows, $total, $ownerId, $departmentId) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $status = $locked->status instanceof OrderStatus
                ? $locked->status
                : OrderStatus::from((string) $locked->status);

            if ($status !== OrderStatus::Pending) {
                throw new BusinessException('ORDER_NOT_EDITABLE', '仅待处理状态的订单可以编辑');
            }

            if ($locked->contract_id !== null) {
                throw new BusinessException('ORDER_NOT_EDITABLE', '由合同生成的订单不支持编辑明细');
            }

            $before = $this->snapshot($locked->load('items'));

            $locked->update([
                'customer_id' => $data['customer_id'],
                'order_date' => $data['order_date'],
                'total_amount' => $total,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'remark' => $data['remark'] ?? null,
                'updated_by' => $actor->id,
            ]);

            OrderItem::query()->where('order_id', $locked->id)->delete();
            $this->insertItems($locked, $itemRows);

            AuditLogger::log('order.updated', $locked, $before, $this->snapshot($locked->fresh(['items'])));

            return $locked;
        });
    }

    /**
     * 订单状态流转：pending -> in_progress -> completed，进行中或待处理可取消
     */
    public function changeStatus(Order $order, OrderStatus $target, User $actor): Order
    {
        return DB::transaction(function () use ($order, $target, $actor) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $current = $locked->status instanceof OrderStatus
                ? $locked->status
                : OrderStatus::from((string) $locked->status);

            $allowed = match ($current) {
                OrderStatus::Pending => [OrderStatus::InProgress, OrderStatus::Cancelled],
                OrderStatus::InProgress => [OrderStatus::Completed, OrderStatus::Cancelled],
                default => [],
            };

            if (! in_array($target, $allowed, true)) {
                throw new BusinessException(
                    'ORDER_STATUS_INVALID',
                    "订单状态不能从「{$current->label()}」变更为「{$target->label()}」"
                );
            }

            $locked->update([
                'status' => $target,
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('order.status_changed', $locked, ['status' => $current->value], ['status' => $target->value]);

            return $locked->fresh();
        });
    }

    /**
     * 订单明细生成待办理案件（幂等：已生成的明细跳过）
     *
     * @return array{generated_count: int, skipped_count: int, cases: \Illuminate\Database\Eloquent\Collection<int, IpCase>}
     */
    public function generateCases(Order $order, User $actor): array
    {
        return DB::transaction(function () use ($order, $actor) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $locked->load(['items', 'customer:id,name']);

            $status = $locked->status instanceof OrderStatus
                ? $locked->status
                : OrderStatus::from((string) $locked->status);

            if ($status === OrderStatus::Cancelled) {
                throw new BusinessException('ORDER_CANCELLED', '已取消的订单不能生成案件');
            }

            $tenantId = (int) $locked->tenant_id;
            $generated = 0;
            $skipped = 0;
            $cases = collect();
            $generatedCaseNos = [];

            foreach ($locked->items as $item) {
                $existing = IpCase::withTrashed()
                    ->where('order_item_id', $item->id)
                    ->first();

                if ($existing) {
                    $skipped++;
                    $cases->push($existing);
                    continue;
                }

                $category = $item->service_category instanceof ServiceCategory
                    ? $item->service_category
                    : ServiceCategory::from((string) $item->service_category);

                $customerName = $locked->customer?->name ?? '客户';
                $caseName = mb_substr("{$customerName}-{$item->item_name}", 0, 200);

                $case = IpCase::query()->create([
                    'tenant_id' => $tenantId,
                    'case_no' => $this->numberSequence->next($tenantId, 'ip_case', 'AJ'),
                    'case_type' => $category,
                    'customer_id' => $locked->customer_id,
                    'order_id' => $locked->id,
                    'order_item_id' => $item->id,
                    'case_name' => $caseName,
                    'status' => IpCaseStatus::Draft,
                    'owner_user_id' => $locked->owner_user_id,
                    'department_id' => $locked->department_id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                $generated++;
                $generatedCaseNos[] = $case->case_no;
                $cases->push($case);
            }

            AuditLogger::log('order.cases_generated', $locked, null, [
                'generated_count' => $generated,
                'skipped_count' => $skipped,
                'case_nos' => $generatedCaseNos,
            ]);

            return [
                'generated_count' => $generated,
                'skipped_count' => $skipped,
                'cases' => $cases,
            ];
        });
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: float}
     */
    private function itemsFromContract(Contract $contract): array
    {
        $itemRows = [];
        $total = 0.0;

        foreach ($contract->items as $item) {
            $quantity = round((float) $item->quantity, 2);
            $unitPrice = round((float) $item->unit_price, 2);
            $amount = round($quantity * $unitPrice, 2);
            $total = round($total + $amount, 2);

            $category = $item->serviceItem?->category;
            $categoryValue = $category instanceof ServiceCategory
                ? $category->value
                : ($category ? (string) $category : ServiceCategory::Other->value);

            $itemRows[] = [
                'service_item_id' => $item->service_item_id,
                'item_name' => $item->item_name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'amount' => $amount,
                'service_category' => $categoryValue,
                'delivery_note' => $item->description,
            ];
        }

        return [$itemRows, $total];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<int, array<string, mixed>>, 1: float}
     */
    private function calculate(array $data): array
    {
        $itemRows = [];
        $total = 0.0;

        foreach ($data['items'] as $item) {
            $quantity = round((float) $item['quantity'], 2);
            $unitPrice = round((float) $item['unit_price'], 2);
            $amount = round($quantity * $unitPrice, 2);
            $total = round($total + $amount, 2);

            $itemRows[] = [
                'service_item_id' => $item['service_item_id'] ?? null,
                'item_name' => $item['item_name'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'amount' => $amount,
                'service_category' => $item['service_category'] ?? ServiceCategory::Other->value,
                'delivery_note' => $item['delivery_note'] ?? null,
            ];
        }

        return [$itemRows, $total];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: int, 1: int|null}
     */
    private function resolveOwner(array $data, User $actor): array
    {
        $ownerId = ! empty($data['owner_user_id']) ? (int) $data['owner_user_id'] : (int) $actor->id;
        $owner = User::query()->find($ownerId);
        $departmentId = ! empty($data['department_id'])
            ? (int) $data['department_id']
            : $owner?->department_id;

        return [$ownerId, $departmentId];
    }

    /**
     * @param  array<int, array<string, mixed>>  $itemRows
     */
    private function insertItems(Order $order, array $itemRows): void
    {
        foreach ($itemRows as $row) {
            OrderItem::query()->create([
                ...$row,
                'tenant_id' => $order->tenant_id,
                'order_id' => $order->id,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Order $order): array
    {
        $status = $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status;

        return [
            'order_no' => $order->order_no,
            'customer_id' => $order->customer_id,
            'contract_id' => $order->contract_id,
            'order_date' => $order->order_date?->format('Y-m-d'),
            'total_amount' => (string) $order->total_amount,
            'status' => $status,
            'items_count' => $order->relationLoaded('items') ? $order->items->count() : $order->items()->count(),
        ];
    }
}

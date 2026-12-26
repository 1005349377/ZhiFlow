<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Enums\IpCaseStatus;
use App\Enums\LeadStatus;
use App\Enums\OpportunityStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ServiceCategory;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Department;
use App\Models\IpCase;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * 经营统计与数据导出（全部查询强制租户与数据范围过滤）
 */
class ReportService
{
    public const EXPORT_TYPES = [
        'customers', 'leads', 'opportunities', 'contracts',
        'orders', 'payments', 'refunds', 'ip_cases',
    ];

    /**
     * @param  array{date_from?: string|null, date_to?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function summary(User $user, array $filters): array
    {
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;

        return [
            'range' => ['date_from' => $from, 'date_to' => $to],
            'customers' => $this->customerStats($user, $from, $to),
            'leads' => $this->leadStats($user, $from, $to),
            'opportunities' => $this->opportunityStats($user, $from, $to),
            'contracts' => $this->contractStats($user, $from, $to),
            'orders' => $this->orderStats($user, $from, $to),
            'finance' => $this->financeStats($user, $from, $to),
            'cases' => $this->caseStats($user, $from, $to),
            'performance' => $this->performanceStats($user, $from, $to),
        ];
    }

    /**
     * @param  array{date_from?: string|null, date_to?: string|null, status?: string|null, payment_method?: string|null, case_type?: string|null}  $filters
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    public function export(User $user, string $type, array $filters): array
    {
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;
        $status = $filters['status'] ?? null;

        [$headers, $rows] = match ($type) {
            'customers' => $this->exportCustomers($user, $from, $to, $status),
            'leads' => $this->exportLeads($user, $from, $to, $status),
            'opportunities' => $this->exportOpportunities($user, $from, $to, $status),
            'contracts' => $this->exportContracts($user, $from, $to, $status),
            'orders' => $this->exportOrders($user, $from, $to, $status),
            'payments' => $this->exportPayments($user, $from, $to, $status, $filters['payment_method'] ?? null),
            'refunds' => $this->exportRefunds($user, $from, $to, $status),
            'ip_cases' => $this->exportIpCases($user, $from, $to, $status, $filters['case_type'] ?? null),
            default => [[], []],
        };

        return [
            'filename' => sprintf('zhiflow-%s-%s.csv', $type, now()->format('Ymd-His')),
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function customerStats(User $user, ?string $from, ?string $to): array
    {
        $base = Customer::query()->visibleTo($user);
        $total = (clone $base)->count();

        $filtered = $this->applyDateRange(clone $base, 'created_at', $from, $to);
        $newCount = (clone $filtered)->count();

        $months = $this->resolveMonths($from, $to);
        $start = Carbon::createFromFormat('Y-m', $months[0])->startOfMonth();
        $end = Carbon::createFromFormat('Y-m', $months[count($months) - 1])->endOfMonth();

        $dates = Customer::query()
            ->visibleTo($user)
            ->whereBetween('created_at', [$start, $end])
            ->pluck('created_at');

        return [
            'total' => $total,
            'new_count' => $newCount,
            'trend' => $this->monthTrend($months, $dates),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leadStats(User $user, ?string $from, ?string $to): array
    {
        $query = $this->applyDateRange(Lead::query()->visibleToWithCreator($user), 'created_at', $from, $to);

        $total = (clone $query)->count();
        $converted = (clone $query)->where('status', LeadStatus::Converted->value)->count();

        return [
            'total' => $total,
            'converted' => $converted,
            'conversion_rate' => $total > 0 ? round($converted / $total * 100, 1) : 0.0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opportunityStats(User $user, ?string $from, ?string $to): array
    {
        $query = $this->applyDateRange(Opportunity::query()->visibleTo($user), 'created_at', $from, $to);

        $count = (clone $query)->count();
        $totalAmount = (float) (clone $query)->sum('amount');
        $wonQuery = (clone $query)->where('status', OpportunityStatus::Won->value);
        $wonCount = (clone $wonQuery)->count();
        $wonAmount = (float) (clone $wonQuery)->sum('amount');

        $stageNames = OpportunityStage::query()->pluck('name', 'code');
        $stageRows = (clone $query)
            ->selectRaw('stage, count(*) as aggregate_count, sum(amount) as aggregate_amount')
            ->groupBy('stage')
            ->orderBy('stage')
            ->get();

        $stages = $stageRows->map(fn ($row) => [
            'stage' => (string) $row->stage,
            'stage_name' => (string) ($stageNames[$row->stage] ?? $row->stage),
            'count' => (int) $row->aggregate_count,
            'amount' => $this->money($row->aggregate_amount),
        ])->values()->all();

        return [
            'count' => $count,
            'total_amount' => $this->money($totalAmount),
            'won_count' => $wonCount,
            'won_amount' => $this->money($wonAmount),
            'stages' => $stages,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contractStats(User $user, ?string $from, ?string $to): array
    {
        $query = $this->applyDateRange(Contract::query()->visibleTo($user), 'sign_date', $from, $to);

        $count = (clone $query)->count();
        $totalAmount = (float) (clone $query)->sum('total_amount');

        $signedQuery = (clone $query)->where('status', ContractStatus::Signed->value);
        $signedCount = (clone $signedQuery)->count();
        $signedAmount = (float) (clone $signedQuery)->sum('total_amount');

        return [
            'count' => $count,
            'total_amount' => $this->money($totalAmount),
            'signed_count' => $signedCount,
            'signed_amount' => $this->money($signedAmount),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderStats(User $user, ?string $from, ?string $to): array
    {
        $query = $this->applyDateRange(Order::query()->visibleTo($user), 'order_date', $from, $to);

        $count = (clone $query)->count();
        $totalAmount = (float) (clone $query)->sum('total_amount');
        $receivedAmount = (float) (clone $query)->sum('received_amount');

        $statusRows = (clone $query)
            ->selectRaw('status, count(*) as aggregate_count, sum(total_amount) as aggregate_amount')
            ->groupBy('status')
            ->get();

        $statuses = $statusRows->map(function ($row) {
            $rawStatus = (string) $row->getRawOriginal('status');
            $status = OrderStatus::tryFrom($rawStatus);

            return [
                'status' => $rawStatus,
                'status_label' => $status?->label() ?? $rawStatus,
                'count' => (int) $row->aggregate_count,
                'amount' => $this->money($row->aggregate_amount),
            ];
        })->values()->all();

        return [
            'count' => $count,
            'total_amount' => $this->money($totalAmount),
            'received_amount' => $this->money($receivedAmount),
            'outstanding_amount' => $this->money(max($totalAmount - $receivedAmount, 0)),
            'statuses' => $statuses,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function financeStats(User $user, ?string $from, ?string $to): array
    {
        $paymentQuery = $this->applyDateRange(
            Payment::query()->visibleTo($user)->where('status', PaymentStatus::Confirmed->value),
            'paid_at',
            $from,
            $to
        );
        $paymentCount = (clone $paymentQuery)->count();
        $paymentTotal = (float) (clone $paymentQuery)->sum('amount');

        $voidedCount = $this->applyDateRange(
            Payment::query()->visibleTo($user)->where('status', PaymentStatus::Voided->value),
            'paid_at',
            $from,
            $to
        )->count();

        $refundBase = $this->applyDateRange(Refund::query()->visibleTo($user), 'created_at', $from, $to);
        $refundTotal = (float) (clone $refundBase)->where('status', '!=', RefundStatus::Rejected->value)->sum('amount');
        $refundPaidTotal = (float) (clone $refundBase)->where('status', RefundStatus::Paid->value)->sum('amount');
        $pendingQuery = (clone $refundBase)->where('status', RefundStatus::Pending->value);
        $pendingCount = (clone $pendingQuery)->count();
        $pendingAmount = (float) (clone $pendingQuery)->sum('amount');

        $months = $this->resolveMonths($from, $to);
        $start = Carbon::createFromFormat('Y-m', $months[0])->startOfMonth();
        $end = Carbon::createFromFormat('Y-m', $months[count($months) - 1])->endOfMonth();

        $payments = Payment::query()
            ->visibleTo($user)
            ->where('status', PaymentStatus::Confirmed->value)
            ->whereBetween('paid_at', [$start, $end])
            ->get(['paid_at', 'amount']);

        $paidRefunds = Refund::query()
            ->visibleTo($user)
            ->where('status', RefundStatus::Paid->value)
            ->whereBetween('refunded_at', [$start, $end])
            ->get(['refunded_at', 'amount']);

        $paymentByMonth = array_fill_keys($months, 0.0);
        foreach ($payments as $payment) {
            if ($payment->paid_at) {
                $key = $payment->paid_at->format('Y-m');
                if (array_key_exists($key, $paymentByMonth)) {
                    $paymentByMonth[$key] += (float) $payment->amount;
                }
            }
        }

        $refundByMonth = array_fill_keys($months, 0.0);
        foreach ($paidRefunds as $refund) {
            if ($refund->refunded_at) {
                $key = $refund->refunded_at->format('Y-m');
                if (array_key_exists($key, $refundByMonth)) {
                    $refundByMonth[$key] += (float) $refund->amount;
                }
            }
        }

        $monthly = [];
        foreach ($months as $month) {
            $monthly[] = [
                'month' => $month,
                'payment_amount' => $this->money($paymentByMonth[$month]),
                'refund_amount' => $this->money($refundByMonth[$month]),
            ];
        }

        return [
            'payment_count' => $paymentCount,
            'payment_total' => $this->money($paymentTotal),
            'voided_count' => $voidedCount,
            'refund_total' => $this->money($refundTotal),
            'refund_paid_total' => $this->money($refundPaidTotal),
            'refund_pending_count' => $pendingCount,
            'refund_pending_amount' => $this->money($pendingAmount),
            'net_received' => $this->money($paymentTotal - $refundPaidTotal),
            'monthly' => $monthly,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function caseStats(User $user, ?string $from, ?string $to): array
    {
        $query = $this->applyDateRange(IpCase::query()->visibleTo($user), 'created_at', $from, $to);

        $total = (clone $query)->count();

        $typeRows = (clone $query)
            ->selectRaw('case_type, count(*) as aggregate_count')
            ->groupBy('case_type')
            ->get();

        $byType = $typeRows->map(function ($row) {
            $rawType = (string) $row->getRawOriginal('case_type');
            $type = ServiceCategory::tryFrom($rawType);

            return [
                'case_type' => $rawType,
                'case_type_label' => $type?->label() ?? $rawType,
                'count' => (int) $row->aggregate_count,
            ];
        })->values()->all();

        $statusRows = (clone $query)
            ->selectRaw('status, count(*) as aggregate_count')
            ->groupBy('status')
            ->get();

        $byStatus = $statusRows->map(function ($row) {
            $rawStatus = (string) $row->getRawOriginal('status');
            $status = IpCaseStatus::tryFrom($rawStatus);

            return [
                'status' => $rawStatus,
                'status_label' => $status?->label() ?? $rawStatus,
                'count' => (int) $row->aggregate_count,
            ];
        })->values()->all();

        return [
            'total' => $total,
            'by_type' => $byType,
            'by_status' => $byStatus,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function performanceStats(User $user, ?string $from, ?string $to): array
    {
        $contractRows = $this->applyDateRange(Contract::query()->visibleTo($user), 'sign_date', $from, $to)
            ->selectRaw('owner_user_id, count(*) as aggregate_count, sum(total_amount) as aggregate_amount')
            ->groupBy('owner_user_id')
            ->get();

        $orderRows = $this->applyDateRange(Order::query()->visibleTo($user), 'order_date', $from, $to)
            ->selectRaw('owner_user_id, count(*) as aggregate_count, sum(total_amount) as aggregate_amount, sum(received_amount) as aggregate_received')
            ->groupBy('owner_user_id')
            ->get();

        $ownerIds = $contractRows->pluck('owner_user_id')
            ->merge($orderRows->pluck('owner_user_id'))
            ->filter()
            ->unique()
            ->values();

        $users = User::query()
            ->whereIn('id', $ownerIds)
            ->get(['id', 'name', 'department_id'])
            ->keyBy('id');

        $departmentNames = Department::query()
            ->whereIn('id', $users->pluck('department_id')->filter()->unique()->values())
            ->pluck('name', 'id');

        $owners = [];
        foreach ($ownerIds as $ownerId) {
            $contractRow = $contractRows->firstWhere('owner_user_id', $ownerId);
            $orderRow = $orderRows->firstWhere('owner_user_id', $ownerId);
            $owner = $users->get($ownerId);

            $owners[] = [
                'owner_user_id' => (int) $ownerId,
                'owner_name' => $owner?->name ?? '未知员工',
                'department_name' => $owner && $owner->department_id
                    ? ($departmentNames[$owner->department_id] ?? null)
                    : null,
                'contracts_count' => (int) ($contractRow->aggregate_count ?? 0),
                'contract_amount' => $this->money($contractRow->aggregate_amount ?? 0),
                'orders_count' => (int) ($orderRow->aggregate_count ?? 0),
                'order_amount' => $this->money($orderRow->aggregate_amount ?? 0),
                'received_amount' => $this->money($orderRow->aggregate_received ?? 0),
            ];
        }

        usort($owners, function (array $a, array $b) {
            $sumA = (float) $a['contract_amount'] + (float) $a['order_amount'];
            $sumB = (float) $b['contract_amount'] + (float) $b['order_amount'];

            return $sumB <=> $sumA;
        });

        $contractDeptRows = $this->applyDateRange(Contract::query()->visibleTo($user), 'sign_date', $from, $to)
            ->selectRaw('department_id, count(*) as aggregate_count, sum(total_amount) as aggregate_amount')
            ->groupBy('department_id')
            ->get();

        $orderDeptRows = $this->applyDateRange(Order::query()->visibleTo($user), 'order_date', $from, $to)
            ->selectRaw('department_id, count(*) as aggregate_count, sum(total_amount) as aggregate_amount, sum(received_amount) as aggregate_received')
            ->groupBy('department_id')
            ->get();

        $deptIds = $contractDeptRows->pluck('department_id')
            ->merge($orderDeptRows->pluck('department_id'))
            ->filter()
            ->unique()
            ->values();

        $deptNames = Department::query()->whereIn('id', $deptIds)->pluck('name', 'id');

        $departments = [];
        foreach ($deptIds as $deptId) {
            $contractRow = $contractDeptRows->firstWhere('department_id', $deptId);
            $orderRow = $orderDeptRows->firstWhere('department_id', $deptId);

            $departments[] = [
                'department_id' => (int) $deptId,
                'department_name' => $deptNames[$deptId] ?? '未知部门',
                'contracts_count' => (int) ($contractRow->aggregate_count ?? 0),
                'contract_amount' => $this->money($contractRow->aggregate_amount ?? 0),
                'orders_count' => (int) ($orderRow->aggregate_count ?? 0),
                'order_amount' => $this->money($orderRow->aggregate_amount ?? 0),
                'received_amount' => $this->money($orderRow->aggregate_received ?? 0),
            ];
        }

        usort($departments, function (array $a, array $b) {
            $sumA = (float) $a['contract_amount'] + (float) $a['order_amount'];
            $sumB = (float) $b['contract_amount'] + (float) $b['order_amount'];

            return $sumB <=> $sumA;
        });

        return [
            'by_owner' => $owners,
            'by_department' => $departments,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportCustomers(User $user, ?string $from, ?string $to, ?string $status): array
    {
        $query = $this->applyDateRange(Customer::query()->visibleTo($user), 'created_at', $from, $to)
            ->with(['owner:id,name', 'department:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }

        $rows = $query->get()->map(fn (Customer $customer) => [
            $customer->customer_no,
            $customer->name,
            $customer->customer_type instanceof \App\Enums\CustomerType
                ? $customer->customer_type->label()
                : (string) $customer->customer_type,
            $customer->source,
            $customer->level,
            $customer->owner?->name,
            $customer->department?->name,
            $customer->status instanceof \App\Enums\CustomerStatus
                ? $customer->status->label()
                : (string) $customer->status,
            $customer->created_at?->format('Y-m-d H:i:s'),
        ])->all();

        return [
            ['客户编号', '客户名称', '客户类型', '来源', '等级', '负责人', '所属部门', '状态', '创建时间'],
            $rows,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportLeads(User $user, ?string $from, ?string $to, ?string $status): array
    {
        $query = $this->applyDateRange(Lead::query()->visibleToWithCreator($user), 'created_at', $from, $to)
            ->with(['owner:id,name', 'department:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }

        $rows = $query->get()->map(fn (Lead $lead) => [
            $lead->lead_no,
            $lead->company_name,
            $lead->source,
            $lead->status instanceof LeadStatus ? $lead->status->label() : (string) $lead->status,
            $lead->owner?->name,
            $lead->department?->name,
            $lead->created_at?->format('Y-m-d H:i:s'),
        ])->all();

        return [
            ['线索编号', '企业/客户名称', '来源', '状态', '负责人', '所属部门', '创建时间'],
            $rows,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportOpportunities(User $user, ?string $from, ?string $to, ?string $status): array
    {
        $query = $this->applyDateRange(Opportunity::query()->visibleTo($user), 'created_at', $from, $to)
            ->with(['customer:id,name', 'owner:id,name', 'department:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }

        $stageNames = OpportunityStage::query()->pluck('name', 'code');

        $rows = $query->get()->map(fn (Opportunity $opportunity) => [
            $opportunity->opportunity_no,
            $opportunity->name,
            $opportunity->customer?->name,
            (string) ($stageNames[$opportunity->stage] ?? $opportunity->stage),
            $opportunity->status instanceof OpportunityStatus
                ? $opportunity->status->label()
                : (string) $opportunity->status,
            (string) $opportunity->amount,
            $opportunity->probability,
            $opportunity->owner?->name,
            $opportunity->department?->name,
            $opportunity->expected_close_date?->format('Y-m-d'),
            $opportunity->created_at?->format('Y-m-d H:i:s'),
        ])->all();

        return [
            ['商机编号', '商机名称', '客户', '阶段', '状态', '金额', '成交概率(%)', '负责人', '所属部门', '预计成交日期', '创建时间'],
            $rows,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportContracts(User $user, ?string $from, ?string $to, ?string $status): array
    {
        $query = $this->applyDateRange(Contract::query()->visibleTo($user), 'sign_date', $from, $to)
            ->with(['customer:id,name', 'owner:id,name', 'department:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }

        $rows = $query->get()->map(fn (Contract $contract) => [
            $contract->contract_no,
            $contract->name,
            $contract->customer?->name,
            (string) $contract->total_amount,
            $contract->status instanceof ContractStatus ? $contract->status->label() : (string) $contract->status,
            $contract->owner?->name,
            $contract->department?->name,
            $contract->sign_date?->format('Y-m-d'),
            $contract->created_at?->format('Y-m-d H:i:s'),
        ])->all();

        return [
            ['合同编号', '合同名称', '客户', '合同金额', '状态', '负责人', '所属部门', '签约日期', '创建时间'],
            $rows,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportOrders(User $user, ?string $from, ?string $to, ?string $status): array
    {
        $query = $this->applyDateRange(Order::query()->visibleTo($user), 'order_date', $from, $to)
            ->with(['customer:id,name', 'contract:id,contract_no', 'owner:id,name', 'department:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }

        $rows = $query->get()->map(fn (Order $order) => [
            $order->order_no,
            $order->customer?->name,
            $order->contract?->contract_no,
            (string) $order->total_amount,
            (string) $order->received_amount,
            $order->status instanceof OrderStatus ? $order->status->label() : (string) $order->status,
            $order->owner?->name,
            $order->department?->name,
            $order->order_date?->format('Y-m-d'),
            $order->created_at?->format('Y-m-d H:i:s'),
        ])->all();

        return [
            ['订单编号', '客户', '来源合同', '订单金额', '已收金额', '状态', '负责人', '所属部门', '订单日期', '创建时间'],
            $rows,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportPayments(User $user, ?string $from, ?string $to, ?string $status, ?string $method): array
    {
        $query = $this->applyDateRange(Payment::query()->visibleTo($user), 'paid_at', $from, $to)
            ->with(['customer:id,name', 'order:id,order_no', 'receiver:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }
        if ($method) {
            $query->where('payment_method', $method);
        }

        $rows = $query->get()->map(function (Payment $payment) {
            $status = $payment->status instanceof PaymentStatus
                ? $payment->status
                : PaymentStatus::from((string) $payment->status);
            $method = $payment->payment_method instanceof \App\Enums\PaymentMethod
                ? $payment->payment_method
                : \App\Enums\PaymentMethod::from((string) $payment->payment_method);

            return [
                $payment->payment_no,
                $payment->customer?->name,
                $payment->order?->order_no,
                (string) $payment->amount,
                $method->label(),
                $status->label(),
                $payment->paid_at?->format('Y-m-d H:i:s'),
                $payment->receiver?->name,
                $payment->reference_no,
                $payment->remark,
            ];
        })->all();

        return [
            ['收款编号', '客户', '关联订单', '收款金额', '收款方式', '状态', '收款时间', '经办人', '外部流水号', '备注'],
            $rows,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportRefunds(User $user, ?string $from, ?string $to, ?string $status): array
    {
        $query = $this->applyDateRange(Refund::query()->visibleTo($user), 'created_at', $from, $to)
            ->with(['payment:id,payment_no,customer_id', 'payment.customer:id,name', 'order:id,order_no', 'requester:id,name', 'approver:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }

        $rows = $query->get()->map(fn (Refund $refund) => [
            $refund->refund_no,
            $refund->payment?->payment_no,
            $refund->payment?->customer?->name,
            $refund->order?->order_no,
            (string) $refund->amount,
            $refund->status instanceof RefundStatus ? $refund->status->label() : (string) $refund->status,
            $refund->requester?->name,
            $refund->approver?->name,
            $refund->reason,
            $refund->created_at?->format('Y-m-d H:i:s'),
            $refund->refunded_at?->format('Y-m-d H:i:s'),
        ])->all();

        return [
            ['退款编号', '原收款编号', '客户', '关联订单', '退款金额', '状态', '申请人', '审批人', '退款原因', '申请时间', '退款完成时间'],
            $rows,
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportIpCases(User $user, ?string $from, ?string $to, ?string $status, ?string $caseType): array
    {
        $query = $this->applyDateRange(IpCase::query()->visibleTo($user), 'created_at', $from, $to)
            ->with(['customer:id,name', 'handler:id,name', 'owner:id,name'])
            ->orderByDesc('id')
            ->limit(5000);

        if ($status) {
            $query->where('status', $status);
        }
        if ($caseType) {
            $query->where('case_type', $caseType);
        }

        $rows = $query->get()->map(function (IpCase $case) {
            $type = $case->case_type instanceof ServiceCategory
                ? $case->case_type
                : ServiceCategory::from((string) $case->case_type);
            $status = $case->status instanceof IpCaseStatus
                ? $case->status
                : IpCaseStatus::from((string) $case->status);

            return [
                $case->case_no,
                $case->case_name,
                $type->label(),
                $case->customer?->name,
                $status->label(),
                $case->applicant_name,
                $case->application_no,
                $case->handler?->name,
                $case->owner?->name,
                $case->filing_date?->format('Y-m-d'),
                $case->next_deadline_at?->format('Y-m-d H:i'),
                $case->created_at?->format('Y-m-d H:i:s'),
            ];
        })->all();

        return [
            ['案件编号', '案件名称', '类型', '客户', '状态', '申请主体', '申请号', '经办人', '负责人', '申请日期', '下一期限', '创建时间'],
            $rows,
        ];
    }

    /**
     * @return list<string>
     */
    private function resolveMonths(?string $from, ?string $to): array
    {
        $end = $to ? Carbon::parse($to)->startOfMonth() : Carbon::now()->startOfMonth();
        $start = $from ? Carbon::parse($from)->startOfMonth() : $end->copy()->subMonths(5);

        if ($start->gt($end)) {
            $start = $end->copy();
        }

        if ($start->diffInMonths($end) > 11) {
            $start = $end->copy()->subMonths(11);
        }

        $months = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $months[] = $cursor->format('Y-m');
            $cursor->addMonth();
        }

        return $months;
    }

    /**
     * @param  list<string>  $months
     * @param  iterable<int, mixed>  $dates
     * @return list<array{month: string, count: int}>
     */
    private function monthTrend(array $months, iterable $dates): array
    {
        $counts = array_fill_keys($months, 0);
        foreach ($dates as $date) {
            if (! $date) {
                continue;
            }
            $key = Carbon::parse($date)->format('Y-m');
            if (array_key_exists($key, $counts)) {
                $counts[$key]++;
            }
        }

        return array_map(
            fn (string $month) => ['month' => $month, 'count' => $counts[$month]],
            $months
        );
    }

    private function applyDateRange(Builder $query, string $column, ?string $from, ?string $to): Builder
    {
        if ($from) {
            $query->whereDate($column, '>=', $from);
        }
        if ($to) {
            $query->whereDate($column, '<=', $to);
        }

        return $query;
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}

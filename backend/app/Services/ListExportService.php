<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\FollowUpType;
use App\Enums\IpCaseStatus;
use App\Enums\LeadStatus;
use App\Enums\OpportunityStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Enums\RefundStatus;
use App\Enums\ServiceCategory;
use App\Exceptions\BusinessException;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\FollowUp;
use App\Models\IpCase;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\ServiceItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * 业务列表 CSV 导出：复用列表筛选条件，严格执行租户与数据范围
 */
class ListExportService
{
    public const MAX_ROWS = 10000;

    /**
     * 可导入导出模块配置：export 为导出权限，import 为导入权限（null 表示仅支持导出）
     *
     * @var array<string, array{label: string, export: string, import: string|null, audit: string}>
     */
    public const MODULES = [
        'customers' => ['label' => '客户', 'export' => 'customers.export', 'import' => 'customers.import', 'audit' => 'customer'],
        'contacts' => ['label' => '联系人', 'export' => 'contacts.export', 'import' => 'contacts.import', 'audit' => 'contact'],
        'customer-tags' => ['label' => '客户标签', 'export' => 'customer-tags.export', 'import' => 'customer-tags.import', 'audit' => 'customer_tag'],
        'leads' => ['label' => '线索', 'export' => 'leads.export', 'import' => 'leads.import', 'audit' => 'lead'],
        'follow-ups' => ['label' => '跟进记录', 'export' => 'follow-ups.export', 'import' => 'follow-ups.import', 'audit' => 'follow_up'],
        'opportunities' => ['label' => '商机', 'export' => 'opportunities.export', 'import' => 'opportunities.import', 'audit' => 'opportunity'],
        'opportunity-stages' => ['label' => '商机阶段', 'export' => 'opportunity-stages.export', 'import' => 'opportunity-stages.import', 'audit' => 'opportunity_stage'],
        'quotes' => ['label' => '报价', 'export' => 'quotes.export', 'import' => null, 'audit' => 'quote'],
        'service-items' => ['label' => '服务项目', 'export' => 'service-items.export', 'import' => 'service-items.import', 'audit' => 'service_item'],
        'contracts' => ['label' => '合同', 'export' => 'contracts.export', 'import' => null, 'audit' => 'contract'],
        'orders' => ['label' => '订单', 'export' => 'orders.export', 'import' => null, 'audit' => 'order'],
        'ip-cases' => ['label' => '案件', 'export' => 'ip-cases.export', 'import' => null, 'audit' => 'ip_case'],
        'payments' => ['label' => '收款记录', 'export' => 'payments.export', 'import' => null, 'audit' => 'payment'],
        'refunds' => ['label' => '退款记录', 'export' => 'refunds.export', 'import' => null, 'audit' => 'refund'],
    ];

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    public function export(string $module, Request $request, User $user): array
    {
        if (! isset(self::MODULES[$module])) {
            abort(404);
        }

        return match ($module) {
            'customers' => $this->customers($request, $user),
            'contacts' => $this->contacts($request, $user),
            'customer-tags' => $this->customerTags($request, $user),
            'leads' => $this->leads($request, $user),
            'follow-ups' => $this->followUps($request, $user),
            'opportunities' => $this->opportunities($request, $user),
            'opportunity-stages' => $this->opportunityStages($request, $user),
            'quotes' => $this->quotes($request, $user),
            'service-items' => $this->serviceItems($request, $user),
            'contracts' => $this->contracts($request, $user),
            'orders' => $this->orders($request, $user),
            'ip-cases' => $this->ipCases($request, $user),
            'payments' => $this->payments($request, $user),
            'refunds' => $this->refunds($request, $user),
        };
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function customers(Request $request, User $user): array
    {
        $query = Customer::query()
            ->with(['owner:id,name', 'department:id,name', 'tags:id,name'])
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('customer_no', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%")
                    ->orWhereHas('contacts', function ($contactQuery) use ($keyword) {
                        $contactQuery->where('name', 'like', "%{$keyword}%")
                            ->orWhere('phone', 'like', "%{$keyword}%");
                    });
            });
        }

        foreach (['customer_type', 'source', 'level', 'status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'name', 'customer_no']);

        $rows = $this->fetchRows($query);
        $headers = ['客户编号', '客户名称', '客户类型', '客户来源', '客户等级', '行业', '统一社会信用代码', '电话', '邮箱', '省', '市', '区', '地址', '负责人', '部门', '状态', '标签', '备注', '创建时间', '更新时间'];

        return $this->result('customers', $headers, $rows->map(fn (Customer $customer) => [
            $customer->customer_no,
            $customer->name,
            $this->label($customer->customer_type, CustomerType::class),
            $customer->source,
            $customer->level,
            $customer->industry,
            $customer->credit_code,
            $customer->phone,
            $customer->email,
            $customer->province,
            $customer->city,
            $customer->district,
            $customer->address,
            $customer->owner?->name,
            $customer->department?->name,
            $this->label($customer->status, CustomerStatus::class),
            $customer->tags->pluck('name')->implode('|'),
            $customer->remark,
            $this->datetime($customer->created_at),
            $this->datetime($customer->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function contacts(Request $request, User $user): array
    {
        $visibleCustomerIds = Customer::query()->visibleTo($user)->pluck('id');

        $query = Contact::query()
            ->with('customer:id,name,customer_no')
            ->whereIn('customer_id', $visibleCustomerIds);

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->query('customer_id'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%");
            });
        }

        $query->orderByDesc('id');
        $rows = $this->fetchRows($query);
        $headers = ['客户编号', '客户名称', '联系人姓名', '职位', '电话', '邮箱', '微信', '是否主要联系人', '备注', '创建时间', '更新时间'];

        return $this->result('contacts', $headers, $rows->map(fn (Contact $contact) => [
            $contact->customer?->customer_no,
            $contact->customer?->name,
            $contact->name,
            $contact->position,
            $contact->phone,
            $contact->email,
            $contact->wechat,
            $contact->is_primary ? '是' : '否',
            $contact->remark,
            $this->datetime($contact->created_at),
            $this->datetime($contact->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function customerTags(Request $request, User $user): array
    {
        $query = CustomerTag::query()->withCount('customers');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where('name', 'like', "%{$keyword}%");
        }

        $query->orderBy('sort')->orderBy('id');
        $rows = $this->fetchRows($query);
        $headers = ['标签名称', '颜色', '排序', '状态', '关联客户数', '创建时间', '更新时间'];
        $colors = [
            'primary' => '主题蓝',
            'info' => '天蓝',
            'success' => '绿色',
            'warning' => '橙色',
            'danger' => '红色',
            'neutral' => '灰色',
        ];

        return $this->result('customer-tags', $headers, $rows->map(fn (CustomerTag $tag) => [
            $tag->name,
            $colors[$tag->color] ?? $tag->color,
            (int) $tag->sort,
            $tag->status === 'active' ? '启用' : '停用',
            (int) $tag->customers_count,
            $this->datetime($tag->created_at),
            $this->datetime($tag->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function leads(Request $request, User $user): array
    {
        $query = Lead::query()
            ->with(['owner:id,name', 'department:id,name', 'customer:id,name,customer_no'])
            ->visibleToWithCreator($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('company_name', 'like', "%{$keyword}%")
                    ->orWhere('contact_name', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%")
                    ->orWhere('lead_no', 'like', "%{$keyword}%");
            });
        }

        foreach (['status', 'source'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'company_name', 'lead_no']);

        $rows = $this->fetchRows($query);
        $headers = ['线索编号', '线索名称/公司', '联系人', '电话', '邮箱', '来源', '需求', '状态', '负责人', '部门', '关联客户', '创建时间', '更新时间'];

        return $this->result('leads', $headers, $rows->map(fn (Lead $lead) => [
            $lead->lead_no,
            $lead->company_name,
            $lead->contact_name,
            $lead->phone,
            $lead->email,
            $lead->source,
            $lead->demand,
            $this->label($lead->status, LeadStatus::class),
            $lead->owner?->name,
            $lead->department?->name,
            $lead->customer?->name,
            $this->datetime($lead->created_at),
            $this->datetime($lead->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function followUps(Request $request, User $user): array
    {
        $query = FollowUp::query()
            ->with(['user:id,name', 'customer:id,name,customer_no', 'lead:id,lead_no,company_name', 'opportunity:id,opportunity_no,name', 'contact:id,name'])
            ->visibleTo($user);

        foreach (['customer_id', 'lead_id', 'opportunity_id', 'user_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('content', 'like', "%{$keyword}%")
                    ->orWhere('result', 'like', "%{$keyword}%");
            });
        }

        $query->orderByDesc('created_at')->orderByDesc('id');
        $rows = $this->fetchRows($query);
        $headers = ['跟进时间', '跟进人', '客户', '线索', '商机', '联系人', '跟进方式', '跟进内容', '下次跟进时间', '跟进结果', '创建时间'];

        return $this->result('follow-ups', $headers, $rows->map(fn (FollowUp $followUp) => [
            $this->datetime($followUp->created_at),
            $followUp->user?->name,
            $followUp->customer?->name,
            $followUp->lead?->company_name,
            $followUp->opportunity?->name,
            $followUp->contact?->name,
            $this->label($followUp->type, FollowUpType::class),
            $followUp->content,
            $this->datetime($followUp->next_follow_at),
            $followUp->result,
            $this->datetime($followUp->created_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function opportunities(Request $request, User $user): array
    {
        $query = Opportunity::query()
            ->with([
                'customer:id,name,customer_no',
                'contact:id,name',
                'owner:id,name',
                'department:id,name',
                'stageConfig:id,code,name,is_won,is_lost',
            ])
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('opportunity_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        foreach (['stage', 'status', 'service_type'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['customer_id', 'owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'expected_close_date', $request, 'expected_close_from', 'expected_close_to');
        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'amount', 'expected_close_date', 'probability']);

        $rows = $this->fetchRows($query);
        $headers = ['商机编号', '商机名称', '客户编号', '客户名称', '联系人', '服务类型', '预计金额', '赢单概率', '阶段编码', '阶段名称', '状态', '预计成交日期', '负责人', '部门', '输单原因', '备注', '创建时间', '更新时间'];

        return $this->result('opportunities', $headers, $rows->map(fn (Opportunity $opportunity) => [
            $opportunity->opportunity_no,
            $opportunity->name,
            $opportunity->customer?->customer_no,
            $opportunity->customer?->name,
            $opportunity->contact?->name,
            $opportunity->service_type,
            $this->money($opportunity->amount),
            (int) $opportunity->probability,
            $opportunity->stage,
            $opportunity->stageConfig?->name ?? $opportunity->stage,
            $this->label($opportunity->status, OpportunityStatus::class),
            $this->date($opportunity->expected_close_date),
            $opportunity->owner?->name,
            $opportunity->department?->name,
            $opportunity->lost_reason,
            $opportunity->remark,
            $this->datetime($opportunity->created_at),
            $this->datetime($opportunity->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function opportunityStages(Request $request, User $user): array
    {
        $query = OpportunityStage::query();

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('code', 'like', "%{$keyword}%");
            });
        }

        $query->orderBy('sort')->orderBy('id');
        $rows = $this->fetchRows($query);
        $headers = ['阶段编码', '阶段名称', '排序', '是否赢单', '是否输单', '状态', '创建时间', '更新时间'];

        return $this->result('opportunity-stages', $headers, $rows->map(fn (OpportunityStage $stage) => [
            $stage->code,
            $stage->name,
            (int) $stage->sort,
            $stage->is_won ? '是' : '否',
            $stage->is_lost ? '是' : '否',
            $stage->status === 'active' ? '启用' : '停用',
            $this->datetime($stage->created_at),
            $this->datetime($stage->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function quotes(Request $request, User $user): array
    {
        $query = Quote::query()
            ->with(['customer:id,name,customer_no', 'opportunity:id,opportunity_no,name', 'creator:id,name'])
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('quote_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('opportunity', function ($opportunityQuery) use ($keyword) {
                        $opportunityQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        foreach (['customer_id', 'opportunity_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'quote_date', $request, 'quote_date_from', 'quote_date_to');
        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'quote_date', 'total_amount']);

        $rows = $this->fetchRows($query);
        $headers = ['报价编号', '客户编号', '客户名称', '商机编号', '商机名称', '报价日期', '有效期至', '小计', '优惠金额', '报价总额', '状态', '备注', '创建人', '创建时间', '更新时间'];

        return $this->result('quotes', $headers, $rows->map(fn (Quote $quote) => [
            $quote->quote_no,
            $quote->customer?->customer_no,
            $quote->customer?->name,
            $quote->opportunity?->opportunity_no,
            $quote->opportunity?->name,
            $this->date($quote->quote_date),
            $this->date($quote->valid_until),
            $this->money($quote->subtotal),
            $this->money($quote->discount_amount),
            $this->money($quote->total_amount),
            $this->label($quote->status, QuoteStatus::class),
            $quote->remark,
            $quote->creator?->name,
            $this->datetime($quote->created_at),
            $this->datetime($quote->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function serviceItems(Request $request, User $user): array
    {
        $query = ServiceItem::query();

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('code', 'like', "%{$keyword}%");
            });
        }

        foreach (['category', 'status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        $query->orderByDesc('id');
        $rows = $this->fetchRows($query);
        $headers = ['项目编码', '项目名称', '服务类别', '默认价格', '描述', '状态', '创建时间', '更新时间'];

        return $this->result('service-items', $headers, $rows->map(fn (ServiceItem $item) => [
            $item->code,
            $item->name,
            $this->label($item->category, ServiceCategory::class),
            $this->money($item->default_price),
            $item->description,
            $this->label($item->status, \App\Enums\CommonStatus::class),
            $this->datetime($item->created_at),
            $this->datetime($item->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function contracts(Request $request, User $user): array
    {
        $query = Contract::query()
            ->with(['customer:id,name,customer_no', 'quote:id,quote_no', 'owner:id,name', 'department:id,name', 'creator:id,name'])
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('contract_no', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        foreach (['customer_id', 'quote_id', 'owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'sign_date', $request, 'sign_date_from', 'sign_date_to');
        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'sign_date', 'total_amount']);

        $rows = $this->fetchRows($query);
        $headers = ['合同编号', '合同名称', '客户编号', '客户名称', '报价编号', '签订日期', '开始日期', '结束日期', '合同总额', '状态', '负责人', '部门', '备注', '创建人', '创建时间', '更新时间'];

        return $this->result('contracts', $headers, $rows->map(fn (Contract $contract) => [
            $contract->contract_no,
            $contract->name,
            $contract->customer?->customer_no,
            $contract->customer?->name,
            $contract->quote?->quote_no,
            $this->date($contract->sign_date),
            $this->date($contract->start_date),
            $this->date($contract->end_date),
            $this->money($contract->total_amount),
            $this->label($contract->status, ContractStatus::class),
            $contract->owner?->name,
            $contract->department?->name,
            $contract->remark,
            $contract->creator?->name,
            $this->datetime($contract->created_at),
            $this->datetime($contract->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function orders(Request $request, User $user): array
    {
        $query = Order::query()
            ->with(['customer:id,name,customer_no', 'contract:id,contract_no,name', 'owner:id,name', 'department:id,name', 'creator:id,name'])
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('order_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('contract', function ($contractQuery) use ($keyword) {
                        $contractQuery->where('name', 'like', "%{$keyword}%")
                            ->orWhere('contract_no', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        foreach (['customer_id', 'contract_id', 'owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'order_date', $request, 'order_date_from', 'order_date_to');
        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'order_date', 'total_amount']);

        $rows = $this->fetchRows($query);
        $headers = ['订单编号', '客户编号', '客户名称', '合同编号', '合同名称', '订单日期', '订单总额', '已收金额', '待收金额', '状态', '负责人', '部门', '备注', '创建人', '创建时间', '更新时间'];

        return $this->result('orders', $headers, $rows->map(function (Order $order) {
            $total = (float) $order->total_amount;
            $received = (float) $order->received_amount;

            return [
                $order->order_no,
                $order->customer?->customer_no,
                $order->customer?->name,
                $order->contract?->contract_no,
                $order->contract?->name,
                $this->date($order->order_date),
                $this->money($total),
                $this->money($received),
                $this->money(max($total - $received, 0)),
                $this->label($order->status, OrderStatus::class),
                $order->owner?->name,
                $order->department?->name,
                $order->remark,
                $order->creator?->name,
                $this->datetime($order->created_at),
                $this->datetime($order->updated_at),
            ];
        })->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function ipCases(Request $request, User $user): array
    {
        $query = IpCase::query()
            ->with(['customer:id,name,customer_no', 'order:id,order_no,order_date', 'handler:id,name', 'owner:id,name', 'department:id,name'])
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('case_no', 'like', "%{$keyword}%")
                    ->orWhere('case_name', 'like', "%{$keyword}%")
                    ->orWhere('applicant_name', 'like', "%{$keyword}%")
                    ->orWhere('application_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        foreach (['case_type', 'status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['customer_id', 'order_id', 'handler_user_id', 'owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'next_deadline_at', $request, 'deadline_from', 'deadline_to');
        $this->applyDateRange($query, 'filing_date', $request, 'filing_date_from', 'filing_date_to');
        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'filing_date', 'next_deadline_at']);

        $rows = $this->fetchRows($query);
        $headers = ['案件编号', '案件类型', '案件名称', '客户编号', '客户名称', '订单编号', '申请人/权利人', '申请号/登记号', '类别/分类', '管辖/地区', '申请日', '状态', '承办人', '负责人', '部门', '下一期限', '备注', '创建时间', '更新时间'];

        return $this->result('ip-cases', $headers, $rows->map(fn (IpCase $case) => [
            $case->case_no,
            $this->label($case->case_type, ServiceCategory::class),
            $case->case_name,
            $case->customer?->customer_no,
            $case->customer?->name,
            $case->order?->order_no,
            $case->applicant_name,
            $case->application_no,
            $case->category_or_class,
            $case->jurisdiction,
            $this->date($case->filing_date),
            $this->label($case->status, IpCaseStatus::class),
            $case->handler?->name,
            $case->owner?->name,
            $case->department?->name,
            $this->datetime($case->next_deadline_at),
            $case->remark,
            $this->datetime($case->created_at),
            $this->datetime($case->updated_at),
        ])->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function payments(Request $request, User $user): array
    {
        $query = Payment::query()
            ->with(['customer:id,name,customer_no', 'order:id,order_no,order_date', 'receiver:id,name', 'creator:id,name'])
            ->withSum([
                'refunds as reserved_refund_amount' => fn ($sub) => $sub->whereIn('status', RefundStatus::reservedValues()),
            ], 'amount')
            ->withSum([
                'refunds as paid_refund_amount' => fn ($sub) => $sub->where('status', RefundStatus::Paid->value),
            ], 'amount')
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('payment_no', 'like', "%{$keyword}%")
                    ->orWhere('reference_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('order', function ($orderQuery) use ($keyword) {
                        $orderQuery->where('order_no', 'like', "%{$keyword}%");
                    });
            });
        }

        foreach (['status', 'payment_method'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['customer_id', 'order_id', 'received_by'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'paid_at', $request, 'paid_at_from', 'paid_at_to');
        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'paid_at', 'amount']);

        $rows = $this->fetchRows($query);
        $headers = ['收款编号', '客户编号', '客户名称', '订单编号', '订单日期', '收款金额', '收款方式', '收款日期', '状态', '交易流水号', '收款人', '已退金额', '占用中金额', '可退余额', '备注', '创建人', '创建时间', '更新时间'];

        return $this->result('payments', $headers, $rows->map(function (Payment $payment) {
            $amount = (float) $payment->amount;
            $reserved = (float) ($payment->getAttribute('reserved_refund_amount') ?? 0);
            $paid = (float) ($payment->getAttribute('paid_refund_amount') ?? 0);

            return [
                $payment->payment_no,
                $payment->customer?->customer_no,
                $payment->customer?->name,
                $payment->order?->order_no,
                $this->date($payment->order?->order_date),
                $this->money($amount),
                $this->label($payment->payment_method, PaymentMethod::class),
                $this->datetime($payment->paid_at),
                $this->label($payment->status, PaymentStatus::class),
                $payment->reference_no,
                $payment->receiver?->name,
                $this->money($paid),
                $this->money(max($reserved - $paid, 0)),
                $this->money(max($amount - $reserved, 0)),
                $payment->remark,
                $payment->creator?->name,
                $this->datetime($payment->created_at),
                $this->datetime($payment->updated_at),
            ];
        })->all());
    }

    /**
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function refunds(Request $request, User $user): array
    {
        $query = Refund::query()
            ->with([
                'payment:id,payment_no,amount,payment_method,paid_at,status,customer_id',
                'payment.customer:id,name,customer_no',
                'order:id,order_no,order_date',
                'requester:id,name',
                'approver:id,name',
            ])
            ->visibleTo($user);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('refund_no', 'like', "%{$keyword}%")
                    ->orWhereHas('payment', function ($paymentQuery) use ($keyword) {
                        $paymentQuery->where('payment_no', 'like', "%{$keyword}%")
                            ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                                $customerQuery->where('name', 'like', "%{$keyword}%");
                            });
                    })
                    ->orWhereHas('order', function ($orderQuery) use ($keyword) {
                        $orderQuery->where('order_no', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        foreach (['payment_id', 'order_id', 'requested_by', 'approved_by'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        $this->applyDateRange($query, 'created_at', $request, 'created_from', 'created_to');
        $this->applySort($query, $request, ['created_at', 'updated_at', 'amount']);

        $rows = $this->fetchRows($query);
        $headers = ['退款编号', '收款编号', '客户编号', '客户名称', '订单编号', '退款金额', '退款原因', '状态', '申请人', '审批人', '审批时间', '退款完成时间', '创建时间', '更新时间'];

        return $this->result('refunds', $headers, $rows->map(fn (Refund $refund) => [
            $refund->refund_no,
            $refund->payment?->payment_no,
            $refund->payment?->customer?->customer_no,
            $refund->payment?->customer?->name,
            $refund->order?->order_no,
            $this->money($refund->amount),
            $refund->reason,
            $this->label($refund->status, RefundStatus::class),
            $refund->requester?->name,
            $refund->approver?->name,
            $this->datetime($refund->approved_at),
            $this->datetime($refund->refunded_at),
            $this->datetime($refund->created_at),
            $this->datetime($refund->updated_at),
        ])->all());
    }

    private function applyDateRange(Builder $query, string $column, Request $request, string $fromKey, string $toKey): void
    {
        if ($request->filled($fromKey)) {
            $query->whereDate($column, '>=', (string) $request->query($fromKey));
        }
        if ($request->filled($toKey)) {
            $query->whereDate($column, '<=', (string) $request->query($toKey));
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function applySort(Builder $query, Request $request, array $allowed): void
    {
        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, $allowed, true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, mixed>
     */
    private function fetchRows(Builder $query)
    {
        $rows = $query->limit(self::MAX_ROWS + 1)->get();

        if ($rows->count() > self::MAX_ROWS) {
            throw new BusinessException('EXPORT_TOO_MANY_ROWS', '导出数据超过 10000 行，请缩小筛选范围后重试');
        }

        return $rows;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     * @return array{filename: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function result(string $module, array $headers, array $rows): array
    {
        return [
            'filename' => sprintf('zhiflow-%s-%s.csv', $module, Carbon::now()->format('YmdHis')),
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    private function label(mixed $value, string $enumClass): string
    {
        if ($value instanceof $enumClass) {
            return method_exists($value, 'label') ? $value->label() : (string) $value->value;
        }

        if ($value === null || $value === '') {
            return '';
        }

        try {
            $enum = $enumClass::from((string) $value);

            return method_exists($enum, 'label') ? $enum->label() : (string) $enum->value;
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function date(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return '';
    }

    private function datetime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return '';
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}

<?php

namespace App\Services;

use App\Enums\CommonStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\FollowUpType;
use App\Enums\LeadAssignmentAction;
use App\Enums\LeadStatus;
use App\Enums\OpportunityStatus;
use App\Enums\ServiceCategory;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * 业务列表 CSV 导入：模板下载、全量校验、事务写入、审计
 */
class ListImportService
{
    public const MAX_ROWS = 1000;

    public const MAX_FILE_SIZE = 5 * 1024 * 1024;

    /**
     * 各模块导入模板表头（同时用于校验上传文件表头）
     *
     * @var array<string, list<string>>
     */
    public const TEMPLATE_HEADERS = [
        'customers' => ['客户名称', '客户类型', '客户来源', '客户等级', '行业', '统一社会信用代码', '电话', '邮箱', '省', '市', '区', '地址', '负责人邮箱', '标签', '备注'],
        'contacts' => ['客户编号', '联系人姓名', '职位', '电话', '邮箱', '微信', '是否主要联系人', '备注'],
        'customer-tags' => ['标签名称', '颜色', '排序', '状态'],
        'leads' => ['线索名称/公司', '联系人', '电话', '邮箱', '来源', '需求', '负责人邮箱'],
        'follow-ups' => ['客户编号', '线索编号', '商机编号', '联系人姓名', '跟进方式', '跟进内容', '下次跟进时间', '跟进结果'],
        'opportunities' => ['客户编号', '商机名称', '服务类型', '预计金额', '赢单概率', '阶段编码', '预计成交日期', '负责人邮箱', '联系人姓名', '输单原因', '备注'],
        'opportunity-stages' => ['阶段编码', '阶段名称', '排序', '是否赢单', '是否输单', '状态'],
        'service-items' => ['项目编码', '项目名称', '服务类别', '默认价格', '描述', '状态'],
    ];

    public function __construct(private readonly NumberSequenceService $numberSequence)
    {
    }

    public function supportsImport(string $module): bool
    {
        return isset(self::TEMPLATE_HEADERS[$module]) && (ListExportService::MODULES[$module]['import'] ?? null) !== null;
    }

    /**
     * @return array{filename: string, headers: list<string>}
     */
    public function template(string $module): array
    {
        if (! $this->supportsImport($module)) {
            abort(404);
        }

        return [
            'filename' => sprintf('zhiflow-%s-import-template.csv', $module),
            'headers' => self::TEMPLATE_HEADERS[$module],
        ];
    }

    /**
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    public function import(string $module, UploadedFile $file, User $actor): array
    {
        if (! $this->supportsImport($module)) {
            abort(404);
        }

        if ($file->getSize() > self::MAX_FILE_SIZE) {
            return $this->failure([
                ['row' => 1, 'field' => 'file', 'message' => '导入文件不能超过 5MB'],
            ]);
        }

        $parsed = $this->parseCsv($file, self::TEMPLATE_HEADERS[$module]);
        if (! $parsed['ok']) {
            return $this->failure($parsed['row_errors']);
        }

        $extraErrors = [];
        foreach ($parsed['rows'] as $row) {
            if ($row['extra']) {
                $extraErrors[] = ['row' => $row['line'], 'field' => 'columns', 'message' => '列数超过模板列数，请检查是否多填了内容'];
            }
        }
        if ($extraErrors !== []) {
            return $this->failure($extraErrors);
        }

        $rows = $parsed['rows'];

        return match ($module) {
            'customers' => $this->importCustomers($rows, $actor),
            'contacts' => $this->importContacts($rows, $actor),
            'customer-tags' => $this->importCustomerTags($rows, $actor),
            'leads' => $this->importLeads($rows, $actor),
            'follow-ups' => $this->importFollowUps($rows, $actor),
            'opportunities' => $this->importOpportunities($rows, $actor),
            'opportunity-stages' => $this->importOpportunityStages($rows, $actor),
            'service-items' => $this->importServiceItems($rows, $actor),
        };
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importCustomers(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();
        $ownerMap = $this->ownerMap();
        $tagMap = [];
        foreach (CustomerTag::query()->get(['id', 'name']) as $tag) {
            $tagMap[mb_strtolower($tag->name)] = (int) $tag->id;
        }

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $name = $this->requiredString($data['客户名称'] ?? '', '客户名称', 200, $line, $rowErrors);
            $typeRaw = trim($data['客户类型'] ?? '');
            $customerType = $typeRaw === ''
                ? $this->enumValue('', $this->customerTypeMap(), null, '客户类型', $line, $rowErrors)
                : $this->enumValue($typeRaw, $this->customerTypeMap(), null, '客户类型', $line, $rowErrors);
            if ($typeRaw === '') {
                $this->addError($rowErrors, $line, '客户类型', '客户类型不能为空');
            }
            $source = $this->optionalString($data['客户来源'] ?? '', '客户来源', 50, $line, $rowErrors);
            $level = $this->optionalString($data['客户等级'] ?? '', '客户等级', 20, $line, $rowErrors);
            $industry = $this->optionalString($data['行业'] ?? '', '行业', 100, $line, $rowErrors);
            $creditCode = $this->optionalString($data['统一社会信用代码'] ?? '', '统一社会信用代码', 50, $line, $rowErrors);
            $phone = $this->optionalString($data['电话'] ?? '', '电话', 30, $line, $rowErrors);
            $email = $this->optionalEmail($data['邮箱'] ?? '', '邮箱', 190, $line, $rowErrors);
            $province = $this->optionalString($data['省'] ?? '', '省', 80, $line, $rowErrors);
            $city = $this->optionalString($data['市'] ?? '', '市', 80, $line, $rowErrors);
            $district = $this->optionalString($data['区'] ?? '', '区', 80, $line, $rowErrors);
            $address = $this->optionalString($data['地址'] ?? '', '地址', 255, $line, $rowErrors);
            $remark = $this->optionalString($data['备注'] ?? '', '备注', 5000, $line, $rowErrors);

            $owner = $this->resolveOwner($data['负责人邮箱'] ?? '', $line, $rowErrors, $ownerMap);
            $ownerId = $owner?->id ?? (int) $actor->id;
            $departmentId = $owner?->department_id ?? $actor->department_id;

            $tagIds = [];
            $tagsRaw = trim($data['标签'] ?? '');
            if ($tagsRaw !== '') {
                foreach (preg_split('/[|、]/u', $tagsRaw) ?: [] as $tagName) {
                    $tagName = trim($tagName);
                    if ($tagName === '') {
                        continue;
                    }
                    $tagId = $tagMap[mb_strtolower($tagName)] ?? null;
                    if ($tagId === null) {
                        $this->addError($rowErrors, $line, '标签', "标签不存在：{$tagName}");
                        continue;
                    }
                    $tagIds[$tagId] = $tagId;
                }
            }

            if (count($rowErrors) > $before) {
                continue;
            }

            $payloads[] = [
                'name' => $name,
                'customer_type' => $customerType,
                'source' => $source,
                'level' => $level ?: 'normal',
                'industry' => $industry,
                'credit_code' => $creditCode,
                'phone' => $phone,
                'email' => $email,
                'province' => $province,
                'city' => $city,
                'district' => $district,
                'address' => $address,
                'remark' => $remark,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'tag_ids' => array_values($tagIds),
                'tenant_id' => $tenantId,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads, $actor, $tenantId) {
            foreach ($payloads as $payload) {
                $tagIds = $payload['tag_ids'];
                unset($payload['tag_ids']);
                $customer = Customer::query()->create([
                    ...$payload,
                    'customer_no' => $this->numberSequence->next($tenantId, 'customer', 'KH'),
                    'status' => CustomerStatus::Active,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                if ($tagIds !== []) {
                    $customer->tags()->syncWithPivotValues($tagIds, ['tenant_id' => $tenantId]);
                }
                AuditLogger::log('customer.created', $customer, null, [
                    'customer_no' => $customer->customer_no,
                    'name' => $customer->name,
                    'customer_type' => $customer->customer_type?->value,
                    'source' => $customer->source,
                    'level' => $customer->level,
                    'status' => $customer->status?->value,
                    'owner_user_id' => $customer->owner_user_id,
                    'department_id' => $customer->department_id,
                    'tags' => $customer->tags()->pluck('name')->values()->all(),
                ]);
            }

            AuditLogger::log('customer.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importContacts(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();
        $customers = [];
        foreach (Customer::query()->visibleTo($actor)->get(['id', 'customer_no']) as $customer) {
            $customers[$customer->customer_no] = $customer;
        }

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $customerNo = $this->requiredString($data['客户编号'] ?? '', '客户编号', 50, $line, $rowErrors);
            $customer = $customerNo ? ($customers[$customerNo] ?? null) : null;
            if ($customerNo && ! $customer) {
                $this->addError($rowErrors, $line, '客户编号', '客户编号不存在或无权访问');
            }

            $name = $this->requiredString($data['联系人姓名'] ?? '', '联系人姓名', 100, $line, $rowErrors);
            $position = $this->optionalString($data['职位'] ?? '', '职位', 100, $line, $rowErrors);
            $phone = $this->optionalString($data['电话'] ?? '', '电话', 30, $line, $rowErrors);
            $email = $this->optionalEmail($data['邮箱'] ?? '', '邮箱', 190, $line, $rowErrors);
            $wechat = $this->optionalString($data['微信'] ?? '', '微信', 100, $line, $rowErrors);
            $isPrimary = $this->parseBool($data['是否主要联系人'] ?? '', false, '是否主要联系人', $line, $rowErrors);
            $remark = $this->optionalString($data['备注'] ?? '', '备注', 2000, $line, $rowErrors);

            if (count($rowErrors) > $before) {
                continue;
            }

            $payloads[] = [
                'tenant_id' => $tenantId,
                'customer_id' => $customer->id,
                'name' => $name,
                'position' => $position,
                'phone' => $phone,
                'email' => $email,
                'wechat' => $wechat,
                'is_primary' => (bool) $isPrimary,
                'remark' => $remark,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads) {
            foreach ($payloads as $payload) {
                if ($payload['is_primary']) {
                    Contact::query()
                        ->where('customer_id', $payload['customer_id'])
                        ->update(['is_primary' => false]);
                }
                $contact = Contact::query()->create($payload);
                AuditLogger::log('contact.created', $contact, null, [
                    'customer_id' => $contact->customer_id,
                    'name' => $contact->name,
                    'position' => $contact->position,
                    'phone' => $contact->phone,
                    'email' => $contact->email,
                    'wechat' => $contact->wechat,
                    'is_primary' => (bool) $contact->is_primary,
                ]);
            }

            AuditLogger::log('contact.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importCustomerTags(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();
        $existingNames = [];
        foreach (CustomerTag::query()->pluck('name') as $name) {
            $existingNames[mb_strtolower($name)] = true;
        }
        $seenNames = [];

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $name = $this->requiredString($data['标签名称'] ?? '', '标签名称', 50, $line, $rowErrors);
            if ($name !== null) {
                $key = mb_strtolower($name);
                if (isset($existingNames[$key])) {
                    $this->addError($rowErrors, $line, '标签名称', '标签名称已存在');
                } elseif (isset($seenNames[$key])) {
                    $this->addError($rowErrors, $line, '标签名称', '标签名称在文件中重复');
                } else {
                    $seenNames[$key] = true;
                }
            }

            $color = $this->enumValue($data['颜色'] ?? '', $this->tagColorMap(), 'primary', '颜色', $line, $rowErrors);
            $sort = $this->parseInt($data['排序'] ?? '', 0, 0, 9999, '排序', $line, $rowErrors);
            $status = $this->enumValue($data['状态'] ?? '', $this->commonStatusMap(), 'active', '状态', $line, $rowErrors);

            if (count($rowErrors) > $before) {
                continue;
            }

            $payloads[] = [
                'tenant_id' => $tenantId,
                'name' => $name,
                'color' => $color,
                'sort' => $sort,
                'status' => $status,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads) {
            foreach ($payloads as $payload) {
                $tag = CustomerTag::query()->create($payload);
                AuditLogger::log('customer_tag.created', $tag, null, [
                    'name' => $tag->name,
                    'color' => $tag->color,
                    'sort' => $tag->sort,
                    'status' => $tag->status,
                ]);
            }

            AuditLogger::log('customer_tag.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importLeads(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();
        $ownerMap = $this->ownerMap();

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $companyName = $this->requiredString($data['线索名称/公司'] ?? '', '线索名称/公司', 200, $line, $rowErrors);
            $contactName = $this->optionalString($data['联系人'] ?? '', '联系人', 100, $line, $rowErrors);
            $phone = $this->optionalString($data['电话'] ?? '', '电话', 30, $line, $rowErrors);
            $email = $this->optionalEmail($data['邮箱'] ?? '', '邮箱', 190, $line, $rowErrors);
            $source = $this->optionalString($data['来源'] ?? '', '来源', 50, $line, $rowErrors);
            $demand = $this->optionalString($data['需求'] ?? '', '需求', 5000, $line, $rowErrors);
            $owner = $this->resolveOwner($data['负责人邮箱'] ?? '', $line, $rowErrors, $ownerMap);
            $ownerId = $owner?->id ?? (int) $actor->id;
            $departmentId = $owner?->department_id ?? $actor->department_id;

            if (count($rowErrors) > $before) {
                continue;
            }

            $payloads[] = [
                'tenant_id' => $tenantId,
                'company_name' => $companyName,
                'contact_name' => $contactName,
                'phone' => $phone,
                'email' => $email,
                'source' => $source,
                'demand' => $demand,
                'status' => LeadStatus::Assigned,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads, $actor, $tenantId) {
            foreach ($payloads as $payload) {
                $lead = Lead::query()->create([
                    ...$payload,
                    'lead_no' => $this->numberSequence->next($tenantId, 'lead', 'XS'),
                ]);
                LeadAssignment::query()->create([
                    'tenant_id' => $tenantId,
                    'lead_id' => $lead->id,
                    'from_user_id' => null,
                    'to_user_id' => $lead->owner_user_id,
                    'action' => LeadAssignmentAction::Assign,
                    'reason' => '导入线索时指定负责人',
                    'assigned_by' => $actor->id,
                ]);
                AuditLogger::log('lead.created', $lead, null, [
                    'lead_no' => $lead->lead_no,
                    'company_name' => $lead->company_name,
                    'contact_name' => $lead->contact_name,
                    'phone' => $lead->phone,
                    'email' => $lead->email,
                    'source' => $lead->source,
                    'status' => $lead->status?->value,
                    'owner_user_id' => $lead->owner_user_id,
                    'department_id' => $lead->department_id,
                ]);
            }

            AuditLogger::log('lead.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importFollowUps(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();

        $customers = [];
        foreach (Customer::query()->visibleTo($actor)->get(['id', 'customer_no']) as $customer) {
            $customers[$customer->customer_no] = $customer;
        }
        $leads = [];
        foreach (Lead::query()->visibleToWithCreator($actor)->get(['id', 'lead_no']) as $lead) {
            $leads[$lead->lead_no] = $lead;
        }
        $opportunities = [];
        foreach (Opportunity::query()->visibleTo($actor)->get(['id', 'opportunity_no', 'customer_id']) as $opportunity) {
            $opportunities[$opportunity->opportunity_no] = $opportunity;
        }

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $customerNo = trim($data['客户编号'] ?? '');
            $leadNo = trim($data['线索编号'] ?? '');
            $opportunityNo = trim($data['商机编号'] ?? '');
            if ($customerNo === '' && $leadNo === '' && $opportunityNo === '') {
                $this->addError($rowErrors, $line, '关联对象', '请至少填写客户编号、线索编号或商机编号');
            }

            $customer = null;
            if ($customerNo !== '') {
                $customer = $customers[$customerNo] ?? null;
                if (! $customer) {
                    $this->addError($rowErrors, $line, '客户编号', '客户编号不存在或无权访问');
                }
            }
            $lead = null;
            if ($leadNo !== '') {
                $lead = $leads[$leadNo] ?? null;
                if (! $lead) {
                    $this->addError($rowErrors, $line, '线索编号', '线索编号不存在或无权访问');
                }
            }
            $opportunity = null;
            if ($opportunityNo !== '') {
                $opportunity = $opportunities[$opportunityNo] ?? null;
                if (! $opportunity) {
                    $this->addError($rowErrors, $line, '商机编号', '商机编号不存在或无权访问');
                }
            }
            if ($customer && $opportunity && (int) $opportunity->customer_id !== (int) $customer->id) {
                $this->addError($rowErrors, $line, '客户编号', '所选客户与商机所属客户不一致');
            }

            $effectiveCustomerId = $customer?->id ?? $opportunity?->customer_id;
            $contactId = null;
            $contactName = trim($data['联系人姓名'] ?? '');
            if ($contactName !== '') {
                if (! $effectiveCustomerId) {
                    $this->addError($rowErrors, $line, '联系人姓名', '关联联系人时必须填写客户编号或商机编号');
                } else {
                    $matches = Contact::query()
                        ->where('customer_id', $effectiveCustomerId)
                        ->where('name', $contactName)
                        ->get(['id']);
                    if ($matches->isEmpty()) {
                        $this->addError($rowErrors, $line, '联系人姓名', '联系人不存在或不属于所选客户');
                    } elseif ($matches->count() > 1) {
                        $this->addError($rowErrors, $line, '联系人姓名', '联系人姓名不唯一，请先确认客户联系人');
                    } else {
                        $contactId = (int) $matches->first()->id;
                    }
                }
            }

            $typeRaw = trim($data['跟进方式'] ?? '');
            $type = $typeRaw === ''
                ? $this->enumValue('', $this->followUpTypeMap(), null, '跟进方式', $line, $rowErrors)
                : $this->enumValue($typeRaw, $this->followUpTypeMap(), null, '跟进方式', $line, $rowErrors);
            if ($typeRaw === '') {
                $this->addError($rowErrors, $line, '跟进方式', '跟进方式不能为空');
            }
            $content = $this->requiredString($data['跟进内容'] ?? '', '跟进内容', 5000, $line, $rowErrors);
            $nextFollowAt = $this->optionalDateTime($data['下次跟进时间'] ?? '', '下次跟进时间', $line, $rowErrors);
            $result = $this->optionalString($data['跟进结果'] ?? '', '跟进结果', 50, $line, $rowErrors);

            if (count($rowErrors) > $before) {
                continue;
            }

            $payloads[] = [
                'tenant_id' => $tenantId,
                'customer_id' => $effectiveCustomerId,
                'lead_id' => $lead?->id,
                'opportunity_id' => $opportunity?->id,
                'contact_id' => $contactId,
                'user_id' => $actor->id,
                'type' => $type,
                'content' => $content,
                'next_follow_at' => $nextFollowAt,
                'result' => $result,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads) {
            foreach ($payloads as $payload) {
                $followUp = FollowUp::query()->create($payload);
                $type = $followUp->type instanceof FollowUpType ? $followUp->type->value : (string) $followUp->type;
                AuditLogger::log('follow_up.created', $followUp, null, [
                    'customer_id' => $followUp->customer_id,
                    'lead_id' => $followUp->lead_id,
                    'opportunity_id' => $followUp->opportunity_id,
                    'contact_id' => $followUp->contact_id,
                    'type' => $type,
                    'content' => mb_substr($followUp->content, 0, 200),
                    'next_follow_at' => $followUp->next_follow_at?->toIso8601String(),
                ]);
            }

            AuditLogger::log('follow_up.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importOpportunities(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();
        $ownerMap = $this->ownerMap();

        $customers = [];
        foreach (Customer::query()->visibleTo($actor)->get(['id', 'customer_no']) as $customer) {
            $customers[$customer->customer_no] = $customer;
        }
        $stages = [];
        foreach (OpportunityStage::query()->where('status', 'active')->orderBy('sort')->orderBy('id')->get() as $stage) {
            $stages[$stage->code] = $stage;
        }
        $defaultStage = reset($stages) ?: null;

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $customerNo = $this->requiredString($data['客户编号'] ?? '', '客户编号', 50, $line, $rowErrors);
            $customer = $customerNo ? ($customers[$customerNo] ?? null) : null;
            if ($customerNo && ! $customer) {
                $this->addError($rowErrors, $line, '客户编号', '客户编号不存在或无权访问');
            }

            $name = $this->requiredString($data['商机名称'] ?? '', '商机名称', 200, $line, $rowErrors);
            $serviceType = $this->requiredString($data['服务类型'] ?? '', '服务类型', 50, $line, $rowErrors);
            if ($serviceType !== null) {
                $serviceType = $this->normalizeServiceType($serviceType);
            }
            $amount = $this->parseDecimal($data['预计金额'] ?? '', null, 0, 9999999999.99, '预计金额', $line, $rowErrors, true);
            $probability = $this->parseInt($data['赢单概率'] ?? '', null, 0, 100, '赢单概率', $line, $rowErrors, true);

            $stage = null;
            $stageCode = trim($data['阶段编码'] ?? '');
            if ($stageCode === '') {
                $stage = $defaultStage;
                if (! $stage) {
                    $this->addError($rowErrors, $line, '阶段编码', '请先配置商机阶段');
                }
            } else {
                $stage = $stages[$stageCode] ?? null;
                if (! $stage) {
                    $this->addError($rowErrors, $line, '阶段编码', '阶段编码不存在或已停用');
                }
            }

            $expectedCloseDate = $this->optionalDate($data['预计成交日期'] ?? '', '预计成交日期', $line, $rowErrors);
            $owner = $this->resolveOwner($data['负责人邮箱'] ?? '', $line, $rowErrors, $ownerMap);
            $ownerId = $owner?->id ?? (int) $actor->id;
            $departmentId = $owner?->department_id ?? $actor->department_id;

            $contactId = null;
            $contactName = trim($data['联系人姓名'] ?? '');
            if ($contactName !== '') {
                if (! $customer) {
                    $this->addError($rowErrors, $line, '联系人姓名', '填写联系人时必须提供有效的客户编号');
                } else {
                    $matches = Contact::query()
                        ->where('customer_id', $customer->id)
                        ->where('name', $contactName)
                        ->get(['id']);
                    if ($matches->isEmpty()) {
                        $this->addError($rowErrors, $line, '联系人姓名', '联系人不存在或不属于所选客户');
                    } elseif ($matches->count() > 1) {
                        $this->addError($rowErrors, $line, '联系人姓名', '联系人姓名不唯一，请先确认客户联系人');
                    } else {
                        $contactId = (int) $matches->first()->id;
                    }
                }
            }

            $lostReason = $this->optionalString($data['输单原因'] ?? '', '输单原因', 1000, $line, $rowErrors);
            if ($stage?->is_lost && ($lostReason === null || $lostReason === '')) {
                $this->addError($rowErrors, $line, '输单原因', '输单阶段必须填写输单原因');
            }
            $remark = $this->optionalString($data['备注'] ?? '', '备注', 5000, $line, $rowErrors);

            if (count($rowErrors) > $before) {
                continue;
            }

            if ($stage->is_won) {
                $status = OpportunityStatus::Won;
                $finalProbability = 100;
            } elseif ($stage->is_lost) {
                $status = OpportunityStatus::Lost;
                $finalProbability = 0;
            } else {
                $status = OpportunityStatus::Open;
                $finalProbability = (int) $probability;
            }

            $payloads[] = [
                'tenant_id' => $tenantId,
                'customer_id' => $customer->id,
                'contact_id' => $contactId,
                'name' => $name,
                'service_type' => $serviceType,
                'amount' => $amount,
                'probability' => $finalProbability,
                'stage' => $stage->code,
                'expected_close_date' => $expectedCloseDate,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'status' => $status,
                'lost_reason' => $stage->is_lost ? $lostReason : null,
                'remark' => $remark,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads, $tenantId) {
            foreach ($payloads as $payload) {
                $opportunity = Opportunity::query()->create([
                    ...$payload,
                    'opportunity_no' => $this->numberSequence->next($tenantId, 'opportunity', 'SJ'),
                ]);
                AuditLogger::log('opportunity.created', $opportunity, null, [
                    'opportunity_no' => $opportunity->opportunity_no,
                    'name' => $opportunity->name,
                    'customer_id' => $opportunity->customer_id,
                    'service_type' => $opportunity->service_type,
                    'amount' => (string) $opportunity->amount,
                    'probability' => $opportunity->probability,
                    'stage' => $opportunity->stage,
                    'status' => $opportunity->status?->value,
                    'owner_user_id' => $opportunity->owner_user_id,
                    'department_id' => $opportunity->department_id,
                ]);
            }

            AuditLogger::log('opportunity.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importOpportunityStages(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();
        $existingCodes = [];
        $existingNames = [];
        foreach (OpportunityStage::query()->get(['code', 'name']) as $stage) {
            $existingCodes[mb_strtolower($stage->code)] = true;
            $existingNames[mb_strtolower($stage->name)] = true;
        }
        $seenCodes = [];
        $seenNames = [];

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $code = $this->requiredString($data['阶段编码'] ?? '', '阶段编码', 30, $line, $rowErrors);
            if ($code !== null) {
                if (! preg_match('/^[a-z][a-z0-9_]*$/', $code)) {
                    $this->addError($rowErrors, $line, '阶段编码', '阶段编码需以小写字母开头，仅包含小写字母、数字和下划线');
                } else {
                    $key = mb_strtolower($code);
                    if (isset($existingCodes[$key])) {
                        $this->addError($rowErrors, $line, '阶段编码', '阶段编码已存在');
                    } elseif (isset($seenCodes[$key])) {
                        $this->addError($rowErrors, $line, '阶段编码', '阶段编码在文件中重复');
                    } else {
                        $seenCodes[$key] = true;
                    }
                }
            }

            $name = $this->requiredString($data['阶段名称'] ?? '', '阶段名称', 50, $line, $rowErrors);
            if ($name !== null) {
                $key = mb_strtolower($name);
                if (isset($existingNames[$key])) {
                    $this->addError($rowErrors, $line, '阶段名称', '阶段名称已存在');
                } elseif (isset($seenNames[$key])) {
                    $this->addError($rowErrors, $line, '阶段名称', '阶段名称在文件中重复');
                } else {
                    $seenNames[$key] = true;
                }
            }

            $sort = $this->parseInt($data['排序'] ?? '', 0, 0, 9999, '排序', $line, $rowErrors);
            $isWon = $this->parseBool($data['是否赢单'] ?? '', false, '是否赢单', $line, $rowErrors) ?? false;
            $isLost = $this->parseBool($data['是否输单'] ?? '', false, '是否输单', $line, $rowErrors) ?? false;
            if ($isWon && $isLost) {
                $this->addError($rowErrors, $line, '是否输单', '阶段不能同时标记为赢单与输单');
            }
            $status = $this->enumValue($data['状态'] ?? '', $this->commonStatusMap(), 'active', '状态', $line, $rowErrors);

            if (count($rowErrors) > $before) {
                continue;
            }

            $payloads[] = [
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => $name,
                'sort' => $sort,
                'is_won' => $isWon,
                'is_lost' => $isLost,
                'status' => $status,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads) {
            foreach ($payloads as $payload) {
                $stage = OpportunityStage::query()->create($payload);
                AuditLogger::log('opportunity_stage.created', $stage, null, [
                    'code' => $stage->code,
                    'name' => $stage->name,
                    'sort' => (int) $stage->sort,
                    'is_won' => (bool) $stage->is_won,
                    'is_lost' => (bool) $stage->is_lost,
                    'status' => $stage->status,
                ]);
            }

            AuditLogger::log('opportunity_stage.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<array{line: int, data: array<string, string>, extra: bool}>  $rows
     * @return array{ok: true, imported_count: int}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function importServiceItems(array $rows, User $actor): array
    {
        $rowErrors = [];
        $payloads = [];
        $tenantId = (int) app(TenantContext::class)->id();
        $existingCodes = [];
        $existingNames = [];
        foreach (ServiceItem::query()->get(['code', 'name']) as $item) {
            $existingCodes[mb_strtolower($item->code)] = true;
            $existingNames[mb_strtolower($item->name)] = true;
        }
        $seenCodes = [];
        $seenNames = [];

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $before = count($rowErrors);

            $code = $this->requiredString($data['项目编码'] ?? '', '项目编码', 50, $line, $rowErrors);
            if ($code !== null) {
                $key = mb_strtolower($code);
                if (isset($existingCodes[$key])) {
                    $this->addError($rowErrors, $line, '项目编码', '项目编码已存在');
                } elseif (isset($seenCodes[$key])) {
                    $this->addError($rowErrors, $line, '项目编码', '项目编码在文件中重复');
                } else {
                    $seenCodes[$key] = true;
                }
            }

            $name = $this->requiredString($data['项目名称'] ?? '', '项目名称', 100, $line, $rowErrors);
            if ($name !== null) {
                $key = mb_strtolower($name);
                if (isset($existingNames[$key])) {
                    $this->addError($rowErrors, $line, '项目名称', '项目名称已存在');
                } elseif (isset($seenNames[$key])) {
                    $this->addError($rowErrors, $line, '项目名称', '项目名称在文件中重复');
                } else {
                    $seenNames[$key] = true;
                }
            }

            $categoryRaw = trim($data['服务类别'] ?? '');
            $category = $this->enumValue($categoryRaw, $this->serviceCategoryMap(), null, '服务类别', $line, $rowErrors);
            if ($categoryRaw === '') {
                $this->addError($rowErrors, $line, '服务类别', '服务类别不能为空');
            }
            $defaultPrice = $this->parseDecimal($data['默认价格'] ?? '', null, 0, 9999999999.99, '默认价格', $line, $rowErrors, true);
            $description = $this->optionalString($data['描述'] ?? '', '描述', 1000, $line, $rowErrors);
            $status = $this->enumValue($data['状态'] ?? '', $this->commonStatusMap(), CommonStatus::Active->value, '状态', $line, $rowErrors);

            if (count($rowErrors) > $before) {
                continue;
            }

            $payloads[] = [
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => $name,
                'category' => $category,
                'description' => $description,
                'default_price' => $defaultPrice,
                'status' => $status,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ];
        }

        if ($rowErrors !== []) {
            return $this->failure($rowErrors);
        }

        DB::transaction(function () use ($payloads) {
            foreach ($payloads as $payload) {
                $item = ServiceItem::query()->create($payload);
                $category = $item->category instanceof ServiceCategory ? $item->category->value : (string) $item->category;
                $status = $item->status instanceof CommonStatus ? $item->status->value : (string) $item->status;
                AuditLogger::log('service_item.created', $item, null, [
                    'code' => $item->code,
                    'name' => $item->name,
                    'category' => $category,
                    'default_price' => (string) $item->default_price,
                    'status' => $status,
                ]);
            }

            AuditLogger::log('service_item.imported', null, null, ['imported_count' => count($payloads)]);
        });

        return $this->success(count($payloads));
    }

    /**
     * @param  list<string>  $expectedHeaders
     * @return array{ok: true, rows: list<array{line: int, data: array<string, string>, extra: bool}>}|array{ok: false, row_errors: list<array{row: int, field: string, message: string}>}
     */
    private function parseCsv(UploadedFile $file, array $expectedHeaders): array
    {
        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            return $this->parseFailure('无法读取上传文件');
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            return $this->parseFailure('文件编码需为 UTF-8（可使用模板另存为 CSV UTF-8）');
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return $this->parseFailure('无法读取上传文件');
        }
        fwrite($handle, $contents);
        rewind($handle);

        $line = 0;
        $headerRow = null;
        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            $cells = array_map(fn ($value) => trim((string) $value), $cells);
            if (! $this->isEmptyRow($cells)) {
                $headerRow = $cells;
                break;
            }
        }

        if ($headerRow === null) {
            fclose($handle);

            return $this->parseFailure('文件为空，请下载模板后填写数据');
        }

        while ($headerRow !== [] && end($headerRow) === '') {
            array_pop($headerRow);
        }

        if (count($headerRow) !== count(array_unique($headerRow))) {
            fclose($handle);

            return $this->parseFailure('表头存在重复列，请使用标准导入模板');
        }

        $missing = array_values(array_diff($expectedHeaders, $headerRow));
        $unknown = array_values(array_diff($headerRow, $expectedHeaders));
        if ($missing !== [] || $unknown !== []) {
            fclose($handle);
            $parts = [];
            if ($missing !== []) {
                $parts[] = '缺少列：'.implode('、', $missing);
            }
            if ($unknown !== []) {
                $parts[] = '未知列：'.implode('、', $unknown);
            }

            return $this->parseFailure('表头与导入模板不一致（'.$this->joinParts($parts).'）');
        }

        $rows = [];
        $rowCount = 0;
        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            $cells = array_map(fn ($value) => trim((string) $value), $cells);
            if ($this->isEmptyRow($cells)) {
                continue;
            }

            $extra = false;
            if (count($cells) > count($headerRow)) {
                $extraCells = array_slice($cells, count($headerRow));
                $extra = trim(implode('', $extraCells)) !== '';
            }

            $data = [];
            foreach ($headerRow as $index => $header) {
                $data[$header] = $cells[$index] ?? '';
            }

            $rows[] = ['line' => $line, 'data' => $data, 'extra' => $extra];
            $rowCount++;
            if ($rowCount > self::MAX_ROWS) {
                fclose($handle);

                return $this->parseFailure('单次导入最多 '.self::MAX_ROWS.' 行，请拆分文件后重试');
            }
        }

        fclose($handle);

        if ($rows === []) {
            return $this->parseFailure('文件没有可导入的数据行');
        }

        return ['ok' => true, 'rows' => $rows];
    }

    /**
     * @return array{ok: false, row_errors: list<array{row: int, field: string, message: string}>}
     */
    private function parseFailure(string $message): array
    {
        return ['ok' => false, 'row_errors' => [['row' => 1, 'field' => 'file', 'message' => $message]]];
    }

    /**
     * @param  list<mixed>  $cells
     */
    private function isEmptyRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function joinParts(array $parts): string
    {
        return implode('；', $parts);
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     * @return array{ok: false, row_errors: list<array{row: int, field: string, message: string}>, errors_by_row: array<string, list<string>>}
     */
    private function failure(array $rowErrors): array
    {
        $errorsByRow = [];
        foreach ($rowErrors as $error) {
            $key = '第 '.$error['row'].' 行';
            $errorsByRow[$key][] = $error['message'];
        }
        foreach ($errorsByRow as $key => $messages) {
            $errorsByRow[$key] = array_values(array_unique($messages));
        }

        return [
            'ok' => false,
            'row_errors' => $rowErrors,
            'errors_by_row' => $errorsByRow,
        ];
    }

    /**
     * @return array{ok: true, imported_count: int}
     */
    private function success(int $count): array
    {
        return ['ok' => true, 'imported_count' => $count];
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function addError(array &$rowErrors, int $line, string $field, string $message): void
    {
        $rowErrors[] = ['row' => $line, 'field' => $field, 'message' => $message];
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function requiredString(string $value, string $label, int $max, int $line, array &$rowErrors): ?string
    {
        $value = trim($value);
        if ($value === '') {
            $this->addError($rowErrors, $line, $label, "{$label}不能为空");

            return null;
        }
        if (mb_strlen($value) > $max) {
            $this->addError($rowErrors, $line, $label, "{$label}不能超过 {$max} 个字符");

            return null;
        }

        return $value;
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function optionalString(string $value, string $label, int $max, int $line, array &$rowErrors): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            $this->addError($rowErrors, $line, $label, "{$label}不能超过 {$max} 个字符");

            return null;
        }

        return $value;
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function optionalEmail(string $value, string $label, int $max, int $line, array &$rowErrors): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            $this->addError($rowErrors, $line, $label, "{$label}不能超过 {$max} 个字符");

            return null;
        }
        if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->addError($rowErrors, $line, $label, "{$label}格式不正确");

            return null;
        }

        return $value;
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function parseInt(string $value, ?int $default, int $min, int $max, string $label, int $line, array &$rowErrors, bool $required = false): ?int
    {
        $value = trim($value);
        if ($value === '') {
            if ($required) {
                $this->addError($rowErrors, $line, $label, "{$label}不能为空");

                return null;
            }

            return $default;
        }
        if (! preg_match('/^-?\d+$/', $value)) {
            $this->addError($rowErrors, $line, $label, "{$label}必须为整数");

            return null;
        }
        $number = (int) $value;
        if ($number < $min || $number > $max) {
            $this->addError($rowErrors, $line, $label, "{$label}必须在 {$min} 到 {$max} 之间");

            return null;
        }

        return $number;
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function parseDecimal(string $value, ?string $default, float $min, float $max, string $label, int $line, array &$rowErrors, bool $required = false): ?string
    {
        $value = trim($value);
        if ($value === '') {
            if ($required) {
                $this->addError($rowErrors, $line, $label, "{$label}不能为空");

                return null;
            }

            return $default;
        }
        if (! is_numeric($value)) {
            $this->addError($rowErrors, $line, $label, "{$label}必须为数字");

            return null;
        }
        $number = (float) $value;
        if ($number < $min || $number > $max) {
            $this->addError($rowErrors, $line, $label, "{$label}必须在 {$min} 到 {$max} 之间");

            return null;
        }

        return number_format($number, 2, '.', '');
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function parseBool(string $value, bool $default, string $label, int $line, array &$rowErrors): ?bool
    {
        $value = mb_strtolower(trim($value));
        if ($value === '') {
            return $default;
        }
        if (in_array($value, ['是', 'true', '1', 'yes', 'y'], true)) {
            return true;
        }
        if (in_array($value, ['否', 'false', '0', 'no', 'n'], true)) {
            return false;
        }
        $this->addError($rowErrors, $line, $label, "{$label}只能填写是或否");

        return null;
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function optionalDate(string $value, string $label, int $line, array &$rowErrors): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            $this->addError($rowErrors, $line, $label, "{$label}格式不正确，请使用 YYYY-MM-DD");

            return null;
        }
    }

    /**
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function optionalDateTime(string $value, string $label, int $line, array &$rowErrors): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            $this->addError($rowErrors, $line, $label, "{$label}格式不正确，请使用 YYYY-MM-DD HH:MM:SS");

            return null;
        }
    }

    /**
     * @param  array<string, list<string>>  $map
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function enumValue(string $value, array $map, ?string $default, string $label, int $line, array &$rowErrors): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return $default;
        }
        $needle = mb_strtolower($value);
        foreach ($map as $enumValue => $aliases) {
            foreach ($aliases as $alias) {
                if (mb_strtolower($alias) === $needle) {
                    return $enumValue;
                }
            }
        }
        $this->addError($rowErrors, $line, $label, "{$label}不正确");

        return null;
    }

    /**
     * @return array<string, list<string>>
     */
    private function customerTypeMap(): array
    {
        return [
            CustomerType::Company->value => ['company', '企业', '公司'],
            CustomerType::Individual->value => ['individual', '个人'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function followUpTypeMap(): array
    {
        return [
            FollowUpType::Call->value => ['call', '电话沟通', '电话'],
            FollowUpType::Visit->value => ['visit', '上门拜访', '拜访'],
            FollowUpType::Wechat->value => ['wechat', '微信沟通', '微信'],
            FollowUpType::Email->value => ['email', '邮件沟通', '邮件'],
            FollowUpType::Other->value => ['other', '其他'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function serviceCategoryMap(): array
    {
        return [
            ServiceCategory::Trademark->value => ['trademark', '商标', '商标服务'],
            ServiceCategory::Patent->value => ['patent', '专利', '专利服务'],
            ServiceCategory::Copyright->value => ['copyright', '版权', '版权服务'],
            ServiceCategory::Other->value => ['other', '其他'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function commonStatusMap(): array
    {
        return [
            CommonStatus::Active->value => ['active', '启用'],
            CommonStatus::Disabled->value => ['disabled', '停用', '禁用'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function tagColorMap(): array
    {
        return [
            'primary' => ['primary', '主题蓝', '蓝'],
            'info' => ['info', '天蓝'],
            'success' => ['success', '绿色', '绿'],
            'warning' => ['warning', '橙色', '橙'],
            'danger' => ['danger', '红色', '红'],
            'neutral' => ['neutral', '灰色', '灰'],
        ];
    }

    private function normalizeServiceType(string $value): string
    {
        $map = [
            '商标服务' => 'trademark',
            '专利服务' => 'patent',
            '版权服务' => 'copyright',
            '其他' => 'other',
        ];

        return $map[$value] ?? $value;
    }

    /**
     * @return array<string, User>
     */
    private function ownerMap(): array
    {
        $map = [];
        foreach (User::query()->get(['id', 'email', 'department_id']) as $user) {
            $map[mb_strtolower((string) $user->email)] = $user;
        }

        return $map;
    }

    /**
     * @param  array<string, User>  $ownerMap
     * @param  list<array{row: int, field: string, message: string}>  $rowErrors
     */
    private function resolveOwner(string $email, int $line, array &$rowErrors, array $ownerMap, string $label = '负责人邮箱'): ?User
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->addError($rowErrors, $line, $label, "{$label}格式不正确");

            return null;
        }
        $owner = $ownerMap[mb_strtolower($email)] ?? null;
        if (! $owner) {
            $this->addError($rowErrors, $line, $label, "{$label}不存在");

            return null;
        }

        return $owner;
    }
}

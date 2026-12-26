<?php

namespace App\Services;

use App\Enums\CommonStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\LeadAssignmentAction;
use App\Enums\LeadStatus;
use App\Exceptions\BusinessException;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

class LeadService
{
    public function __construct(private readonly NumberSequenceService $numberSequence)
    {
    }

    /**
     * 线索分配 / 转派 / 退回
     *
     * @param  array{action: string, to_user_id?: int|null, reason?: string|null}  $data
     */
    public function assign(Lead $lead, array $data, User $actor): Lead
    {
        return DB::transaction(function () use ($lead, $data, $actor) {
            $locked = Lead::query()->whereKey($lead->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === LeadStatus::Converted) {
                throw new BusinessException('LEAD_CONVERTED', '已转化的线索不能变更负责人');
            }

            $action = LeadAssignmentAction::from($data['action']);
            $fromUserId = $locked->owner_user_id ? (int) $locked->owner_user_id : null;
            $originalStatus = $locked->status;
            $toUserId = null;

            if ($action === LeadAssignmentAction::Return) {
                if (! $fromUserId) {
                    throw new BusinessException('LEAD_NOT_ASSIGNED', '线索当前未分配，无需退回');
                }
                $locked->owner_user_id = null;
                $locked->status = LeadStatus::New;
            } else {
                $toUser = User::query()->find($data['to_user_id'] ?? null);
                if (! $toUser) {
                    throw new BusinessException('LEAD_ASSIGNEE_INVALID', '目标负责人不存在');
                }
                if ($toUser->status === CommonStatus::Disabled) {
                    throw new BusinessException('LEAD_ASSIGNEE_INVALID', '目标负责人已停用');
                }

                if ($action === LeadAssignmentAction::Assign && $fromUserId) {
                    throw new BusinessException('LEAD_ALREADY_ASSIGNED', '线索已有负责人，请使用转派');
                }
                if ($action === LeadAssignmentAction::Transfer) {
                    if (! $fromUserId) {
                        throw new BusinessException('LEAD_NOT_ASSIGNED', '线索尚未分配，无法转派');
                    }
                    if ($fromUserId === (int) $toUser->id) {
                        throw new BusinessException('LEAD_OWNER_UNCHANGED', '线索负责人未发生变化');
                    }
                }

                $toUserId = (int) $toUser->id;
                $locked->owner_user_id = $toUserId;
                $locked->department_id = $toUser->department_id ?? $locked->department_id;
                if (in_array($locked->status, [LeadStatus::New, LeadStatus::Invalid], true)) {
                    $locked->status = LeadStatus::Assigned;
                }
            }

            $before = [
                'owner_user_id' => $fromUserId,
                'status' => $originalStatus instanceof LeadStatus ? $originalStatus->value : (string) $originalStatus,
            ];

            $locked->updated_by = $actor->id;
            $locked->save();

            LeadAssignment::query()->create([
                'tenant_id' => $locked->tenant_id,
                'lead_id' => $locked->id,
                'from_user_id' => $fromUserId,
                'to_user_id' => $toUserId,
                'action' => $action,
                'reason' => $data['reason'] ?? null,
                'assigned_by' => $actor->id,
            ]);

            $actionName = match ($action) {
                LeadAssignmentAction::Assign => 'lead.assigned',
                LeadAssignmentAction::Transfer => 'lead.transferred',
                LeadAssignmentAction::Return => 'lead.returned',
            };

            AuditLogger::log($actionName, $locked, $before, [
                'owner_user_id' => $toUserId,
                'status' => $locked->status->value,
                'reason' => $data['reason'] ?? null,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * 线索转客户（事务 + 幂等：重复请求返回已创建客户）
     *
     * @return array{customer: Customer, already_converted: bool}
     */
    public function convert(Lead $lead, User $actor): array
    {
        return DB::transaction(function () use ($lead, $actor) {
            $locked = Lead::query()->whereKey($lead->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === LeadStatus::Converted && $locked->customer_id) {
                $existing = Customer::query()->withTrashed()->find($locked->customer_id);
                if ($existing) {
                    return ['customer' => $existing, 'already_converted' => true];
                }
            }

            if ($locked->status === LeadStatus::Invalid) {
                throw new BusinessException('LEAD_INVALID', '无效线索不能转化为客户');
            }

            $hasCompany = filled($locked->company_name);

            $customer = Customer::query()->create([
                'tenant_id' => $locked->tenant_id,
                'customer_no' => $this->numberSequence->next((int) $locked->tenant_id, 'customer', 'KH'),
                'name' => $hasCompany
                    ? $locked->company_name
                    : ($locked->contact_name ?: '线索'.$locked->lead_no),
                'customer_type' => $hasCompany ? CustomerType::Company : CustomerType::Individual,
                'source' => $locked->source,
                'phone' => $locked->phone,
                'email' => $locked->email,
                'owner_user_id' => $locked->owner_user_id,
                'department_id' => $locked->department_id,
                'level' => 'normal',
                'status' => CustomerStatus::Active,
                'remark' => $locked->demand,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($locked->contact_name || $locked->phone || $locked->email) {
                Contact::query()->create([
                    'tenant_id' => $locked->tenant_id,
                    'customer_id' => $customer->id,
                    'name' => $locked->contact_name ?: ($locked->company_name ?: '联系人'),
                    'phone' => $locked->phone,
                    'email' => $locked->email,
                    'is_primary' => true,
                ]);
            }

            $before = [
                'status' => $locked->status instanceof LeadStatus ? $locked->status->value : (string) $locked->status,
                'customer_id' => $locked->customer_id,
            ];

            $locked->update([
                'status' => LeadStatus::Converted,
                'customer_id' => $customer->id,
                'converted_at' => now(),
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('customer.created', $customer, null, [
                'customer_no' => $customer->customer_no,
                'name' => $customer->name,
                'source' => 'lead:'.$locked->lead_no,
                'owner_user_id' => $customer->owner_user_id,
            ]);
            AuditLogger::log('lead.converted', $locked, $before, [
                'status' => LeadStatus::Converted->value,
                'customer_id' => $customer->id,
            ]);

            return ['customer' => $customer, 'already_converted' => false];
        });
    }
}

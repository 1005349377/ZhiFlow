<?php

namespace App\Services;

use App\Enums\IpCaseStatus;
use App\Enums\ServiceCategory;
use App\Exceptions\BusinessException;
use App\Models\IpCase;
use App\Models\IpCaseAttachment;
use App\Models\IpCaseEvent;
use App\Models\IpCaseParty;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class IpCaseService
{
    public function __construct(private readonly NumberSequenceService $numberSequence)
    {
    }

    /**
     * 新增案件（案件编号 AJ-YYYY-NNNN，状态默认草稿）
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): IpCase
    {
        $tenantId = (int) app(TenantContext::class)->id();
        [$ownerId, $departmentId] = $this->resolveOwner($data, $actor);
        $deadline = ! empty($data['next_deadline_at']) ? Carbon::parse($data['next_deadline_at']) : null;

        return DB::transaction(function () use ($data, $actor, $tenantId, $ownerId, $departmentId, $deadline) {
            $case = IpCase::query()->create([
                'tenant_id' => $tenantId,
                'case_no' => $this->numberSequence->next($tenantId, 'ip_case', 'AJ'),
                'case_type' => $data['case_type'],
                'customer_id' => $data['customer_id'],
                'order_id' => $data['order_id'] ?? null,
                'order_item_id' => $data['order_item_id'] ?? null,
                'case_name' => $data['case_name'],
                'applicant_name' => $data['applicant_name'] ?? null,
                'application_no' => $data['application_no'] ?? null,
                'category_or_class' => $data['category_or_class'] ?? null,
                'jurisdiction' => $data['jurisdiction'] ?? null,
                'filing_date' => $data['filing_date'] ?? null,
                'status' => IpCaseStatus::Draft,
                'handler_user_id' => $data['handler_user_id'] ?? null,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'next_deadline_at' => $deadline,
                'remark' => $data['remark'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('ip_case.created', $case, null, $this->snapshot($case));

            return $case;
        });
    }

    /**
     * 更新案件基础信息（来源订单与下一期限不在此接口修改）
     *
     * @param  array<string, mixed>  $data
     */
    public function update(IpCase $ipCase, array $data, User $actor): IpCase
    {
        [$ownerId, $departmentId] = $this->resolveOwner($data, $actor);

        return DB::transaction(function () use ($ipCase, $data, $actor, $ownerId, $departmentId) {
            $locked = IpCase::query()->whereKey($ipCase->getKey())->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($locked);

            $locked->update([
                'case_type' => $data['case_type'],
                'customer_id' => $data['customer_id'],
                'case_name' => $data['case_name'],
                'applicant_name' => $data['applicant_name'] ?? null,
                'application_no' => $data['application_no'] ?? null,
                'category_or_class' => $data['category_or_class'] ?? null,
                'jurisdiction' => $data['jurisdiction'] ?? null,
                'filing_date' => $data['filing_date'] ?? null,
                'handler_user_id' => $data['handler_user_id'] ?? null,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'remark' => $data['remark'] ?? null,
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('ip_case.updated', $locked, $before, $this->snapshot($locked->fresh()));

            return $locked;
        });
    }

    /**
     * 案件状态流转：draft → preparing → submitted → in_review → completed / rejected，进行中可撤回
     */
    public function changeStatus(IpCase $ipCase, IpCaseStatus $target, User $actor): IpCase
    {
        return DB::transaction(function () use ($ipCase, $target, $actor) {
            $locked = IpCase::query()->whereKey($ipCase->getKey())->lockForUpdate()->firstOrFail();

            $current = $locked->status instanceof IpCaseStatus
                ? $locked->status
                : IpCaseStatus::from((string) $locked->status);

            $allowed = match ($current) {
                IpCaseStatus::Draft => [IpCaseStatus::Preparing, IpCaseStatus::Withdrawn],
                IpCaseStatus::Preparing => [IpCaseStatus::Submitted, IpCaseStatus::Withdrawn],
                IpCaseStatus::Submitted => [IpCaseStatus::InReview, IpCaseStatus::Rejected, IpCaseStatus::Withdrawn],
                IpCaseStatus::InReview => [IpCaseStatus::Completed, IpCaseStatus::Rejected, IpCaseStatus::Withdrawn],
                default => [],
            };

            if (! in_array($target, $allowed, true)) {
                throw new BusinessException(
                    'CASE_STATUS_INVALID',
                    "案件状态不能从「{$current->label()}」变更为「{$target->label()}」"
                );
            }

            $locked->update([
                'status' => $target,
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('ip_case.status_changed', $locked, ['status' => $current->value], ['status' => $target->value]);

            return $locked->fresh();
        });
    }

    /**
     * 变更下一期限（独立入口，保证期限变更留痕）
     */
    public function changeDeadline(IpCase $ipCase, ?Carbon $deadline, User $actor): IpCase
    {
        return DB::transaction(function () use ($ipCase, $deadline, $actor) {
            $locked = IpCase::query()->whereKey($ipCase->getKey())->lockForUpdate()->firstOrFail();
            $before = $locked->next_deadline_at?->toIso8601String();

            $locked->update([
                'next_deadline_at' => $deadline,
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('ip_case.deadline_changed', $locked, [
                'next_deadline_at' => $before,
            ], [
                'next_deadline_at' => $deadline?->toIso8601String(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addParty(IpCase $ipCase, array $data, User $actor): IpCaseParty
    {
        $party = IpCaseParty::query()->create([
            'tenant_id' => $ipCase->tenant_id,
            'ip_case_id' => $ipCase->id,
            'party_type' => $data['party_type'],
            'name' => $data['name'],
            'identifier' => $data['identifier'] ?? null,
            'contact_info' => $data['contact_info'] ?? null,
            'remark' => $data['remark'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        AuditLogger::log('ip_case.party_created', $ipCase, null, $this->partySnapshot($party));

        return $party;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateParty(IpCase $ipCase, IpCaseParty $party, array $data, User $actor): IpCaseParty
    {
        $this->ensurePartyBelongsToCase($ipCase, $party);
        $before = $this->partySnapshot($party);

        $party->update([
            'party_type' => $data['party_type'],
            'name' => $data['name'],
            'identifier' => $data['identifier'] ?? null,
            'contact_info' => $data['contact_info'] ?? null,
            'remark' => $data['remark'] ?? null,
            'updated_by' => $actor->id,
        ]);

        AuditLogger::log('ip_case.party_updated', $ipCase, $before, $this->partySnapshot($party->fresh()));

        return $party;
    }

    public function deleteParty(IpCase $ipCase, IpCaseParty $party, User $actor): void
    {
        $this->ensurePartyBelongsToCase($ipCase, $party);

        AuditLogger::log('ip_case.party_deleted', $ipCase, $this->partySnapshot($party), null);

        $party->delete();
    }

    /**
     * 登记案件进度事件（事件不可修改或删除；若带下一期限则同步更新案件期限并留痕）
     *
     * @param  array<string, mixed>  $data
     */
    public function addEvent(IpCase $ipCase, array $data, User $actor): IpCaseEvent
    {
        return DB::transaction(function () use ($ipCase, $data, $actor) {
            $locked = IpCase::query()->whereKey($ipCase->getKey())->lockForUpdate()->firstOrFail();

            $eventDeadline = ! empty($data['next_deadline_at'])
                ? Carbon::parse($data['next_deadline_at'])
                : null;

            $event = IpCaseEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'ip_case_id' => $locked->id,
                'event_type' => $data['event_type'],
                'event_date' => $data['event_date'],
                'title' => $data['title'],
                'content' => $data['content'] ?? null,
                'operator_user_id' => $actor->id,
                'next_deadline_at' => $eventDeadline,
            ]);

            if ($eventDeadline !== null) {
                $before = $locked->next_deadline_at?->toIso8601String();
                $locked->update([
                    'next_deadline_at' => $eventDeadline,
                    'updated_by' => $actor->id,
                ]);

                AuditLogger::log('ip_case.deadline_changed', $locked, [
                    'next_deadline_at' => $before,
                ], [
                    'next_deadline_at' => $eventDeadline->toIso8601String(),
                ]);
            }

            AuditLogger::log('ip_case.event_created', $locked, null, [
                'event_id' => $event->id,
                'event_type' => $data['event_type'],
                'event_date' => $data['event_date'],
                'title' => $data['title'],
                'next_deadline_at' => $eventDeadline?->toIso8601String(),
            ]);

            return $event;
        });
    }

    /**
     * 上传案件附件到私有磁盘
     */
    public function attachFile(IpCase $ipCase, UploadedFile $file, User $actor): IpCaseAttachment
    {
        $tenantId = (int) $ipCase->tenant_id;
        $path = $file->store("cases/{$tenantId}/{$ipCase->id}", 'local');

        if ($path === false) {
            throw new BusinessException('CASE_ATTACHMENT_UPLOAD_FAILED', '附件保存失败，请稍后重试');
        }

        $attachment = IpCaseAttachment::query()->create([
            'tenant_id' => $tenantId,
            'ip_case_id' => $ipCase->id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize() ?: 0,
            'mime_type' => $file->getClientMimeType(),
            'uploaded_by' => $actor->id,
        ]);

        AuditLogger::log('ip_case.attachment_uploaded', $ipCase, null, [
            'attachment_id' => $attachment->id,
            'file_name' => $attachment->file_name,
            'file_size' => $attachment->file_size,
        ]);

        return $attachment;
    }

    public function deleteAttachment(IpCase $ipCase, IpCaseAttachment $attachment, User $actor): void
    {
        if ((int) $attachment->ip_case_id !== (int) $ipCase->id) {
            abort(404);
        }

        Storage::disk('local')->delete($attachment->file_path);

        AuditLogger::log('ip_case.attachment_deleted', $ipCase, [
            'attachment_id' => $attachment->id,
            'file_name' => $attachment->file_name,
        ], null);

        $attachment->delete();
    }

    private function ensurePartyBelongsToCase(IpCase $ipCase, IpCaseParty $party): void
    {
        if ((int) $party->ip_case_id !== (int) $ipCase->id) {
            abort(404);
        }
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
     * @return array<string, mixed>
     */
    private function snapshot(IpCase $case): array
    {
        $status = $case->status instanceof IpCaseStatus ? $case->status->value : (string) $case->status;
        $type = $case->case_type instanceof ServiceCategory ? $case->case_type->value : (string) $case->case_type;

        return [
            'case_no' => $case->case_no,
            'case_type' => $type,
            'customer_id' => $case->customer_id,
            'order_id' => $case->order_id,
            'case_name' => $case->case_name,
            'status' => $status,
            'handler_user_id' => $case->handler_user_id,
            'owner_user_id' => $case->owner_user_id,
            'department_id' => $case->department_id,
            'next_deadline_at' => $case->next_deadline_at?->toIso8601String(),
            'application_no' => $case->application_no,
            'category_or_class' => $case->category_or_class,
        ];
    }

    /**
     * 审计快照不记录证件号等敏感标识
     *
     * @return array<string, mixed>
     */
    private function partySnapshot(IpCaseParty $party): array
    {
        $type = $party->party_type instanceof \App\Enums\IpCasePartyType
            ? $party->party_type->value
            : (string) $party->party_type;

        return [
            'party_id' => $party->id,
            'party_type' => $type,
            'name' => $party->name,
        ];
    }
}

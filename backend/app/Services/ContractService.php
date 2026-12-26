<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Exceptions\BusinessException;
use App\Models\Contract;
use App\Models\ContractAttachment;
use App\Models\ContractItem;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ContractService
{
    public function __construct(private readonly NumberSequenceService $numberSequence)
    {
    }

    /**
     * 创建合同（金额由后端按明细计算，忽略前端提交的合计）
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Contract
    {
        $tenantId = (int) app(TenantContext::class)->id();
        [$itemRows, $total] = $this->calculate($data);
        [$ownerId, $departmentId] = $this->resolveOwner($data, $actor);

        return DB::transaction(function () use ($data, $actor, $tenantId, $itemRows, $total, $ownerId, $departmentId) {
            $contract = Contract::query()->create([
                'tenant_id' => $tenantId,
                'contract_no' => $this->numberSequence->next($tenantId, 'contract', 'HT'),
                'customer_id' => $data['customer_id'],
                'quote_id' => $data['quote_id'] ?? null,
                'name' => $data['name'],
                'sign_date' => $data['sign_date'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'total_amount' => $total,
                'status' => ContractStatus::Draft,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'remark' => $data['remark'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->insertItems($contract, $itemRows);

            AuditLogger::log('contract.created', $contract, null, $this->snapshot($contract->fresh(['items'])));

            return $contract;
        });
    }

    /**
     * 更新合同（仅草稿可编辑，明细整体替换并重新计算金额）
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Contract $contract, array $data, User $actor): Contract
    {
        [$itemRows, $total] = $this->calculate($data);
        [$ownerId, $departmentId] = $this->resolveOwner($data, $actor);

        return DB::transaction(function () use ($contract, $data, $actor, $itemRows, $total, $ownerId, $departmentId) {
            $locked = Contract::query()->whereKey($contract->getKey())->lockForUpdate()->firstOrFail();

            $status = $locked->status instanceof ContractStatus
                ? $locked->status
                : ContractStatus::from((string) $locked->status);

            if ($status !== ContractStatus::Draft) {
                throw new BusinessException('CONTRACT_NOT_EDITABLE', '仅草稿状态的合同可以编辑');
            }

            $before = $this->snapshot($locked->load('items'));

            $locked->update([
                'customer_id' => $data['customer_id'],
                'quote_id' => $data['quote_id'] ?? null,
                'name' => $data['name'],
                'sign_date' => $data['sign_date'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'total_amount' => $total,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'remark' => $data['remark'] ?? null,
                'updated_by' => $actor->id,
            ]);

            ContractItem::query()->where('contract_id', $locked->id)->delete();
            $this->insertItems($locked, $itemRows);

            AuditLogger::log('contract.updated', $locked, $before, $this->snapshot($locked->fresh(['items'])));

            return $locked;
        });
    }

    /**
     * 合同状态流转：draft -> pending -> signed -> terminated / expired
     */
    public function changeStatus(Contract $contract, ContractStatus $target, User $actor): Contract
    {
        return DB::transaction(function () use ($contract, $target, $actor) {
            $locked = Contract::query()->whereKey($contract->getKey())->lockForUpdate()->firstOrFail();

            $current = $locked->status instanceof ContractStatus
                ? $locked->status
                : ContractStatus::from((string) $locked->status);

            $allowed = match ($current) {
                ContractStatus::Draft => [ContractStatus::Pending],
                ContractStatus::Pending => [ContractStatus::Signed, ContractStatus::Expired],
                ContractStatus::Signed => [ContractStatus::Terminated, ContractStatus::Expired],
                default => [],
            };

            if (! in_array($target, $allowed, true)) {
                throw new BusinessException(
                    'CONTRACT_STATUS_INVALID',
                    "合同状态不能从「{$current->label()}」变更为「{$target->label()}」"
                );
            }

            $locked->update([
                'status' => $target,
                'updated_by' => $actor->id,
            ]);

            AuditLogger::log('contract.status_changed', $locked, ['status' => $current->value], ['status' => $target->value]);

            return $locked->fresh();
        });
    }

    /**
     * 上传合同附件到私有磁盘
     */
    public function attachFile(Contract $contract, UploadedFile $file, User $actor): ContractAttachment
    {
        $tenantId = (int) $contract->tenant_id;
        $path = $file->store("contracts/{$tenantId}/{$contract->id}", 'local');

        if ($path === false) {
            throw new BusinessException('CONTRACT_ATTACHMENT_UPLOAD_FAILED', '附件保存失败，请稍后重试');
        }

        $attachment = ContractAttachment::query()->create([
            'tenant_id' => $tenantId,
            'contract_id' => $contract->id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize() ?: 0,
            'mime_type' => $file->getClientMimeType(),
            'uploaded_by' => $actor->id,
        ]);

        AuditLogger::log('contract.attachment_uploaded', $contract, null, [
            'attachment_id' => $attachment->id,
            'file_name' => $attachment->file_name,
            'file_size' => $attachment->file_size,
        ]);

        return $attachment;
    }

    public function deleteAttachment(Contract $contract, ContractAttachment $attachment, User $actor): void
    {
        Storage::disk('local')->delete($attachment->file_path);

        AuditLogger::log('contract.attachment_deleted', $contract, [
            'attachment_id' => $attachment->id,
            'file_name' => $attachment->file_name,
        ], null);

        $attachment->delete();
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
                'description' => $item['description'] ?? null,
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
    private function insertItems(Contract $contract, array $itemRows): void
    {
        foreach ($itemRows as $row) {
            ContractItem::query()->create([
                ...$row,
                'tenant_id' => $contract->tenant_id,
                'contract_id' => $contract->id,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Contract $contract): array
    {
        $status = $contract->status instanceof ContractStatus ? $contract->status->value : (string) $contract->status;

        return [
            'contract_no' => $contract->contract_no,
            'customer_id' => $contract->customer_id,
            'quote_id' => $contract->quote_id,
            'name' => $contract->name,
            'total_amount' => (string) $contract->total_amount,
            'status' => $status,
            'items_count' => $contract->relationLoaded('items') ? $contract->items->count() : $contract->items()->count(),
        ];
    }
}

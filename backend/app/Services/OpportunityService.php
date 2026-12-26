<?php

namespace App\Services;

use App\Enums\OpportunityStatus;
use App\Exceptions\BusinessException;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

class OpportunityService
{
    /**
     * 变更商机阶段，并按阶段标记同步商机状态/概率/输单原因
     *
     * @param  array{stage: string, lost_reason?: string|null}  $data
     */
    public function changeStage(Opportunity $opportunity, array $data, User $actor): Opportunity
    {
        return DB::transaction(function () use ($opportunity, $data, $actor) {
            $locked = Opportunity::query()->whereKey($opportunity->getKey())->lockForUpdate()->firstOrFail();

            $stage = OpportunityStage::query()
                ->where('code', $data['stage'])
                ->where('status', 'active')
                ->first();

            if (! $stage) {
                throw new BusinessException('STAGE_NOT_FOUND', '所选商机阶段不存在或已停用');
            }

            $lostReason = trim((string) ($data['lost_reason'] ?? ''));

            if ($stage->is_lost && $lostReason === '') {
                throw new BusinessException('LOST_REASON_REQUIRED', '输单必须填写输单原因');
            }

            $before = [
                'stage' => $locked->stage,
                'status' => $locked->status?->value,
                'probability' => (int) $locked->probability,
                'lost_reason' => $locked->lost_reason,
            ];

            $locked->stage = $stage->code;

            if ($stage->is_won) {
                $locked->status = OpportunityStatus::Won;
                $locked->probability = 100;
                $locked->lost_reason = null;
            } elseif ($stage->is_lost) {
                $locked->status = OpportunityStatus::Lost;
                $locked->probability = 0;
                $locked->lost_reason = $lostReason;
            } else {
                $locked->status = OpportunityStatus::Open;
                $locked->lost_reason = null;
            }

            $locked->updated_by = $actor->id;
            $locked->save();

            AuditLogger::log('opportunity.stage_changed', $locked, $before, [
                'stage' => $locked->stage,
                'status' => $locked->status->value,
                'probability' => (int) $locked->probability,
                'lost_reason' => $locked->lost_reason,
            ]);

            return $locked->fresh();
        });
    }
}

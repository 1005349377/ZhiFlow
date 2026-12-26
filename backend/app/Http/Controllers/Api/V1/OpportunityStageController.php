<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\OpportunityStage\StoreOpportunityStageRequest;
use App\Http\Requests\OpportunityStage\UpdateOpportunityStageRequest;
use App\Http\Resources\OpportunityStageResource;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OpportunityStageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = OpportunityStage::query();

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $stages = $query->orderBy('sort')->orderBy('id')->get();

        return ApiResponse::success(OpportunityStageResource::collection($stages));
    }

    public function store(StoreOpportunityStageRequest $request): JsonResponse
    {
        $data = $request->validated();

        $stage = OpportunityStage::query()->create([
            'tenant_id' => app(TenantContext::class)->id(),
            'code' => $data['code'],
            'name' => $data['name'],
            'sort' => $data['sort'] ?? 0,
            'is_won' => (bool) ($data['is_won'] ?? false),
            'is_lost' => (bool) ($data['is_lost'] ?? false),
            'status' => $data['status'] ?? 'active',
        ]);

        AuditLogger::log('opportunity_stage.created', $stage, null, $this->snapshot($stage));

        return ApiResponse::success(new OpportunityStageResource($stage), '创建成功', [], 201);
    }

    public function update(UpdateOpportunityStageRequest $request, OpportunityStage $opportunityStage): JsonResponse
    {
        $this->ensureTenant($opportunityStage);

        $data = $request->validated();
        $before = $this->snapshot($opportunityStage);

        $opportunityStage->update([
            'name' => $data['name'],
            'sort' => $data['sort'] ?? $opportunityStage->sort,
            'is_won' => array_key_exists('is_won', $data) ? (bool) $data['is_won'] : $opportunityStage->is_won,
            'is_lost' => array_key_exists('is_lost', $data) ? (bool) $data['is_lost'] : $opportunityStage->is_lost,
            'status' => $data['status'] ?? $opportunityStage->status,
        ]);

        AuditLogger::log('opportunity_stage.updated', $opportunityStage, $before, $this->snapshot($opportunityStage->fresh()));

        return ApiResponse::success(new OpportunityStageResource($opportunityStage->fresh()), '更新成功');
    }

    public function destroy(OpportunityStage $opportunityStage): JsonResponse
    {
        $this->ensureTenant($opportunityStage);

        if (Opportunity::query()->where('stage', $opportunityStage->code)->exists()) {
            throw new BusinessException('STAGE_IN_USE', '该阶段已被商机使用，不能删除');
        }

        $snapshot = $this->snapshot($opportunityStage);
        $opportunityStage->delete();

        AuditLogger::log(
            'opportunity_stage.deleted',
            null,
            $snapshot,
            null,
            null,
            app(TenantContext::class)->id()
        );

        return ApiResponse::success(null, '删除成功');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(OpportunityStage $stage): array
    {
        return [
            'code' => $stage->code,
            'name' => $stage->name,
            'sort' => (int) $stage->sort,
            'is_won' => (bool) $stage->is_won,
            'is_lost' => (bool) $stage->is_lost,
            'status' => $stage->status,
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OpportunityStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Opportunity\ChangeOpportunityStageRequest;
use App\Http\Requests\Opportunity\StoreOpportunityRequest;
use App\Http\Requests\Opportunity\UpdateOpportunityRequest;
use App\Http\Resources\OpportunityResource;
use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\User;
use App\Services\NumberSequenceService;
use App\Services\OpportunityService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OpportunityController extends Controller
{
    public function __construct(
        private readonly NumberSequenceService $numberSequence,
        private readonly OpportunityService $opportunityService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Opportunity::query()
            ->with([
                'customer:id,name,customer_no',
                'contact:id,name',
                'owner:id,name',
                'department:id,name',
                'stageConfig:id,code,name,is_won,is_lost',
            ])
            ->withCount('quotes')
            ->visibleTo($request->user());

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

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->query('customer_id'));
        }

        if ($request->filled('owner_user_id')) {
            $query->where('owner_user_id', (int) $request->query('owner_user_id'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->query('department_id'));
        }

        if ($request->filled('expected_close_from')) {
            $query->whereDate('expected_close_date', '>=', (string) $request->query('expected_close_from'));
        }

        if ($request->filled('expected_close_to')) {
            $query->whereDate('expected_close_date', '<=', (string) $request->query('expected_close_to'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }

        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'amount', 'expected_close_date', 'probability'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            OpportunityResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Opportunity $opportunity): JsonResponse
    {
        $this->ensureTenant($opportunity);
        $this->authorize('view', $opportunity);

        return ApiResponse::success($this->present($opportunity));
    }

    public function store(StoreOpportunityRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $tenantId = (int) app(TenantContext::class)->id();

        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        $stage = $this->resolveStage($tenantId, $data['stage'] ?? null);

        $lostReason = trim((string) ($data['lost_reason'] ?? ''));
        if ($stage->is_lost && $lostReason === '') {
            throw new BusinessException('LOST_REASON_REQUIRED', '输单必须填写输单原因');
        }

        $ownerId = ! empty($data['owner_user_id']) ? (int) $data['owner_user_id'] : (int) $actor->id;
        $owner = User::query()->find($ownerId);
        $departmentId = ! empty($data['department_id'])
            ? (int) $data['department_id']
            : $owner?->department_id;

        if ($stage->is_won) {
            $status = OpportunityStatus::Won;
            $probability = 100;
        } elseif ($stage->is_lost) {
            $status = OpportunityStatus::Lost;
            $probability = 0;
        } else {
            $status = OpportunityStatus::Open;
            $probability = (int) $data['probability'];
        }

        $opportunity = Opportunity::query()->create([
            'tenant_id' => $tenantId,
            'opportunity_no' => $this->numberSequence->next($tenantId, 'opportunity', 'SJ'),
            'customer_id' => $customer->id,
            'contact_id' => $data['contact_id'] ?? null,
            'name' => $data['name'],
            'service_type' => $data['service_type'],
            'amount' => $data['amount'],
            'probability' => $probability,
            'stage' => $stage->code,
            'expected_close_date' => $data['expected_close_date'] ?? null,
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
            'status' => $status,
            'lost_reason' => $stage->is_lost ? $lostReason : null,
            'remark' => $data['remark'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        AuditLogger::log('opportunity.created', $opportunity, null, $this->snapshot($opportunity));

        return ApiResponse::success($this->present($opportunity), '创建成功', [], 201);
    }

    public function update(UpdateOpportunityRequest $request, Opportunity $opportunity): JsonResponse
    {
        $this->ensureTenant($opportunity);
        $this->authorize('update', $opportunity);

        $data = $request->validated();
        $actor = $request->user();

        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        $owner = User::query()->find($data['owner_user_id']);
        $departmentId = ! empty($data['department_id'])
            ? (int) $data['department_id']
            : $owner?->department_id;

        $before = $this->snapshot($opportunity);

        $opportunity->update([
            'customer_id' => $customer->id,
            'contact_id' => $data['contact_id'] ?? null,
            'name' => $data['name'],
            'service_type' => $data['service_type'],
            'amount' => $data['amount'],
            'probability' => (int) $data['probability'],
            'expected_close_date' => $data['expected_close_date'] ?? null,
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
            'remark' => $data['remark'] ?? null,
            'updated_by' => $actor->id,
        ]);

        AuditLogger::log('opportunity.updated', $opportunity, $before, $this->snapshot($opportunity->fresh()));

        return ApiResponse::success($this->present($opportunity->fresh()), '更新成功');
    }

    public function stage(ChangeOpportunityStageRequest $request, Opportunity $opportunity): JsonResponse
    {
        $this->ensureTenant($opportunity);
        $this->authorize('changeStage', $opportunity);

        $updated = $this->opportunityService->changeStage($opportunity, $request->validated(), $request->user());

        return ApiResponse::success($this->present($updated), '商机阶段已更新');
    }

    private function resolveStage(int $tenantId, ?string $stageCode): OpportunityStage
    {
        $query = OpportunityStage::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active');

        if ($stageCode !== null) {
            $stage = (clone $query)->where('code', $stageCode)->first();
            if (! $stage) {
                throw new BusinessException('STAGE_NOT_FOUND', '所选商机阶段不存在或已停用');
            }

            return $stage;
        }

        $stage = $query->orderBy('sort')->orderBy('id')->first();
        if (! $stage) {
            throw new BusinessException('STAGE_NOT_CONFIGURED', '请先配置商机阶段');
        }

        return $stage;
    }

    private function present(Opportunity $opportunity): OpportunityResource
    {
        $opportunity->load([
            'customer:id,name,customer_no',
            'contact:id,name',
            'owner:id,name',
            'department:id,name',
            'stageConfig:id,code,name,is_won,is_lost',
        ])->loadCount('quotes');

        return new OpportunityResource($opportunity);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Opportunity $opportunity): array
    {
        $status = $opportunity->status instanceof OpportunityStatus
            ? $opportunity->status->value
            : (string) $opportunity->status;

        return [
            'opportunity_no' => $opportunity->opportunity_no,
            'customer_id' => $opportunity->customer_id,
            'contact_id' => $opportunity->contact_id,
            'name' => $opportunity->name,
            'service_type' => $opportunity->service_type,
            'amount' => (string) $opportunity->amount,
            'probability' => (int) $opportunity->probability,
            'stage' => $opportunity->stage,
            'expected_close_date' => $opportunity->expected_close_date?->format('Y-m-d'),
            'owner_user_id' => $opportunity->owner_user_id,
            'department_id' => $opportunity->department_id,
            'status' => $status,
            'lost_reason' => $opportunity->lost_reason,
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\LeadAssignmentAction;
use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\AssignLeadRequest;
use App\Http\Requests\Lead\StoreLeadRequest;
use App\Http\Requests\Lead\UpdateLeadRequest;
use App\Http\Requests\Lead\UpdateLeadStatusRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\User;
use App\Services\LeadService;
use App\Services\NumberSequenceService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeadController extends Controller
{
    public function __construct(
        private readonly NumberSequenceService $numberSequence,
        private readonly LeadService $leadService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Lead::query()
            ->with(['owner:id,name', 'department:id,name', 'customer:id,name,customer_no'])
            ->visibleToWithCreator($request->user());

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

        if ($request->filled('owner_user_id')) {
            $query->where('owner_user_id', (int) $request->query('owner_user_id'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->query('department_id'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }

        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'company_name', 'lead_no'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            LeadResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Lead $lead): JsonResponse
    {
        $this->ensureTenant($lead);
        $this->authorize('view', $lead);

        return ApiResponse::success($this->present($lead));
    }

    public function store(StoreLeadRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $tenantId = app(TenantContext::class)->id();

        $ownerProvided = array_key_exists('owner_user_id', $data);
        $ownerId = $ownerProvided
            ? (! empty($data['owner_user_id']) ? (int) $data['owner_user_id'] : null)
            : (int) $actor->id;
        $owner = $ownerId ? User::query()->find($ownerId) : null;
        $departmentId = $data['department_id'] ?? $owner?->department_id ?? $actor->department_id;
        $status = $ownerId ? LeadStatus::Assigned : LeadStatus::New;

        $lead = DB::transaction(function () use ($data, $actor, $tenantId, $ownerId, $departmentId, $status) {
            $lead = Lead::query()->create([
                'tenant_id' => $tenantId,
                'lead_no' => $this->numberSequence->next((int) $tenantId, 'lead', 'XS'),
                'company_name' => $data['company_name'],
                'contact_name' => $data['contact_name'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'source' => $data['source'] ?? null,
                'demand' => $data['demand'] ?? null,
                'status' => $status,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($ownerId) {
                LeadAssignment::query()->create([
                    'tenant_id' => $tenantId,
                    'lead_id' => $lead->id,
                    'from_user_id' => null,
                    'to_user_id' => $ownerId,
                    'action' => LeadAssignmentAction::Assign,
                    'reason' => '创建线索时指定负责人',
                    'assigned_by' => $actor->id,
                ]);
            }

            AuditLogger::log('lead.created', $lead, null, $this->snapshot($lead));

            return $lead;
        });

        return ApiResponse::success($this->present($lead), '创建成功', [], 201);
    }

    public function update(UpdateLeadRequest $request, Lead $lead): JsonResponse
    {
        $this->ensureTenant($lead);
        $this->authorize('update', $lead);

        if ($lead->status === LeadStatus::Converted) {
            return ApiResponse::error('已转化的线索不能编辑', 'LEAD_CONVERTED', 422);
        }

        $before = $this->snapshot($lead);

        $lead->update([
            ...$request->validated(),
            'updated_by' => $request->user()->id,
        ]);

        AuditLogger::log('lead.updated', $lead, $before, $this->snapshot($lead->fresh()));

        return ApiResponse::success($this->present($lead->fresh()), '更新成功');
    }

    public function assign(AssignLeadRequest $request, Lead $lead): JsonResponse
    {
        $this->ensureTenant($lead);
        $this->authorize('assign', $lead);

        $updated = $this->leadService->assign($lead, $request->validated(), $request->user());

        return ApiResponse::success($this->present($updated), '线索分配已更新');
    }

    public function status(UpdateLeadStatusRequest $request, Lead $lead): JsonResponse
    {
        $this->ensureTenant($lead);
        $this->authorize('changeStatus', $lead);

        if ($lead->status === LeadStatus::Converted) {
            return ApiResponse::error('已转化的线索不能变更状态', 'LEAD_CONVERTED', 422);
        }

        $status = LeadStatus::from($request->validated('status'));

        if ($status === LeadStatus::Following && ! $lead->owner_user_id) {
            return ApiResponse::error('线索尚未分配负责人，不能标记为跟进中', 'LEAD_NOT_ASSIGNED', 422);
        }

        if ($lead->status === $status) {
            return ApiResponse::success($this->present($lead), '状态已更新');
        }

        $before = ['status' => $lead->status?->value];

        $lead->update([
            'status' => $status,
            'updated_by' => $request->user()->id,
        ]);

        AuditLogger::log('lead.status_changed', $lead, $before, ['status' => $status->value]);

        return ApiResponse::success($this->present($lead->fresh()), '状态已更新');
    }

    public function convert(Request $request, Lead $lead): JsonResponse
    {
        $this->ensureTenant($lead);
        $this->authorize('convert', $lead);

        $result = $this->leadService->convert($lead, $request->user());
        $customer = $result['customer'];
        $already = $result['already_converted'];

        $customer->load([
            'owner:id,name',
            'department:id,name',
            'tags',
            'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
            'primaryContact',
        ]);

        return ApiResponse::success(
            new CustomerResource($customer),
            $already ? '线索已转化，返回已有客户' : '转化成功',
            ['already_converted' => $already],
            $already ? 200 : 201
        );
    }

    private function present(Lead $lead): LeadResource
    {
        $lead->load([
            'owner:id,name',
            'department:id,name',
            'customer:id,name,customer_no',
            'assignments.fromUser:id,name',
            'assignments.toUser:id,name',
            'assignments.assignedByUser:id,name',
        ]);

        return new LeadResource($lead);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Lead $lead): array
    {
        return [
            'lead_no' => $lead->lead_no,
            'company_name' => $lead->company_name,
            'contact_name' => $lead->contact_name,
            'phone' => $lead->phone,
            'email' => $lead->email,
            'source' => $lead->source,
            'status' => $lead->status instanceof LeadStatus ? $lead->status->value : $lead->status,
            'owner_user_id' => $lead->owner_user_id,
            'department_id' => $lead->department_id,
        ];
    }
}

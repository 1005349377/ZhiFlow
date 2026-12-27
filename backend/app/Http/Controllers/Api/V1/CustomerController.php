<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\SyncCustomerTagsRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerStatusRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\User;
use App\Services\NumberSequenceService;
use App\Services\RegionService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    public function __construct(
        private readonly NumberSequenceService $numberSequence,
        private readonly RegionService $regionService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Customer::query()
            ->with(['owner:id,name', 'department:id,name', 'tags', 'primaryContact'])
            ->withMax('followUps as last_follow_up_at', 'created_at')
            ->visibleTo($request->user());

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
        if (! in_array($sortBy, ['created_at', 'updated_at', 'name', 'customer_no'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            CustomerResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Customer $customer): JsonResponse
    {
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        return ApiResponse::success($this->present($customer));
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $data = $this->regionService->resolveCustomerSelection($request->validated());
        $tagIds = $data['tag_ids'] ?? [];
        unset($data['tag_ids']);

        $actor = $request->user();
        $tenantId = app(TenantContext::class)->id();

        $duplicateCount = Customer::query()->where('name', $data['name'])->count();

        $ownerId = ! empty($data['owner_user_id']) ? (int) $data['owner_user_id'] : (int) $actor->id;
        $owner = User::query()->find($ownerId);
        $departmentId = $data['department_id'] ?? $owner?->department_id;

        $customer = DB::transaction(function () use ($data, $tagIds, $actor, $tenantId, $ownerId, $departmentId) {
            $customer = Customer::query()->create([
                ...$data,
                'tenant_id' => $tenantId,
                'customer_no' => $this->numberSequence->next((int) $tenantId, 'customer', 'KH'),
                'customer_type' => $data['customer_type'] ?? CustomerType::Company->value,
                'level' => $data['level'] ?? 'normal',
                'status' => CustomerStatus::Active,
                'owner_user_id' => $ownerId,
                'department_id' => $departmentId,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if ($tagIds !== []) {
                $customer->tags()->syncWithPivotValues($tagIds, ['tenant_id' => $tenantId]);
            }

            AuditLogger::log('customer.created', $customer, null, $this->snapshot($customer->fresh(['tags'])));

            return $customer;
        });

        return ApiResponse::success(
            $this->present($customer),
            '创建成功',
            [
                'duplicate_name' => $duplicateCount > 0,
                'duplicate_count' => $duplicateCount,
            ],
            201
        );
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $this->ensureTenant($customer);
        $this->authorize('update', $customer);

        $data = $this->regionService->resolveCustomerSelection($request->validated());
        $tagIds = $data['tag_ids'] ?? null;
        unset($data['tag_ids']);

        $actor = $request->user();

        $oldOwnerId = $customer->owner_user_id ? (int) $customer->owner_user_id : null;
        $newOwnerId = ! empty($data['owner_user_id']) ? (int) $data['owner_user_id'] : null;
        $ownerChanged = $oldOwnerId !== $newOwnerId;

        if ($ownerChanged && ! $actor->can('customers.assign')) {
            return ApiResponse::error('无权变更客户负责人', 'FORBIDDEN', 403);
        }

        if ($ownerChanged && ! array_key_exists('department_id', $data)) {
            $newOwner = $newOwnerId ? User::query()->find($newOwnerId) : null;
            $data['department_id'] = $newOwner?->department_id;
        }

        $before = $this->snapshot($customer->load('tags'));

        DB::transaction(function () use ($customer, $data, $tagIds, $actor, $ownerChanged, $oldOwnerId, $newOwnerId, $before) {
            $customer->update([
                ...$data,
                'updated_by' => $actor->id,
            ]);

            if ($tagIds !== null) {
                $customer->tags()->syncWithPivotValues($tagIds, ['tenant_id' => $customer->tenant_id]);
            }

            if ($ownerChanged) {
                $oldOwner = $oldOwnerId ? User::query()->withoutGlobalScope('tenant')->find($oldOwnerId) : null;
                $newOwner = $newOwnerId ? User::query()->withoutGlobalScope('tenant')->find($newOwnerId) : null;

                AuditLogger::log('customer.owner_changed', $customer, [
                    'owner_user_id' => $oldOwnerId,
                    'owner_name' => $oldOwner?->name,
                ], [
                    'owner_user_id' => $newOwnerId,
                    'owner_name' => $newOwner?->name,
                ]);
            }

            AuditLogger::log('customer.updated', $customer, $before, $this->snapshot($customer->fresh(['tags'])));
        });

        return ApiResponse::success($this->present($customer->fresh()), '更新成功');
    }

    public function status(UpdateCustomerStatusRequest $request, Customer $customer): JsonResponse
    {
        $this->ensureTenant($customer);
        $this->authorize('changeStatus', $customer);

        $status = CustomerStatus::from($request->validated('status'));
        $before = ['status' => $customer->status?->value];

        $customer->update([
            'status' => $status,
            'updated_by' => $request->user()->id,
        ]);

        AuditLogger::log('customer.status_changed', $customer, $before, ['status' => $status->value]);

        return ApiResponse::success($this->present($customer->fresh()), '状态已更新');
    }

    public function syncTags(SyncCustomerTagsRequest $request, Customer $customer): JsonResponse
    {
        $this->ensureTenant($customer);
        $this->authorize('update', $customer);

        $tagIds = array_values(array_map('intval', $request->validated('tag_ids')));
        $before = $customer->tags()->pluck('customer_tags.id')->map(fn ($id) => (int) $id)->values()->all();

        $customer->tags()->syncWithPivotValues($tagIds, ['tenant_id' => $customer->tenant_id]);

        AuditLogger::log('customer.tags_synced', $customer, ['tag_ids' => $before], ['tag_ids' => $tagIds]);

        return ApiResponse::success($this->present($customer->fresh()), '标签已保存');
    }

    private function present(Customer $customer): CustomerResource
    {
        $customer->load([
            'owner:id,name',
            'department:id,name',
            'tags',
            'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
            'ownerHistories.user:id,name',
        ]);

        $customer->setAttribute('last_follow_up_at', $customer->followUps()->max('created_at'));

        return new CustomerResource($customer);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Customer $customer): array
    {
        $customer->loadMissing('tags');

        return [
            'customer_no' => $customer->customer_no,
            'name' => $customer->name,
            'customer_type' => $customer->customer_type instanceof CustomerType
                ? $customer->customer_type->value
                : $customer->customer_type,
            'source' => $customer->source,
            'level' => $customer->level,
            'status' => $customer->status instanceof CustomerStatus
                ? $customer->status->value
                : $customer->status,
            'owner_user_id' => $customer->owner_user_id,
            'department_id' => $customer->department_id,
            'tags' => $customer->tags->pluck('name')->values()->all(),
        ];
    }
}

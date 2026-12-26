<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Department\StoreDepartmentRequest;
use App\Http\Requests\Department\UpdateDepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use App\Services\DepartmentService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;

class DepartmentController extends Controller
{
    public function __construct(private readonly DepartmentService $departmentService) {}

    public function index(): JsonResponse
    {
        $departments = Department::query()
            ->with('leader:id,name')
            ->withCount('users')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $tree = $this->departmentService->buildTree(
            $departments,
            null,
            fn (Department $department) => (new DepartmentResource($department))->resolve()
        );

        return ApiResponse::success($tree);
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $data = $request->validated();

        $department = Department::query()->create([
            ...$data,
            'sort' => $data['sort'] ?? 0,
            'tenant_id' => app(TenantContext::class)->id(),
        ]);

        AuditLogger::log('department.created', $department, null, $this->snapshot($department));

        return ApiResponse::success(
            new DepartmentResource($department->load('leader:id,name')->loadCount('users')),
            '创建成功',
            [],
            201
        );
    }

    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        $this->ensureTenant($department);
        $this->authorize('update', $department);

        $data = $request->validated();

        if (! empty($data['parent_id'])) {
            $descendants = $this->departmentService->descendantIds($department->id, $department->tenant_id);
            if (in_array((int) $data['parent_id'], $descendants, true)) {
                return ApiResponse::error('上级部门不能是自身或其下级部门', 'DEPARTMENT_PARENT_INVALID', 422);
            }
        }

        $before = $this->snapshot($department);

        $department->update([
            ...$data,
            'sort' => $data['sort'] ?? 0,
        ]);

        AuditLogger::log('department.updated', $department, $before, $this->snapshot($department->fresh()));

        return ApiResponse::success(
            new DepartmentResource($department->fresh()->load('leader:id,name')->loadCount('users')),
            '更新成功'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Department $department): array
    {
        return [
            'name' => $department->name,
            'code' => $department->code,
            'parent_id' => $department->parent_id,
            'leader_user_id' => $department->leader_user_id,
            'sort' => $department->sort,
            'status' => $department->status,
        ];
    }
}

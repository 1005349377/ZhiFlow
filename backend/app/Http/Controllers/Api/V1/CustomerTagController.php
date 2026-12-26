<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerTag\StoreCustomerTagRequest;
use App\Http\Requests\CustomerTag\UpdateCustomerTagRequest;
use App\Http\Resources\CustomerTagResource;
use App\Models\CustomerTag;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerTagController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = CustomerTag::query()->withCount('customers');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where('name', 'like', "%{$keyword}%");
        }

        $tags = $query->orderBy('sort')->orderBy('id')->get();

        return ApiResponse::success(CustomerTagResource::collection($tags));
    }

    public function store(StoreCustomerTagRequest $request): JsonResponse
    {
        $data = $request->validated();

        $tag = CustomerTag::query()->create([
            'tenant_id' => app(TenantContext::class)->id(),
            'name' => $data['name'],
            'color' => $data['color'] ?? 'primary',
            'sort' => $data['sort'] ?? 0,
            'status' => $data['status'] ?? 'active',
        ]);

        AuditLogger::log('customer_tag.created', $tag, null, $this->snapshot($tag));

        return ApiResponse::success(
            new CustomerTagResource($tag->loadCount('customers')),
            '创建成功',
            [],
            201
        );
    }

    public function update(UpdateCustomerTagRequest $request, CustomerTag $customerTag): JsonResponse
    {
        $this->ensureTenant($customerTag);

        $data = $request->validated();
        $before = $this->snapshot($customerTag);

        $customerTag->update([
            'name' => $data['name'],
            'color' => $data['color'] ?? $customerTag->color,
            'sort' => $data['sort'] ?? $customerTag->sort,
            'status' => $data['status'] ?? $customerTag->status,
        ]);

        AuditLogger::log('customer_tag.updated', $customerTag, $before, $this->snapshot($customerTag->fresh()));

        return ApiResponse::success(
            new CustomerTagResource($customerTag->fresh()->loadCount('customers')),
            '更新成功'
        );
    }

    public function destroy(CustomerTag $customerTag): JsonResponse
    {
        $this->ensureTenant($customerTag);

        $snapshot = $this->snapshot($customerTag);

        DB::transaction(function () use ($customerTag) {
            DB::table('customer_tag_relations')
                ->where('tenant_id', $customerTag->tenant_id)
                ->where('customer_tag_id', $customerTag->id)
                ->delete();

            $customerTag->delete();
        });

        AuditLogger::log('customer_tag.deleted', null, $snapshot, null, null, app(TenantContext::class)->id());

        return ApiResponse::success(null, '删除成功');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(CustomerTag $tag): array
    {
        return [
            'name' => $tag->name,
            'color' => $tag->color,
            'sort' => $tag->sort,
            'status' => $tag->status,
        ];
    }
}

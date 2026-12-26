<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CommonStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceItem\StoreServiceItemRequest;
use App\Http\Requests\ServiceItem\UpdateServiceItemRequest;
use App\Http\Resources\ServiceItemResource;
use App\Models\ServiceItem;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceItemController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ServiceItem::query();

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('code', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            ServiceItemResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function store(StoreServiceItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();

        $item = ServiceItem::query()->create([
            'tenant_id' => (int) app(TenantContext::class)->id(),
            'code' => $data['code'],
            'name' => $data['name'],
            'category' => $data['category'],
            'description' => $data['description'] ?? null,
            'default_price' => $data['default_price'],
            'status' => $data['status'] ?? CommonStatus::Active->value,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        AuditLogger::log('service_item.created', $item, null, $this->snapshot($item));

        return ApiResponse::success(new ServiceItemResource($item), '创建成功', [], 201);
    }

    public function update(UpdateServiceItemRequest $request, ServiceItem $serviceItem): JsonResponse
    {
        $this->ensureTenant($serviceItem);

        $data = $request->validated();
        $actor = $request->user();
        $before = $this->snapshot($serviceItem);

        $serviceItem->update([
            'code' => $data['code'],
            'name' => $data['name'],
            'category' => $data['category'],
            'description' => $data['description'] ?? null,
            'default_price' => $data['default_price'],
            'status' => $data['status'] ?? ($serviceItem->status?->value ?? CommonStatus::Active->value),
            'updated_by' => $actor->id,
        ]);

        AuditLogger::log('service_item.updated', $serviceItem, $before, $this->snapshot($serviceItem->fresh()));

        return ApiResponse::success(new ServiceItemResource($serviceItem->fresh()), '更新成功');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(ServiceItem $item): array
    {
        return [
            'code' => $item->code,
            'name' => $item->name,
            'category' => $item->category instanceof \App\Enums\ServiceCategory
                ? $item->category->value
                : (string) $item->category,
            'default_price' => (string) $item->default_price,
            'status' => $item->status instanceof CommonStatus ? $item->status->value : (string) $item->status,
        ];
    }
}

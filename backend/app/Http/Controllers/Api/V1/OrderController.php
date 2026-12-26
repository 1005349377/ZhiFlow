<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Requests\Order\UpdateOrderRequest;
use App\Http\Requests\Order\UpdateOrderStatusRequest;
use App\Http\Resources\IpCaseResource;
use App\Http\Resources\OrderResource;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Order::query()
            ->with([
                'customer:id,name,customer_no',
                'contract:id,contract_no,name',
                'owner:id,name',
                'department:id,name',
                'creator:id,name',
            ])
            ->visibleTo($request->user());

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('order_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('contract', function ($contractQuery) use ($keyword) {
                        $contractQuery->where('name', 'like', "%{$keyword}%")
                            ->orWhere('contract_no', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        foreach (['customer_id', 'contract_id', 'owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        if ($request->filled('order_date_from')) {
            $query->whereDate('order_date', '>=', (string) $request->query('order_date_from'));
        }

        if ($request->filled('order_date_to')) {
            $query->whereDate('order_date', '<=', (string) $request->query('order_date_to'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }

        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'order_date', 'total_amount'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            OrderResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Order $order): JsonResponse
    {
        $this->ensureTenant($order);
        $this->authorize('view', $order);

        return ApiResponse::success($this->present($order));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $contract = null;

        if (! empty($data['contract_id'])) {
            $contract = Contract::query()->findOrFail($data['contract_id']);
            $this->ensureTenant($contract);
            $this->authorize('view', $contract);

            if (! empty($data['customer_id']) && (int) $data['customer_id'] !== (int) $contract->customer_id) {
                throw new BusinessException('CONTRACT_CUSTOMER_MISMATCH', '所选合同不属于所选客户');
            }
        } else {
            $customer = Customer::query()->findOrFail($data['customer_id']);
            $this->ensureTenant($customer);
            $this->authorize('view', $customer);
        }

        $order = $this->orderService->create($data, $actor, $contract);

        return ApiResponse::success($this->present($order->fresh()), '创建成功', [], 201);
    }

    public function update(UpdateOrderRequest $request, Order $order): JsonResponse
    {
        $this->ensureTenant($order);
        $this->authorize('update', $order);

        $data = $request->validated();
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        $updated = $this->orderService->update($order, $data, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '更新成功');
    }

    public function status(UpdateOrderStatusRequest $request, Order $order): JsonResponse
    {
        $this->ensureTenant($order);
        $this->authorize('changeStatus', $order);

        $target = OrderStatus::from($request->validated('status'));
        $updated = $this->orderService->changeStatus($order, $target, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '订单状态已更新');
    }

    public function generateCases(Request $request, Order $order): JsonResponse
    {
        $this->ensureTenant($order);
        $this->authorize('generateCases', $order);

        $result = $this->orderService->generateCases($order, $request->user());

        $message = $result['generated_count'] > 0
            ? "已生成 {$result['generated_count']} 个待办理案件"
            : '订单明细均已生成案件，无需重复生成';

        return ApiResponse::success([
            'generated_count' => $result['generated_count'],
            'skipped_count' => $result['skipped_count'],
            'cases' => IpCaseResource::collection($result['cases']),
        ], $message);
    }

    private function present(Order $order): OrderResource
    {
        $order->load([
            'customer:id,name,customer_no',
            'contract:id,contract_no,name',
            'owner:id,name',
            'department:id,name',
            'creator:id,name',
            'cases',
            'items' => fn ($query) => $query->withCount('cases'),
        ]);

        return new OrderResource($order);
    }
}

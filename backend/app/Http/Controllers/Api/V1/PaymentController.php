<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->with([
                'customer:id,name,customer_no',
                'order:id,order_no,order_date,total_amount',
                'receiver:id,name',
                'creator:id,name',
            ])
            ->withSum([
                'refunds as reserved_refund_amount' => fn ($sub) => $sub->whereIn('status', RefundStatus::reservedValues()),
            ], 'amount')
            ->withSum([
                'refunds as paid_refund_amount' => fn ($sub) => $sub->where('status', RefundStatus::Paid->value),
            ], 'amount')
            ->visibleTo($request->user());

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('payment_no', 'like', "%{$keyword}%")
                    ->orWhere('reference_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('order', function ($orderQuery) use ($keyword) {
                        $orderQuery->where('order_no', 'like', "%{$keyword}%");
                    });
            });
        }

        foreach (['status', 'payment_method'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['customer_id', 'order_id', 'received_by'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        if ($request->filled('paid_at_from')) {
            $query->whereDate('paid_at', '>=', (string) $request->query('paid_at_from'));
        }
        if ($request->filled('paid_at_to')) {
            $query->whereDate('paid_at', '<=', (string) $request->query('paid_at_to'));
        }
        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }
        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'paid_at', 'amount'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            PaymentResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Payment $payment): JsonResponse
    {
        $this->ensureTenant($payment);
        $this->authorize('view', $payment);

        return ApiResponse::success($this->present($payment));
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $data = $request->validated();

        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        $order = null;
        if (! empty($data['order_id'])) {
            $order = Order::query()->findOrFail($data['order_id']);
            $this->ensureTenant($order);
            $this->authorize('view', $order);

            if ((int) $order->customer_id !== (int) $customer->id) {
                throw new BusinessException('ORDER_CUSTOMER_MISMATCH', '所选订单不属于所选客户');
            }

            $orderStatus = $order->status instanceof OrderStatus
                ? $order->status
                : OrderStatus::from((string) $order->status);

            if ($orderStatus === OrderStatus::Cancelled) {
                throw new BusinessException('ORDER_CANCELLED', '已取消的订单不能登记收款');
            }
        }

        $payment = $this->paymentService->create($data, $request->user(), $customer, $order);

        return ApiResponse::success($this->present($payment->fresh()), '收款登记成功', [], 201);
    }

    public function void(Request $request, Payment $payment): JsonResponse
    {
        $this->ensureTenant($payment);
        $this->authorize('void', $payment);

        $updated = $this->paymentService->void($payment, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '收款已作废');
    }

    /**
     * 收款/退款表单选项：当前用户数据范围内的客户与订单
     */
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();

        $customers = Customer::query()
            ->visibleTo($user)
            ->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'name', 'customer_no']);

        $orderQuery = Order::query()
            ->visibleTo($user)
            ->with('customer:id,name')
            ->orderByDesc('id')
            ->limit(200);

        if ($request->filled('customer_id')) {
            $orderQuery->where('customer_id', (int) $request->query('customer_id'));
        }

        $orders = $orderQuery->get(['id', 'order_no', 'customer_id', 'order_date', 'total_amount', 'received_amount', 'status']);

        return ApiResponse::success([
            'customers' => $customers->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'name' => $customer->name,
                'customer_no' => $customer->customer_no,
            ])->values()->all(),
            'orders' => $orders->map(function (Order $order) {
                $status = $order->status instanceof OrderStatus
                    ? $order->status
                    : OrderStatus::from((string) $order->status);

                return [
                    'id' => $order->id,
                    'order_no' => $order->order_no,
                    'customer_id' => $order->customer_id,
                    'customer_name' => $order->customer?->name,
                    'order_date' => $order->order_date?->format('Y-m-d'),
                    'total_amount' => (string) $order->total_amount,
                    'received_amount' => (string) $order->received_amount,
                    'status' => $status->value,
                    'status_label' => $status->label(),
                ];
            })->values()->all(),
        ]);
    }

    private function present(Payment $payment): PaymentResource
    {
        $payment->load([
            'customer:id,name,customer_no',
            'order:id,order_no,order_date,total_amount',
            'receiver:id,name',
            'creator:id,name',
            'refunds' => fn ($query) => $query
                ->with(['requester:id,name', 'approver:id,name'])
                ->orderByDesc('id'),
        ]);

        return new PaymentResource($payment);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Refund\StoreRefundRequest;
use App\Http\Requests\Refund\UpdateRefundStatusRequest;
use App\Http\Resources\RefundResource;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\RefundService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refundService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Refund::query()
            ->with([
                'payment:id,payment_no,amount,payment_method,paid_at,status,customer_id',
                'payment.customer:id,name,customer_no',
                'order:id,order_no,order_date',
                'requester:id,name',
                'approver:id,name',
            ])
            ->visibleTo($request->user());

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('refund_no', 'like', "%{$keyword}%")
                    ->orWhereHas('payment', function ($paymentQuery) use ($keyword) {
                        $paymentQuery->where('payment_no', 'like', "%{$keyword}%")
                            ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                                $customerQuery->where('name', 'like', "%{$keyword}%");
                            });
                    })
                    ->orWhereHas('order', function ($orderQuery) use ($keyword) {
                        $orderQuery->where('order_no', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        foreach (['payment_id', 'order_id', 'requested_by', 'approved_by'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }
        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'amount'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            RefundResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Refund $refund): JsonResponse
    {
        $this->ensureTenant($refund);
        $this->authorize('view', $refund);

        return ApiResponse::success($this->present($refund));
    }

    public function store(StoreRefundRequest $request): JsonResponse
    {
        $data = $request->validated();

        $payment = Payment::query()->findOrFail($data['payment_id']);
        $this->ensureTenant($payment);
        $this->authorize('view', $payment);

        $refund = $this->refundService->create($data, $request->user(), $payment);

        return ApiResponse::success($this->present($refund->fresh()), '退款申请已提交', [], 201);
    }

    public function status(UpdateRefundStatusRequest $request, Refund $refund): JsonResponse
    {
        $this->ensureTenant($refund);
        $this->authorize('approve', $refund);

        $target = RefundStatus::from($request->validated('status'));
        $updated = $this->refundService->updateStatus($refund, $target, $request->user());

        $message = $target === RefundStatus::Approved ? '退款审批已通过' : '退款申请已驳回';

        return ApiResponse::success($this->present($updated->fresh()), $message);
    }

    public function paid(Request $request, Refund $refund): JsonResponse
    {
        $this->ensureTenant($refund);
        $this->authorize('pay', $refund);

        $updated = $this->refundService->markPaid($refund, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '退款已完成');
    }

    private function present(Refund $refund): RefundResource
    {
        $refund->load([
            'payment' => fn ($query) => $query->with('customer:id,name,customer_no'),
            'order:id,order_no,order_date',
            'requester:id,name',
            'approver:id,name',
        ]);

        return new RefundResource($refund);
    }
}

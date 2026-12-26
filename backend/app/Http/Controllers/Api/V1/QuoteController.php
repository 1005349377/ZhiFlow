<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\QuoteStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quote\StoreQuoteRequest;
use App\Http\Requests\Quote\UpdateQuoteRequest;
use App\Http\Requests\Quote\UpdateQuoteStatusRequest;
use App\Http\Resources\QuoteResource;
use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Services\QuoteService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuoteController extends Controller
{
    public function __construct(private readonly QuoteService $quoteService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Quote::query()
            ->with([
                'customer:id,name,customer_no',
                'opportunity:id,opportunity_no,name',
                'creator:id,name',
            ])
            ->visibleTo($request->user());

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('quote_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('opportunity', function ($opportunityQuery) use ($keyword) {
                        $opportunityQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->query('customer_id'));
        }

        if ($request->filled('opportunity_id')) {
            $query->where('opportunity_id', (int) $request->query('opportunity_id'));
        }

        if ($request->filled('quote_date_from')) {
            $query->whereDate('quote_date', '>=', (string) $request->query('quote_date_from'));
        }

        if ($request->filled('quote_date_to')) {
            $query->whereDate('quote_date', '<=', (string) $request->query('quote_date_to'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }

        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'quote_date', 'total_amount'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            QuoteResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Quote $quote): JsonResponse
    {
        $this->ensureTenant($quote);
        $this->authorize('view', $quote);

        return ApiResponse::success($this->present($quote));
    }

    public function store(StoreQuoteRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->assertCustomerAndOpportunity($data);

        $quote = $this->quoteService->create($data, $request->user());

        return ApiResponse::success($this->present($quote->fresh()), '创建成功', [], 201);
    }

    public function update(UpdateQuoteRequest $request, Quote $quote): JsonResponse
    {
        $this->ensureTenant($quote);
        $this->authorize('update', $quote);

        $data = $request->validated();
        $this->assertCustomerAndOpportunity($data);

        $updated = $this->quoteService->update($quote, $data, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '更新成功');
    }

    public function status(UpdateQuoteStatusRequest $request, Quote $quote): JsonResponse
    {
        $this->ensureTenant($quote);
        $this->authorize('changeStatus', $quote);

        $target = QuoteStatus::from($request->validated('status'));
        $updated = $this->quoteService->changeStatus($quote, $target, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '报价状态已更新');
    }

    /**
     * 校验客户可见性，以及商机归属客户一致性与可见性
     *
     * @param  array<string, mixed>  $data
     */
    private function assertCustomerAndOpportunity(array $data): void
    {
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        if (! empty($data['opportunity_id'])) {
            $opportunity = Opportunity::query()->findOrFail($data['opportunity_id']);
            $this->ensureTenant($opportunity);
            $this->authorize('view', $opportunity);

            if ((int) $opportunity->customer_id !== (int) $customer->id) {
                throw new BusinessException('OPPORTUNITY_CUSTOMER_MISMATCH', '所选商机不属于所选客户');
            }
        }
    }

    private function present(Quote $quote): QuoteResource
    {
        $quote->load([
            'items',
            'customer:id,name,customer_no',
            'opportunity:id,opportunity_no,name',
            'creator:id,name',
        ]);

        return new QuoteResource($quote);
    }
}

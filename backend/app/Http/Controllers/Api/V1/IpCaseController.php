<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IpCaseStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\IpCase\StoreIpCaseEventRequest;
use App\Http\Requests\IpCase\StoreIpCasePartyRequest;
use App\Http\Requests\IpCase\StoreIpCaseRequest;
use App\Http\Requests\IpCase\UpdateIpCaseDeadlineRequest;
use App\Http\Requests\IpCase\UpdateIpCasePartyRequest;
use App\Http\Requests\IpCase\UpdateIpCaseRequest;
use App\Http\Requests\IpCase\UpdateIpCaseStatusRequest;
use App\Http\Requests\IpCase\UploadIpCaseAttachmentRequest;
use App\Http\Resources\IpCaseAttachmentResource;
use App\Http\Resources\IpCaseEventResource;
use App\Http\Resources\IpCasePartyResource;
use App\Http\Resources\IpCaseResource;
use App\Models\Customer;
use App\Models\IpCase;
use App\Models\IpCaseAttachment;
use App\Models\IpCaseParty;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\IpCaseService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IpCaseController extends Controller
{
    public function __construct(private readonly IpCaseService $ipCaseService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = IpCase::query()
            ->with([
                'customer:id,name,customer_no',
                'order:id,order_no,order_date',
                'handler:id,name',
                'owner:id,name',
                'department:id,name',
            ])
            ->visibleTo($request->user());

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('case_no', 'like', "%{$keyword}%")
                    ->orWhere('case_name', 'like', "%{$keyword}%")
                    ->orWhere('applicant_name', 'like', "%{$keyword}%")
                    ->orWhere('application_no', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        foreach (['case_type', 'status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['customer_id', 'order_id', 'handler_user_id', 'owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        if ($request->filled('deadline_from')) {
            $query->whereDate('next_deadline_at', '>=', (string) $request->query('deadline_from'));
        }
        if ($request->filled('deadline_to')) {
            $query->whereDate('next_deadline_at', '<=', (string) $request->query('deadline_to'));
        }
        if ($request->filled('filing_date_from')) {
            $query->whereDate('filing_date', '>=', (string) $request->query('filing_date_from'));
        }
        if ($request->filled('filing_date_to')) {
            $query->whereDate('filing_date', '<=', (string) $request->query('filing_date_to'));
        }
        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }
        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'filing_date', 'next_deadline_at'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            IpCaseResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('view', $ipCase);

        return ApiResponse::success($this->present($ipCase));
    }

    public function store(StoreIpCaseRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        if (! empty($data['order_id'])) {
            $order = Order::query()->findOrFail($data['order_id']);
            $this->ensureTenant($order);
            $this->authorize('view', $order);

            if ((int) $order->customer_id !== (int) $customer->id) {
                throw new BusinessException('ORDER_CUSTOMER_MISMATCH', '所选订单不属于所选客户');
            }

            if (! empty($data['order_item_id'])) {
                $orderItem = OrderItem::query()->findOrFail($data['order_item_id']);
                $this->ensureTenant($orderItem);
                if ((int) $orderItem->order_id !== (int) $order->id) {
                    throw new BusinessException('ORDER_ITEM_MISMATCH', '所选订单明细不属于所选订单');
                }
            }
        } elseif (! empty($data['order_item_id'])) {
            throw new BusinessException('ORDER_ITEM_MISMATCH', '选择订单明细时必须先选择订单');
        }

        $case = $this->ipCaseService->create($data, $request->user());

        return ApiResponse::success($this->present($case->fresh()), '创建成功', [], 201);
    }

    public function update(UpdateIpCaseRequest $request, IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('update', $ipCase);

        $data = $request->validated();
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        $updated = $this->ipCaseService->update($ipCase, $data, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '更新成功');
    }

    public function status(UpdateIpCaseStatusRequest $request, IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('changeStatus', $ipCase);

        $target = IpCaseStatus::from($request->validated('status'));
        $updated = $this->ipCaseService->changeStatus($ipCase, $target, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '案件状态已更新');
    }

    public function deadline(UpdateIpCaseDeadlineRequest $request, IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('update', $ipCase);

        $value = $request->validated('next_deadline_at');
        $deadline = $value ? Carbon::parse($value) : null;
        $updated = $this->ipCaseService->changeDeadline($ipCase, $deadline, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '下一期限已更新');
    }

    public function storeParty(StoreIpCasePartyRequest $request, IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('update', $ipCase);

        $party = $this->ipCaseService->addParty($ipCase, $request->validated(), $request->user());

        return ApiResponse::success(new IpCasePartyResource($party), '主体添加成功', [], 201);
    }

    public function updateParty(
        UpdateIpCasePartyRequest $request,
        IpCase $ipCase,
        IpCaseParty $party
    ): JsonResponse {
        $this->ensureTenant($ipCase);
        $this->ensureTenant($party);
        $this->authorize('update', $ipCase);

        $updated = $this->ipCaseService->updateParty($ipCase, $party, $request->validated(), $request->user());

        return ApiResponse::success(new IpCasePartyResource($updated->fresh()), '主体更新成功');
    }

    public function deleteParty(IpCase $ipCase, IpCaseParty $party): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->ensureTenant($party);
        $this->authorize('update', $ipCase);

        $this->ipCaseService->deleteParty($ipCase, $party, request()->user());

        return ApiResponse::success(null, '主体已删除');
    }

    public function events(IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('view', $ipCase);

        $events = $ipCase->events()->with('operator:id,name')->get();

        return ApiResponse::success(IpCaseEventResource::collection($events));
    }

    public function storeEvent(StoreIpCaseEventRequest $request, IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('manageEvents', $ipCase);

        $event = $this->ipCaseService->addEvent($ipCase, $request->validated(), $request->user());
        $event->load('operator:id,name');

        return ApiResponse::success(new IpCaseEventResource($event), '进度事件已登记', [], 201);
    }

    public function uploadAttachment(UploadIpCaseAttachmentRequest $request, IpCase $ipCase): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->authorize('manageAttachments', $ipCase);

        $attachment = $this->ipCaseService->attachFile($ipCase, $request->file('file'), $request->user());
        $attachment->load('uploader:id,name');

        return ApiResponse::success(new IpCaseAttachmentResource($attachment), '附件上传成功', [], 201);
    }

    public function deleteAttachment(IpCase $ipCase, IpCaseAttachment $attachment): JsonResponse
    {
        $this->ensureTenant($ipCase);
        $this->ensureTenant($attachment);
        if ((int) $attachment->ip_case_id !== (int) $ipCase->id) {
            abort(404);
        }
        $this->authorize('manageAttachments', $ipCase);

        $this->ipCaseService->deleteAttachment($ipCase, $attachment, request()->user());

        return ApiResponse::success(null, '附件已删除');
    }

    public function downloadAttachment(IpCase $ipCase, IpCaseAttachment $attachment): StreamedResponse
    {
        $this->ensureTenant($ipCase);
        $this->ensureTenant($attachment);
        if ((int) $attachment->ip_case_id !== (int) $ipCase->id) {
            abort(404);
        }
        $this->authorize('view', $ipCase);

        $disk = Storage::disk('local');
        if (! $disk->exists($attachment->file_path)) {
            abort(404);
        }

        return $disk->download($attachment->file_path, $attachment->file_name);
    }

    /**
     * 期限提醒：逾期与即将到期案件
     */
    public function deadlines(Request $request): JsonResponse
    {
        $days = min(max((int) $request->query('days', 7), 1), 90);
        $now = Carbon::now();
        $end = $now->copy()->addDays($days);
        $terminal = [
            IpCaseStatus::Completed->value,
            IpCaseStatus::Rejected->value,
            IpCaseStatus::Withdrawn->value,
        ];

        $query = IpCase::query()
            ->with([
                'customer:id,name,customer_no',
                'order:id,order_no,order_date',
                'handler:id,name',
                'owner:id,name',
            ])
            ->visibleTo($request->user())
            ->whereNotNull('next_deadline_at')
            ->whereNotIn('status', $terminal)
            ->where('next_deadline_at', '<=', $end);

        $statusFilter = (string) $request->query('status', '');
        if ($statusFilter === 'overdue') {
            $query->where('next_deadline_at', '<', $now);
        } elseif ($statusFilter === 'upcoming') {
            $query->where('next_deadline_at', '>=', $now);
        }

        $cases = $query->orderBy('next_deadline_at')->orderBy('id')->get();

        $overdueCount = 0;
        $upcomingCount = 0;
        $items = $cases->map(function (IpCase $case) use ($now, $request, &$overdueCount, &$upcomingCount) {
            $deadline = $case->next_deadline_at;
            $isOverdue = $deadline !== null && $deadline->lt($now);
            if ($isOverdue) {
                $overdueCount++;
            } else {
                $upcomingCount++;
            }

            $data = (new IpCaseResource($case))->resolve($request);
            $data['reminder_status'] = $isOverdue ? 'overdue' : 'upcoming';
            $data['reminder_status_label'] = $isOverdue ? '已逾期' : '即将到期';
            $data['days_left'] = $deadline !== null
                ? (int) floor(($deadline->getTimestamp() - $now->getTimestamp()) / 86400)
                : null;

            return $data;
        });

        return ApiResponse::success($items, '操作成功', [
            'total' => $items->count(),
            'overdue' => $overdueCount,
            'upcoming' => $upcomingCount,
            'days' => $days,
        ]);
    }

    private function present(IpCase $ipCase): IpCaseResource
    {
        $ipCase->load([
            'customer:id,name,customer_no',
            'order:id,order_no,order_date',
            'orderItem:id,item_name',
            'handler:id,name',
            'owner:id,name',
            'department:id,name',
            'creator:id,name',
            'parties',
            'events.operator:id,name',
            'attachments.uploader:id,name',
        ]);

        return new IpCaseResource($ipCase);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FollowUpType;
use App\Http\Controllers\Controller;
use App\Http\Requests\FollowUp\StoreFollowUpRequest;
use App\Http\Resources\FollowUpResource;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FollowUpController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = FollowUp::query()
            ->with(['user:id,name', 'customer:id,name,customer_no', 'lead:id,lead_no,company_name', 'opportunity:id,opportunity_no,name,customer_id', 'contact:id,name'])
            ->visibleTo($request->user());

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->query('customer_id'));
        }

        if ($request->filled('lead_id')) {
            $query->where('lead_id', (int) $request->query('lead_id'));
        }

        if ($request->filled('opportunity_id')) {
            $query->where('opportunity_id', (int) $request->query('opportunity_id'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->query('user_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', (string) $request->query('type'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('content', 'like', "%{$keyword}%")
                    ->orWhere('result', 'like', "%{$keyword}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

        return ApiResponse::success(
            FollowUpResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    /**
     * 销售跟进提醒：按最新一条跟进记录的 next_follow_at 计算已逾期/即将到期提醒
     */
    public function reminders(Request $request): JsonResponse
    {
        $days = min(max((int) $request->query('days', 7), 1), 90);
        $now = now();
        $threshold = $now->copy()->addDays($days);

        $followUps = FollowUp::query()
            ->with(['user:id,name', 'customer:id,name,customer_no', 'lead:id,lead_no,company_name', 'opportunity:id,opportunity_no,name,customer_id', 'contact:id,name'])
            ->visibleTo($request->user())
            ->orderByDesc('id')
            ->get();

        $seenTargets = [];
        $items = [];
        $overdue = 0;
        $upcoming = 0;

        foreach ($followUps as $followUp) {
            $targetKey = $followUp->opportunity_id
                ? 'opportunity:'.$followUp->opportunity_id
                : ($followUp->customer_id ? 'customer:'.$followUp->customer_id : 'lead:'.$followUp->lead_id);

            if (isset($seenTargets[$targetKey])) {
                continue;
            }
            $seenTargets[$targetKey] = true;

            $next = $followUp->next_follow_at;
            if (! $next || $next->gt($threshold)) {
                continue;
            }

            $status = $next->lt($now) ? 'overdue' : 'upcoming';
            $status === 'overdue' ? $overdue++ : $upcoming++;

            $resource = (new FollowUpResource($followUp))->resolve($request);
            $resource['reminder_status'] = $status;
            $items[] = $resource;
        }

        usort($items, fn ($a, $b) => strcmp((string) $a['next_follow_at'], (string) $b['next_follow_at']));

        return ApiResponse::success($items, '操作成功', [
            'total' => count($items),
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'days' => $days,
        ]);
    }

    public function show(FollowUp $followUp): JsonResponse
    {
        $this->ensureTenant($followUp);
        $this->authorize('view', $followUp);

        return ApiResponse::success($this->present($followUp));
    }

    public function store(StoreFollowUpRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();

        $customerId = $data['customer_id'] ?? null;
        $opportunityId = $data['opportunity_id'] ?? null;

        if ($opportunityId) {
            $opportunity = Opportunity::query()->findOrFail($opportunityId);
            $this->ensureTenant($opportunity);
            $this->authorize('view', $opportunity);
            $customerId = $customerId ?: $opportunity->customer_id;
        }

        if (! empty($data['customer_id'])) {
            $customer = Customer::query()->findOrFail($data['customer_id']);
            $this->ensureTenant($customer);
            $this->authorize('view', $customer);
        }

        if (! empty($data['lead_id'])) {
            $lead = Lead::query()->findOrFail($data['lead_id']);
            $this->ensureTenant($lead);
            $this->authorize('view', $lead);
        }

        $followUp = FollowUp::query()->create([
            'tenant_id' => app(TenantContext::class)->id(),
            'customer_id' => $customerId,
            'lead_id' => $data['lead_id'] ?? null,
            'opportunity_id' => $opportunityId,
            'contact_id' => $data['contact_id'] ?? null,
            'user_id' => $actor->id,
            'type' => $data['type'],
            'content' => $data['content'],
            'next_follow_at' => $data['next_follow_at'] ?? null,
            'result' => $data['result'] ?? null,
        ]);

        $type = $followUp->type instanceof FollowUpType ? $followUp->type->value : (string) $followUp->type;

        AuditLogger::log('follow_up.created', $followUp, null, [
            'customer_id' => $followUp->customer_id,
            'lead_id' => $followUp->lead_id,
            'opportunity_id' => $followUp->opportunity_id,
            'contact_id' => $followUp->contact_id,
            'type' => $type,
            'content' => mb_substr($followUp->content, 0, 200),
            'next_follow_at' => $followUp->next_follow_at?->toIso8601String(),
        ]);

        return ApiResponse::success($this->present($followUp), '创建成功', [], 201);
    }

    private function present(FollowUp $followUp): FollowUpResource
    {
        $followUp->load(['user:id,name', 'customer:id,name,customer_no', 'lead:id,lead_no,company_name', 'opportunity:id,opportunity_no,name,customer_id', 'contact:id,name']);

        return new FollowUpResource($followUp);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContractStatus;
use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contract\StoreContractRequest;
use App\Http\Requests\Contract\UpdateContractRequest;
use App\Http\Requests\Contract\UpdateContractStatusRequest;
use App\Http\Requests\Contract\UploadContractAttachmentRequest;
use App\Http\Resources\ContractAttachmentResource;
use App\Http\Resources\ContractResource;
use App\Models\Contract;
use App\Models\ContractAttachment;
use App\Models\Customer;
use App\Models\Quote;
use App\Services\ContractService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function __construct(private readonly ContractService $contractService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Contract::query()
            ->with([
                'customer:id,name,customer_no',
                'quote:id,quote_no',
                'owner:id,name',
                'department:id,name',
                'creator:id,name',
            ])
            ->visibleTo($request->user());

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('contract_no', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($keyword) {
                        $customerQuery->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        foreach (['status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (string) $request->query($field));
            }
        }

        foreach (['customer_id', 'quote_id', 'owner_user_id', 'department_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, (int) $request->query($field));
            }
        }

        if ($request->filled('sign_date_from')) {
            $query->whereDate('sign_date', '>=', (string) $request->query('sign_date_from'));
        }

        if ($request->filled('sign_date_to')) {
            $query->whereDate('sign_date', '<=', (string) $request->query('sign_date_to'));
        }

        if ($request->filled('created_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('created_from'));
        }

        if ($request->filled('created_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('created_to'));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'updated_at', 'sign_date', 'total_amount'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            ContractResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Contract $contract): JsonResponse
    {
        $this->ensureTenant($contract);
        $this->authorize('view', $contract);

        return ApiResponse::success($this->present($contract));
    }

    public function store(StoreContractRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->assertCustomerAndQuote($data);

        $contract = $this->contractService->create($data, $request->user());

        return ApiResponse::success($this->present($contract->fresh()), '创建成功', [], 201);
    }

    public function update(UpdateContractRequest $request, Contract $contract): JsonResponse
    {
        $this->ensureTenant($contract);
        $this->authorize('update', $contract);

        $data = $request->validated();
        $this->assertCustomerAndQuote($data);

        $updated = $this->contractService->update($contract, $data, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '更新成功');
    }

    public function status(UpdateContractStatusRequest $request, Contract $contract): JsonResponse
    {
        $this->ensureTenant($contract);
        $this->authorize('changeStatus', $contract);

        $target = ContractStatus::from($request->validated('status'));
        $updated = $this->contractService->changeStatus($contract, $target, $request->user());

        return ApiResponse::success($this->present($updated->fresh()), '合同状态已更新');
    }

    public function uploadAttachment(UploadContractAttachmentRequest $request, Contract $contract): JsonResponse
    {
        $this->ensureTenant($contract);
        $this->authorize('manageAttachments', $contract);

        $attachment = $this->contractService->attachFile($contract, $request->file('file'), $request->user());
        $attachment->load('uploader:id,name');

        return ApiResponse::success(new ContractAttachmentResource($attachment), '附件上传成功', [], 201);
    }

    public function deleteAttachment(Contract $contract, ContractAttachment $attachment): JsonResponse
    {
        $this->ensureTenant($contract);
        $this->ensureTenant($attachment);
        $this->ensureAttachmentBelongsToContract($contract, $attachment);
        $this->authorize('manageAttachments', $contract);

        $this->contractService->deleteAttachment($contract, $attachment, request()->user());

        return ApiResponse::success(null, '附件已删除');
    }

    public function downloadAttachment(Contract $contract, ContractAttachment $attachment): StreamedResponse
    {
        $this->ensureTenant($contract);
        $this->ensureTenant($attachment);
        $this->ensureAttachmentBelongsToContract($contract, $attachment);
        $this->authorize('view', $contract);

        $disk = Storage::disk('local');
        if (! $disk->exists($attachment->file_path)) {
            abort(404);
        }

        return $disk->download($attachment->file_path, $attachment->file_name);
    }

    private function ensureAttachmentBelongsToContract(Contract $contract, ContractAttachment $attachment): void
    {
        if ((int) $attachment->contract_id !== (int) $contract->id) {
            abort(404);
        }
    }

    /**
     * 校验客户可见性，以及报价归属客户一致性与可见性
     *
     * @param  array<string, mixed>  $data
     */
    private function assertCustomerAndQuote(array $data): void
    {
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        if (! empty($data['quote_id'])) {
            $quote = Quote::query()->findOrFail($data['quote_id']);
            $this->ensureTenant($quote);
            $this->authorize('view', $quote);

            if ((int) $quote->customer_id !== (int) $customer->id) {
                throw new BusinessException('QUOTE_CUSTOMER_MISMATCH', '所选报价单不属于所选客户');
            }
        }
    }

    private function present(Contract $contract): ContractResource
    {
        $contract->load([
            'items',
            'attachments.uploader:id,name',
            'customer:id,name,customer_no',
            'quote:id,quote_no',
            'owner:id,name',
            'department:id,name',
            'creator:id,name',
        ]);

        return new ContractResource($contract);
    }
}

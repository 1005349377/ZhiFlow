<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Contact\StoreContactRequest;
use App\Http\Requests\Contact\UpdateContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Models\Customer;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $visibleCustomerIds = Customer::query()
            ->visibleTo($request->user())
            ->pluck('id');

        $query = Contact::query()
            ->with('customer:id,name,customer_no')
            ->whereIn('customer_id', $visibleCustomerIds);

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->query('customer_id'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->orderByDesc('id')->paginate($perPage);

        return ApiResponse::success(
            ContactResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(Contact $contact): JsonResponse
    {
        $this->ensureTenant($contact);
        $this->authorize('view', $contact);

        return ApiResponse::success(new ContactResource($contact->load('customer:id,name,customer_no')));
    }

    public function store(StoreContactRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $this->ensureTenant($customer);
        $this->authorize('view', $customer);

        $isPrimary = (bool) ($data['is_primary'] ?? false);
        if ($isPrimary) {
            Contact::query()
                ->where('customer_id', $customer->id)
                ->update(['is_primary' => false]);
        }

        $contact = Contact::query()->create([
            ...$data,
            'tenant_id' => $customer->tenant_id,
            'is_primary' => $isPrimary,
        ]);

        AuditLogger::log('contact.created', $contact, null, $this->snapshot($contact));

        return ApiResponse::success(
            new ContactResource($contact),
            '创建成功',
            [],
            201
        );
    }

    public function update(UpdateContactRequest $request, Contact $contact): JsonResponse
    {
        $this->ensureTenant($contact);
        $this->authorize('update', $contact);

        $data = $request->validated();
        $before = $this->snapshot($contact);

        if ((bool) ($data['is_primary'] ?? false)) {
            Contact::query()
                ->where('customer_id', $contact->customer_id)
                ->where('id', '!=', $contact->id)
                ->update(['is_primary' => false]);
        }

        $contact->update([
            ...$data,
            'is_primary' => (bool) ($data['is_primary'] ?? false),
        ]);

        AuditLogger::log('contact.updated', $contact, $before, $this->snapshot($contact->fresh()));

        return ApiResponse::success(new ContactResource($contact->fresh()), '更新成功');
    }

    public function destroy(Contact $contact): JsonResponse
    {
        $this->ensureTenant($contact);
        $this->authorize('delete', $contact);

        $snapshot = $this->snapshot($contact);
        $contact->delete();

        AuditLogger::log('contact.deleted', $contact, $snapshot, null);

        return ApiResponse::success(null, '删除成功');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Contact $contact): array
    {
        return [
            'customer_id' => $contact->customer_id,
            'name' => $contact->name,
            'position' => $contact->position,
            'phone' => $contact->phone,
            'email' => $contact->email,
            'wechat' => $contact->wechat,
            'is_primary' => (bool) $contact->is_primary,
        ];
    }
}

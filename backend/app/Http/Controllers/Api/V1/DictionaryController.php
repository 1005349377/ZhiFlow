<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dictionary\StoreDictionaryRequest;
use App\Http\Requests\Dictionary\SyncDictionaryItemsRequest;
use App\Http\Requests\Dictionary\UpdateDictionaryRequest;
use App\Http\Resources\DictionaryResource;
use App\Models\Dictionary;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DictionaryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Dictionary::query()->with('items');

        if ($request->filled('code')) {
            $query->where('code', (string) $request->query('code'));
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")->orWhere('code', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        $dictionaries = $query->orderBy('id')->get();

        return ApiResponse::success(DictionaryResource::collection($dictionaries));
    }

    public function store(StoreDictionaryRequest $request): JsonResponse
    {
        $data = $request->validated();

        $dictionary = Dictionary::query()->create([
            ...$data,
            'tenant_id' => app(TenantContext::class)->id(),
        ]);

        AuditLogger::log('dictionary.created', $dictionary, null, $this->snapshot($dictionary));

        return ApiResponse::success(
            new DictionaryResource($dictionary->load('items')),
            '创建成功',
            [],
            201
        );
    }

    public function update(UpdateDictionaryRequest $request, Dictionary $dictionary): JsonResponse
    {
        $this->ensureTenant($dictionary);

        $before = $this->snapshot($dictionary);

        $dictionary->update($request->validated());

        AuditLogger::log('dictionary.updated', $dictionary, $before, $this->snapshot($dictionary->fresh()));

        return ApiResponse::success(
            new DictionaryResource($dictionary->fresh()->load('items')),
            '更新成功'
        );
    }

    public function syncItems(SyncDictionaryItemsRequest $request, Dictionary $dictionary): JsonResponse
    {
        $this->ensureTenant($dictionary);

        $items = $request->validated('items');

        $before = $dictionary->items()->get(['value', 'label', 'sort', 'status'])->toArray();

        DB::transaction(function () use ($dictionary, $items) {
            $values = array_column($items, 'value');

            $dictionary->items()->whereNotIn('value', $values)->delete();

            foreach ($items as $index => $item) {
                $dictionary->items()->updateOrCreate(
                    ['value' => $item['value']],
                    [
                        'label' => $item['label'],
                        'sort' => $item['sort'] ?? $index,
                        'status' => $item['status'] ?? 'active',
                    ]
                );
            }
        });

        $after = $dictionary->items()->get(['value', 'label', 'sort', 'status'])->toArray();

        AuditLogger::log('dictionary.items_synced', $dictionary, ['items' => $before], ['items' => $after]);

        return ApiResponse::success(
            new DictionaryResource($dictionary->fresh()->load('items')),
            '字典项已保存'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Dictionary $dictionary): array
    {
        return [
            'code' => $dictionary->code,
            'name' => $dictionary->name,
            'status' => $dictionary->status,
            'remark' => $dictionary->remark,
        ];
    }
}

<?php

namespace App\Http\Requests\ServiceItem;

use App\Enums\CommonStatus;
use App\Enums\ServiceCategory;
use App\Models\ServiceItem;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 路由绑定先于租户上下文中间件执行，这里显式校验租户边界，跨租户统一 404
        $current = $this->route('serviceItem');
        $tenantId = app(TenantContext::class)->id();

        if ($current instanceof ServiceItem && $tenantId && (int) $current->tenant_id !== (int) $tenantId) {
            abort(404);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();
        $current = $this->route('serviceItem');
        $ignoreId = $current instanceof ServiceItem ? $current->id : $current;

        return [
            'code' => [
                'required', 'string', 'max:50',
                Rule::unique('service_items', 'code')->where('tenant_id', $tenantId)->ignore($ignoreId),
            ],
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('service_items', 'name')->where('tenant_id', $tenantId)->ignore($ignoreId),
            ],
            'category' => ['required', Rule::in(array_column(ServiceCategory::cases(), 'value'))],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'status' => ['nullable', Rule::in(array_column(CommonStatus::cases(), 'value'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => '请输入服务项目编码',
            'code.unique' => '服务项目编码已存在',
            'name.required' => '请输入服务项目名称',
            'name.unique' => '服务项目名称已存在',
            'category.required' => '请选择服务类别',
            'category.in' => '服务类别不正确',
            'default_price.required' => '请输入默认价格',
            'default_price.min' => '默认价格不能小于 0',
            'status.in' => '状态不正确',
        ];
    }
}

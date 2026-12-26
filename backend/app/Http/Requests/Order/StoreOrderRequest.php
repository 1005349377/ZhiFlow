<?php

namespace App\Http\Requests\Order;

use App\Enums\ServiceCategory;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'contract_id' => [
                'nullable', 'integer',
                Rule::exists('contracts', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'customer_id' => [
                'nullable', 'integer',
                Rule::requiredIf(fn () => ! $this->filled('contract_id')),
                Rule::exists('customers', 'id')->where('tenant_id', $tenantId),
            ],
            'order_date' => ['required', 'date'],
            'owner_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'remark' => ['nullable', 'string', 'max:5000'],
            'items' => [
                'array', 'max:100', 'min:1',
                Rule::requiredIf(fn () => ! $this->filled('contract_id')),
            ],
            'items.*.service_item_id' => [
                'nullable', 'integer',
                Rule::exists('service_items', 'id')->where('tenant_id', $tenantId),
            ],
            'items.*.item_name' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.service_category' => [
                'nullable', Rule::in(array_column(ServiceCategory::cases(), 'value')),
            ],
            'items.*.delivery_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contract_id.exists' => '所选合同不存在',
            'customer_id.required' => '请选择客户或关联合同',
            'customer_id.exists' => '所选客户不存在',
            'order_date.required' => '请选择订单日期',
            'owner_user_id.exists' => '所选负责人不存在',
            'department_id.exists' => '所选部门不存在',
            'items.required' => '请至少添加一条订单明细',
            'items.min' => '请至少添加一条订单明细',
            'items.*.service_item_id.exists' => '所选服务项目不存在',
            'items.*.item_name.required' => '请输入项目名称',
            'items.*.quantity.required' => '请输入数量',
            'items.*.quantity.min' => '数量必须大于 0',
            'items.*.unit_price.required' => '请输入单价',
            'items.*.unit_price.min' => '单价不能小于 0',
            'items.*.service_category.in' => '服务类别不正确',
        ];
    }
}

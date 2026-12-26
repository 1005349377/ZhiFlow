<?php

namespace App\Http\Requests\Contract;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContractRequest extends FormRequest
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
            'customer_id' => [
                'required', 'integer',
                Rule::exists('customers', 'id')->where('tenant_id', $tenantId),
            ],
            'quote_id' => [
                'nullable', 'integer',
                Rule::exists('quotes', 'id')->where('tenant_id', $tenantId),
            ],
            'name' => ['required', 'string', 'max:200'],
            'sign_date' => ['nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'owner_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'remark' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.service_item_id' => [
                'nullable', 'integer',
                Rule::exists('service_items', 'id')->where('tenant_id', $tenantId),
            ],
            'items.*.item_name' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => '请选择客户',
            'customer_id.exists' => '所选客户不存在',
            'quote_id.exists' => '所选报价单不存在',
            'name.required' => '请输入合同名称',
            'end_date.after_or_equal' => '结束日期不能早于开始日期',
            'owner_user_id.exists' => '所选负责人不存在',
            'department_id.exists' => '所选部门不存在',
            'items.required' => '请至少添加一条合同明细',
            'items.min' => '请至少添加一条合同明细',
            'items.*.service_item_id.exists' => '所选服务项目不存在',
            'items.*.item_name.required' => '请输入项目名称',
            'items.*.quantity.required' => '请输入数量',
            'items.*.quantity.min' => '数量必须大于 0',
            'items.*.unit_price.required' => '请输入单价',
            'items.*.unit_price.min' => '单价不能小于 0',
        ];
    }
}

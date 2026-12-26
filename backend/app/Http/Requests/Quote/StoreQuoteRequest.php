<?php

namespace App\Http\Requests\Quote;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuoteRequest extends FormRequest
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
            'opportunity_id' => [
                'nullable', 'integer',
                Rule::exists('opportunities', 'id')->where('tenant_id', $tenantId),
            ],
            'quote_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quote_date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'remark' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.service_item_id' => ['nullable', 'integer', 'min:1'],
            'items.*.item_name' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.remark' => ['nullable', 'string', 'max:255'],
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
            'opportunity_id.exists' => '所选商机不存在',
            'quote_date.required' => '请选择报价日期',
            'valid_until.after_or_equal' => '有效期不能早于报价日期',
            'items.required' => '请至少添加一条报价明细',
            'items.min' => '请至少添加一条报价明细',
            'items.*.item_name.required' => '请输入明细项目名称',
            'items.*.quantity.required' => '请输入数量',
            'items.*.quantity.min' => '数量必须大于 0',
            'items.*.unit_price.required' => '请输入单价',
            'items.*.unit_price.min' => '单价不能小于 0',
        ];
    }
}

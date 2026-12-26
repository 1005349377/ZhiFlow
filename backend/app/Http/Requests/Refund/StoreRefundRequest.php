<?php

namespace App\Http\Requests\Refund;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRefundRequest extends FormRequest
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
            'payment_id' => [
                'required', 'integer',
                Rule::exists('payments', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment_id.required' => '请选择原收款记录',
            'payment_id.exists' => '所选收款记录不存在',
            'amount.required' => '请输入退款金额',
            'amount.min' => '退款金额必须大于 0',
            'amount.max' => '退款金额超出允许范围',
            'reason.required' => '请填写退款原因',
        ];
    }
}

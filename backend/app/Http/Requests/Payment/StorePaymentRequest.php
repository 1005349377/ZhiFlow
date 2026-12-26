<?php

namespace App\Http\Requests\Payment;

use App\Enums\PaymentMethod;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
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
            'order_id' => [
                'nullable', 'integer',
                Rule::exists('orders', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'payment_method' => ['required', Rule::in(array_column(PaymentMethod::cases(), 'value'))],
            'paid_at' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'remark' => ['nullable', 'string', 'max:5000'],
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
            'order_id.exists' => '所选订单不存在',
            'amount.required' => '请输入收款金额',
            'amount.min' => '收款金额必须大于 0',
            'amount.max' => '收款金额超出允许范围',
            'payment_method.required' => '请选择收款方式',
            'payment_method.in' => '收款方式不正确',
            'paid_at.required' => '请选择收款时间',
            'paid_at.date' => '收款时间格式不正确',
        ];
    }
}

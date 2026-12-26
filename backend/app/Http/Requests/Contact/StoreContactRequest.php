<?php

namespace App\Http\Requests\Contact;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContactRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'wechat' => ['nullable', 'string', 'max:100'],
            'is_primary' => ['nullable', 'boolean'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => '请选择所属客户',
            'customer_id.exists' => '所属客户不存在',
            'name.required' => '请输入联系人姓名',
            'email.email' => '邮箱格式不正确',
        ];
    }
}

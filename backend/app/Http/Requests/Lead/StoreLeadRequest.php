<?php

namespace App\Http\Requests\Lead;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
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
            'company_name' => ['required', 'string', 'max:200'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'source' => ['nullable', 'string', 'max:50'],
            'demand' => ['nullable', 'string', 'max:5000'],
            'owner_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'company_name.required' => '请输入线索名称/公司',
            'company_name.max' => '线索名称不能超过 200 个字符',
            'email.email' => '邮箱格式不正确',
            'owner_user_id.exists' => '所选负责人不存在',
            'department_id.exists' => '所选部门不存在',
        ];
    }
}

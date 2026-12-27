<?php

namespace App\Http\Requests\Customer;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:200'],
            'customer_type' => ['required', Rule::in(['company', 'individual'])],
            'source' => ['nullable', 'string', 'max:50'],
            'industry' => ['nullable', 'string', 'max:100'],
            'credit_code' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'province' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'province_code' => ['nullable', 'string', 'max:20', Rule::exists('regions', 'code')->where('level', 'province')],
            'city_code' => ['nullable', 'string', 'max:20', Rule::exists('regions', 'code')->where('level', 'city')],
            'district_code' => ['nullable', 'string', 'max:20', Rule::exists('regions', 'code')->where('level', 'district')],
            'address' => ['nullable', 'string', 'max:255'],
            'owner_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'level' => ['nullable', 'string', 'max:20'],
            'remark' => ['nullable', 'string', 'max:5000'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => [
                'integer',
                Rule::exists('customer_tags', 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '请输入客户名称',
            'name.max' => '客户名称不能超过 200 个字符',
            'customer_type.required' => '请选择客户类型',
            'customer_type.in' => '客户类型不正确',
            'email.email' => '邮箱格式不正确',
            'owner_user_id.exists' => '所选负责人不存在',
            'department_id.exists' => '所选部门不存在',
            'tag_ids.*.exists' => '所选客户标签不存在',
        ];
    }
}

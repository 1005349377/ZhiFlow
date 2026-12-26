<?php

namespace App\Http\Requests\Lead;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignLeadRequest extends FormRequest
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
            'action' => ['required', Rule::in(['assign', 'transfer', 'return'])],
            'to_user_id' => [
                'nullable', 'integer',
                'required_if:action,assign',
                'required_if:action,transfer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.required' => '请选择分配动作',
            'action.in' => '分配动作不正确',
            'to_user_id.required_if' => '请选择目标负责人',
            'to_user_id.exists' => '所选负责人不存在',
        ];
    }
}

<?php

namespace App\Http\Requests\User;

use App\Enums\DataScope;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
        /** @var User|null $user */
        $user = $this->route('user');
        $userId = $user instanceof User ? $user->id : null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'nullable', 'required_without:phone', 'email', 'max:190',
                Rule::unique('users', 'email')->where('tenant_id', $tenantId)->ignore($userId),
            ],
            'phone' => [
                'nullable', 'required_without:email', 'string', 'max:30',
                Rule::unique('users', 'phone')->where('tenant_id', $tenantId)->ignore($userId),
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:64'],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'data_scope' => ['required', Rule::in(array_column(DataScope::cases(), 'value'))],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => [
                'integer',
                Rule::exists('roles', 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '请输入员工姓名',
            'email.required_without' => '邮箱与手机号至少填写一项',
            'phone.required_without' => '邮箱与手机号至少填写一项',
            'email.unique' => '该邮箱已存在',
            'phone.unique' => '该手机号已存在',
            'password.min' => '密码长度不能少于 8 位',
            'data_scope.required' => '请选择数据范围',
        ];
    }
}

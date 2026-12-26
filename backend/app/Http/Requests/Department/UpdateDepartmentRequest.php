<?php

namespace App\Http\Requests\Department;

use App\Models\Department;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends FormRequest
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
        /** @var Department|null $department */
        $department = $this->route('department');
        $departmentId = $department instanceof Department ? $department->id : null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('departments', 'code')->where('tenant_id', $tenantId)->ignore($departmentId),
            ],
            'parent_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'leader_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '请输入部门名称',
            'code.required' => '请输入部门编码',
            'code.regex' => '部门编码仅支持字母、数字、下划线和短横线',
            'code.unique' => '部门编码已存在',
            'status.required' => '请选择状态',
        ];
    }
}

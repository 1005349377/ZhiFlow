<?php

namespace App\Http\Requests\Dictionary;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDictionaryRequest extends FormRequest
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
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('dictionaries', 'code')->where('tenant_id', $tenantId),
            ],
            'name' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'remark' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => '请输入字典编码',
            'code.regex' => '字典编码需以小写字母开头，仅支持小写字母、数字和下划线',
            'code.unique' => '字典编码已存在',
            'name.required' => '请输入字典名称',
            'status.required' => '请选择状态',
        ];
    }
}

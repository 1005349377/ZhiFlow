<?php

namespace App\Http\Requests\OpportunityStage;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOpportunityStageRequest extends FormRequest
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
                'required', 'string', 'max:30', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('opportunity_stages', 'code')->where('tenant_id', $tenantId),
            ],
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('opportunity_stages', 'name')->where('tenant_id', $tenantId),
            ],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_won' => ['nullable', 'boolean'],
            'is_lost' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(['active', 'disabled'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => '请输入阶段编码',
            'code.regex' => '阶段编码需以小写字母开头，仅包含小写字母、数字和下划线',
            'code.unique' => '阶段编码已存在',
            'name.required' => '请输入阶段名称',
            'name.unique' => '阶段名称已存在',
            'status.in' => '阶段状态不正确',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if ($this->boolean('is_won') && $this->boolean('is_lost')) {
                    $validator->errors()->add('is_lost', '阶段不能同时标记为赢单与输单');
                }
            },
        ];
    }
}

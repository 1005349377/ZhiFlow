<?php

namespace App\Http\Requests\Opportunity;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeOpportunityStageRequest extends FormRequest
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
            'stage' => [
                'required', 'string', 'max:30',
                Rule::exists('opportunity_stages', 'code')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active'),
            ],
            'lost_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stage.required' => '请选择商机阶段',
            'stage.exists' => '所选商机阶段不存在或已停用',
        ];
    }
}

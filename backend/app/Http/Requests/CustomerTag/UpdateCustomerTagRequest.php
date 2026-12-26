<?php

namespace App\Http\Requests\CustomerTag;

use App\Models\CustomerTag;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerTagRequest extends FormRequest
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
        $tag = $this->route('customerTag');
        $tagId = $tag instanceof CustomerTag ? $tag->id : $tag;

        return [
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('customer_tags', 'name')->where('tenant_id', $tenantId)->ignore($tagId),
            ],
            'color' => ['nullable', Rule::in(['primary', 'info', 'success', 'warning', 'danger', 'neutral'])],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'status' => ['nullable', Rule::in(['active', 'disabled'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '请输入标签名称',
            'name.unique' => '标签名称已存在',
            'color.in' => '标签颜色不正确',
            'status.in' => '标签状态不正确',
        ];
    }
}

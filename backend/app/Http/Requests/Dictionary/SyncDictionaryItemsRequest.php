<?php

namespace App\Http\Requests\Dictionary;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncDictionaryItemsRequest extends FormRequest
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
        return [
            'items' => ['required', 'array', 'max:200'],
            'items.*.value' => ['required', 'string', 'max:100', 'distinct'],
            'items.*.label' => ['required', 'string', 'max:100'],
            'items.*.sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'items.*.status' => ['nullable', Rule::in(['active', 'disabled'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => '请提交字典项',
            'items.*.value.required' => '字典项值不能为空',
            'items.*.value.distinct' => '字典项值不能重复',
            'items.*.label.required' => '字典项名称不能为空',
        ];
    }
}

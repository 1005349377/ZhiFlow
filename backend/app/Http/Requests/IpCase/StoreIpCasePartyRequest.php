<?php

namespace App\Http\Requests\IpCase;

use App\Enums\IpCasePartyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIpCasePartyRequest extends FormRequest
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
            'party_type' => ['required', Rule::in(array_column(IpCasePartyType::cases(), 'value'))],
            'name' => ['required', 'string', 'max:200'],
            'identifier' => ['nullable', 'string', 'max:100'],
            'contact_info' => ['nullable', 'string', 'max:500'],
            'remark' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'party_type.required' => '请选择主体类型',
            'party_type.in' => '主体类型不正确',
            'name.required' => '请输入主体名称',
        ];
    }
}

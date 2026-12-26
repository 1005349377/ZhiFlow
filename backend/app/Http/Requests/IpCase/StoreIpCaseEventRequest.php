<?php

namespace App\Http\Requests\IpCase;

use App\Enums\IpCaseEventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIpCaseEventRequest extends FormRequest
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
            'event_type' => ['required', Rule::in(array_column(IpCaseEventType::cases(), 'value'))],
            'event_date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:200'],
            'content' => ['nullable', 'string', 'max:5000'],
            'next_deadline_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_type.required' => '请选择事件类型',
            'event_type.in' => '事件类型不正确',
            'event_date.required' => '请选择事件日期',
            'title.required' => '请输入事件标题',
            'next_deadline_at.date' => '下一期限时间格式不正确',
        ];
    }
}

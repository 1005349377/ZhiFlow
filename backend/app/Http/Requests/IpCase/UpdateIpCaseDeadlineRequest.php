<?php

namespace App\Http\Requests\IpCase;

use Illuminate\Foundation\Http\FormRequest;

class UpdateIpCaseDeadlineRequest extends FormRequest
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
            'next_deadline_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'next_deadline_at.date' => '下一期限时间格式不正确',
        ];
    }
}

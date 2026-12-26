<?php

namespace App\Http\Requests\IpCase;

use App\Enums\ServiceCategory;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIpCaseRequest extends FormRequest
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
            'case_type' => ['required', Rule::in(array_column(ServiceCategory::cases(), 'value'))],
            'customer_id' => [
                'required', 'integer',
                Rule::exists('customers', 'id')->where('tenant_id', $tenantId),
            ],
            'order_id' => [
                'nullable', 'integer',
                Rule::exists('orders', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            ],
            'order_item_id' => [
                'nullable', 'integer',
                Rule::exists('order_items', 'id')->where('tenant_id', $tenantId),
            ],
            'case_name' => ['required', 'string', 'max:200'],
            'applicant_name' => ['nullable', 'string', 'max:200'],
            'application_no' => ['nullable', 'string', 'max:100'],
            'category_or_class' => ['nullable', 'string', 'max:100'],
            'jurisdiction' => ['nullable', 'string', 'max:100'],
            'filing_date' => ['nullable', 'date'],
            'handler_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'owner_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'next_deadline_at' => ['nullable', 'date'],
            'remark' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'case_type.required' => '请选择案件类型',
            'case_type.in' => '案件类型不正确',
            'customer_id.required' => '请选择客户',
            'customer_id.exists' => '所选客户不存在',
            'order_id.exists' => '所选订单不存在',
            'order_item_id.exists' => '所选订单明细不存在',
            'case_name.required' => '请输入案件名称',
            'filing_date.date' => '申请日期格式不正确',
            'handler_user_id.exists' => '所选经办人不存在',
            'owner_user_id.exists' => '所选负责人不存在',
            'department_id.exists' => '所选部门不存在',
            'next_deadline_at.date' => '下一期限时间格式不正确',
        ];
    }
}

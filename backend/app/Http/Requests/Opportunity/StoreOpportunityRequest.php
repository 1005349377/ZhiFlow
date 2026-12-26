<?php

namespace App\Http\Requests\Opportunity;

use App\Models\Contact;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOpportunityRequest extends FormRequest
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
            'customer_id' => [
                'required', 'integer',
                Rule::exists('customers', 'id')->where('tenant_id', $tenantId),
            ],
            'contact_id' => [
                'nullable', 'integer',
                Rule::exists('contacts', 'id')->where('tenant_id', $tenantId),
            ],
            'name' => ['required', 'string', 'max:200'],
            'service_type' => ['required', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'probability' => ['required', 'integer', 'min:0', 'max:100'],
            'stage' => [
                'nullable', 'string', 'max:30',
                Rule::exists('opportunity_stages', 'code')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active'),
            ],
            'expected_close_date' => ['nullable', 'date'],
            'owner_user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('tenant_id', $tenantId),
            ],
            'lost_reason' => ['nullable', 'string', 'max:1000'],
            'remark' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => '请选择客户',
            'customer_id.exists' => '所选客户不存在',
            'contact_id.exists' => '所选联系人不存在',
            'name.required' => '请输入商机名称',
            'service_type.required' => '请选择服务类型',
            'amount.required' => '请输入预计金额',
            'amount.min' => '预计金额不能小于 0',
            'probability.required' => '请输入赢单概率',
            'probability.min' => '赢单概率不能小于 0',
            'probability.max' => '赢单概率不能大于 100',
            'stage.exists' => '所选商机阶段不存在或已停用',
            'owner_user_id.exists' => '所选负责人不存在',
            'department_id.exists' => '所选部门不存在',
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
                $contactId = $this->input('contact_id');
                $customerId = $this->input('customer_id');
                if (! $contactId) {
                    return;
                }
                $exists = Contact::query()
                    ->where('tenant_id', app(TenantContext::class)->id())
                    ->where('id', $contactId)
                    ->where('customer_id', $customerId)
                    ->exists();
                if (! $exists) {
                    $validator->errors()->add('contact_id', '联系人不存在或不属于所选客户');
                }
            },
        ];
    }
}

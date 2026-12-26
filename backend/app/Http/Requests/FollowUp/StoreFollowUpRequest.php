<?php

namespace App\Http\Requests\FollowUp;

use App\Enums\FollowUpType;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFollowUpRequest extends FormRequest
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
                'nullable', 'integer', 'required_without_all:lead_id,opportunity_id',
                Rule::exists('customers', 'id')->where('tenant_id', $tenantId),
            ],
            'lead_id' => [
                'nullable', 'integer', 'required_without_all:customer_id,opportunity_id',
                Rule::exists('leads', 'id')->where('tenant_id', $tenantId),
            ],
            'opportunity_id' => [
                'nullable', 'integer', 'required_without_all:customer_id,lead_id',
                Rule::exists('opportunities', 'id')->where('tenant_id', $tenantId),
            ],
            'contact_id' => [
                'nullable', 'integer',
                Rule::exists('contacts', 'id')->where('tenant_id', $tenantId),
            ],
            'type' => ['required', Rule::in(array_column(FollowUpType::cases(), 'value'))],
            'content' => ['required', 'string', 'max:5000'],
            'next_follow_at' => ['nullable', 'date'],
            'result' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required_without_all' => '请至少关联一个客户、线索或商机',
            'lead_id.required_without_all' => '请至少关联一个客户、线索或商机',
            'opportunity_id.required_without_all' => '请至少关联一个客户、线索或商机',
            'customer_id.exists' => '关联客户不存在',
            'lead_id.exists' => '关联线索不存在',
            'opportunity_id.exists' => '关联商机不存在',
            'contact_id.exists' => '关联联系人不存在',
            'type.required' => '请选择跟进方式',
            'type.in' => '跟进方式不正确',
            'content.required' => '请输入跟进内容',
            'next_follow_at.date' => '下次跟进时间格式不正确',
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

                $tenantId = app(TenantContext::class)->id();
                $customerId = $this->input('customer_id');
                $opportunityId = $this->input('opportunity_id');
                $contactId = $this->input('contact_id');

                $opportunity = null;
                if ($opportunityId) {
                    $opportunity = Opportunity::query()
                        ->where('tenant_id', $tenantId)
                        ->find($opportunityId);

                    if ($opportunity && $customerId && (int) $opportunity->customer_id !== (int) $customerId) {
                        $validator->errors()->add('customer_id', '所选客户与商机所属客户不一致');

                        return;
                    }
                }

                if (! $contactId) {
                    return;
                }

                $effectiveCustomerId = $customerId ?: $opportunity?->customer_id;

                if (! $effectiveCustomerId) {
                    $validator->errors()->add('contact_id', '关联联系人时必须选择客户');

                    return;
                }

                $exists = Contact::query()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $contactId)
                    ->where('customer_id', $effectiveCustomerId)
                    ->exists();

                if (! $exists) {
                    $validator->errors()->add('contact_id', '联系人不存在或不属于所选客户');
                }
            },
        ];
    }
}

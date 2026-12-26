<?php

namespace Tests\Feature;

use App\Enums\DataScope;
use App\Models\Order;
use App\Models\OpportunityStage;
use App\Models\ServiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 关键业务闭环：线索 → 客户 → 商机 → 报价 → 合同 → 订单 → 案件 → 收款 → 退款 → 报表/导出
 */
class CriticalFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
        'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
        'leads.view', 'leads.create', 'leads.update', 'leads.assign', 'leads.status', 'leads.convert',
        'follow-ups.view', 'follow-ups.create',
        'opportunities.view', 'opportunities.create', 'opportunities.update', 'opportunities.stage',
        'opportunity-stages.view',
        'quotes.view', 'quotes.create', 'quotes.update', 'quotes.status',
        'service-items.view', 'service-items.manage',
        'contracts.view', 'contracts.create', 'contracts.update', 'contracts.status', 'contracts.attachments',
        'orders.view', 'orders.create', 'orders.update', 'orders.status', 'orders.generate_cases',
        'ip-cases.view', 'ip-cases.create', 'ip-cases.update', 'ip-cases.status', 'ip-cases.events', 'ip-cases.attachments',
        'payments.view', 'payments.create', 'payments.void',
        'refunds.view', 'refunds.create', 'refunds.approve', 'refunds.pay',
        'reports.view', 'reports.export',
        'audit-logs.view',
    ];

    public function test_full_business_flow_from_lead_to_refund_and_report(): void
    {
        $tenant = $this->makeTenant('t1');
        $sales = $this->makeDepartment($tenant, 'SALES');
        $user = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '全流程专员',
            'department_id' => $sales->id,
            'data_scope' => DataScope::Company,
        ]);

        OpportunityStage::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'code' => 'initial',
            'name' => '初步接洽',
            'sort' => 0,
            'is_won' => false,
            'is_lost' => false,
            'status' => 'active',
        ]);

        $serviceItem = ServiceItem::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'code' => 'TM-REG',
            'name' => '商标注册',
            'category' => 'trademark',
            'default_price' => 800,
            'status' => 'active',
        ]);

        $today = now()->toDateString();
        $dateFrom = now()->startOfYear()->toDateString();
        $dateTo = now()->toDateString();

        $this->actingAsUser($user);

        // 1. 线索 → 客户
        $lead = $this->postJson('/api/v1/leads', [
            'company_name' => '全流程客户有限公司',
            'contact_name' => '张经理',
            'phone' => '13800001111',
            'email' => 'zhang@example.test',
            'source' => 'referral',
            'demand' => '商标注册与查询',
            'owner_user_id' => $user->id,
        ])->assertStatus(201)->json('data');

        $customer = $this->postJson("/api/v1/leads/{$lead['id']}/convert")
            ->assertStatus(201)
            ->assertJsonPath('data.name', '全流程客户有限公司')
            ->json('data');

        // 2. 商机
        $opportunity = $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customer['id'],
            'name' => '全流程商标商机',
            'service_type' => 'trademark',
            'amount' => 1900,
            'probability' => 60,
            'stage' => 'initial',
            'expected_close_date' => $today,
            'owner_user_id' => $user->id,
        ])->assertStatus(201)->json('data');

        // 3. 报价 → 发送 → 接受
        $quote = $this->postJson('/api/v1/quotes', [
            'customer_id' => $customer['id'],
            'opportunity_id' => $opportunity['id'],
            'quote_date' => $today,
            'valid_until' => $today,
            'discount_amount' => 100,
            'items' => [
                ['item_name' => '商标注册', 'quantity' => 2, 'unit_price' => 800, 'discount' => 0],
                ['item_name' => '商标查询', 'quantity' => 1, 'unit_price' => 300, 'discount' => 0],
            ],
        ])->assertStatus(201)->json('data');

        $this->patchJson("/api/v1/quotes/{$quote['id']}/status", ['status' => 'sent'])
            ->assertOk()->assertJsonPath('data.status', 'sent');
        $this->patchJson("/api/v1/quotes/{$quote['id']}/status", ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        // 4. 合同 → 待签署 → 已签署
        $contract = $this->postJson('/api/v1/contracts', [
            'customer_id' => $customer['id'],
            'quote_id' => $quote['id'],
            'name' => '全流程商标代理合同',
            'sign_date' => $today,
            'start_date' => $today,
            'end_date' => $today,
            'items' => [
                [
                    'service_item_id' => $serviceItem->id,
                    'item_name' => '商标注册',
                    'quantity' => 2,
                    'unit_price' => 800,
                    'description' => '含官费与代理费',
                ],
                ['item_name' => '商标查询', 'quantity' => 1, 'unit_price' => 300],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('data.total_amount', '1900.00')
            ->json('data');

        $this->patchJson("/api/v1/contracts/{$contract['id']}/status", ['status' => 'pending'])
            ->assertOk();
        $this->patchJson("/api/v1/contracts/{$contract['id']}/status", ['status' => 'signed'])
            ->assertOk()->assertJsonPath('data.status', 'signed');

        // 5. 订单（由合同生成）→ 生成案件
        $order = $this->postJson('/api/v1/orders', [
            'contract_id' => $contract['id'],
            'order_date' => $today,
        ])->assertStatus(201)
            ->assertJsonPath('data.total_amount', '1900.00')
            ->assertJsonPath('data.received_amount', '0.00')
            ->json('data');

        $this->patchJson("/api/v1/orders/{$order['id']}/status", ['status' => 'in_progress'])
            ->assertOk();

        $generated = $this->postJson("/api/v1/orders/{$order['id']}/generate-cases")
            ->assertOk()
            ->assertJsonPath('data.generated_count', 2)
            ->assertJsonPath('data.skipped_count', 0)
            ->json('data');

        // 重复生成保持幂等
        $this->postJson("/api/v1/orders/{$order['id']}/generate-cases")
            ->assertOk()
            ->assertJsonPath('data.generated_count', 0)
            ->assertJsonPath('data.skipped_count', 2);

        // 6. 案件按状态机推进至完成
        $caseId = $generated['cases'][0]['id'];
        foreach (['preparing', 'submitted', 'in_review', 'completed'] as $status) {
            $this->patchJson("/api/v1/ip-cases/{$caseId}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('data.status', $status);
        }

        // 7. 收款登记 → 订单已收回写
        $payment = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer['id'],
            'order_id' => $order['id'],
            'amount' => 1900,
            'payment_method' => 'bank',
            'paid_at' => $today.' 10:00:00',
            'reference_no' => 'BANK-FLOW-001',
            'remark' => '全流程回款',
        ])->assertStatus(201)
            ->assertJsonPath('data.amount', '1900.00')
            ->assertJsonPath('data.refundable_amount', '1900.00')
            ->json('data');

        $this->assertSame('1900.00', (string) Order::query()->findOrFail($order['id'])->received_amount);

        // 8. 退款申请 → 审批 → 完成 → 订单已收回写
        $refund = $this->postJson('/api/v1/refunds', [
            'payment_id' => $payment['id'],
            'amount' => 300,
            'reason' => '客户减少一项服务',
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->json('data');

        $this->patchJson("/api/v1/refunds/{$refund['id']}/status", ['status' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->patchJson("/api/v1/refunds/{$refund['id']}/paid")
            ->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertSame('1600.00', (string) Order::query()->findOrFail($order['id'])->received_amount);

        // 9. 报表统计与导出
        $summary = $this->getJson("/api/v1/reports/summary?date_from={$dateFrom}&date_to={$dateTo}")
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $summary['customers']['total']);
        $this->assertSame(1, $summary['leads']['converted']);
        $this->assertSame(1, $summary['opportunities']['count']);
        $this->assertSame(1, $summary['contracts']['signed_count']);
        $this->assertSame(1, $summary['orders']['count']);
        $this->assertSame('1900.00', $summary['finance']['payment_total']);
        $this->assertSame('300.00', $summary['finance']['refund_paid_total']);
        $this->assertSame('1600.00', $summary['finance']['net_received']);
        $this->assertSame(2, $summary['cases']['total']);

        $export = $this->get("/api/v1/reports/export?type=payments&date_from={$dateFrom}&date_to={$dateTo}");
        $export->assertOk();
        $content = $export->streamedContent();
        $this->assertStringContainsString($payment['payment_no'], $content);
        $this->assertStringContainsString('全流程客户有限公司', $content);

        // 10. 关键操作审计留痕
        foreach ([
            'lead.converted',
            'opportunity.created',
            'quote.status_changed',
            'contract.status_changed',
            'order.cases_generated',
            'ip_case.status_changed',
            'payment.created',
            'refund.approved',
            'refund.paid',
            'report.exported',
        ] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action]);
        }
    }
}

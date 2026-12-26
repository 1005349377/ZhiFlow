<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentRefundTest extends TestCase
{
    use RefreshDatabase;

    private const FINANCE_PERMISSIONS = [
        'payments.view', 'payments.create', 'payments.void',
        'refunds.view', 'refunds.create', 'refunds.approve', 'refunds.pay',
        'reports.view', 'reports.export',
    ];

    private const SALES_PERMISSIONS = [
        'customers.view', 'orders.view',
        'payments.view', 'payments.create',
        'refunds.view', 'refunds.create',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $sales = $this->makeDepartment($tenant, 'SALES');

        $finance = $this->makeUserWithPermissions($tenant, self::FINANCE_PERMISSIONS, [
            'name' => '财务专员', 'department_id' => $sales->id, 'data_scope' => DataScope::Company,
        ]);
        $manager = $this->makeUserWithPermissions($tenant, self::SALES_PERMISSIONS, [
            'name' => '销售经理', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfAndSubordinates,
        ]);
        $salesA = $this->makeUserWithPermissions($tenant, self::SALES_PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $salesB = $this->makeUserWithPermissions($tenant, self::SALES_PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);

        return compact('tenant', 'sales', 'finance', 'manager', 'salesA', 'salesB');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeCustomer(Tenant $tenant, array $attributes = []): Customer
    {
        return Customer::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'customer_no' => 'KH-'.uniqid(),
            'name' => '客户 '.uniqid(),
            'customer_type' => CustomerType::Company,
            'status' => CustomerStatus::Active,
            'level' => 'normal',
        ], $attributes));
    }

    private function makeOrder(Tenant $tenant, Customer $customer, int $ownerId, int $departmentId, float $total = 1000, OrderStatus $status = OrderStatus::Pending): Order
    {
        return Order::query()->create([
            'tenant_id' => $tenant->id,
            'order_no' => 'DD-'.uniqid(),
            'customer_id' => $customer->id,
            'order_date' => '2026-12-26',
            'total_amount' => $total,
            'received_amount' => 0,
            'status' => $status,
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentPayload(int $customerId, ?int $orderId, float $amount = 600): array
    {
        return [
            'customer_id' => $customerId,
            'order_id' => $orderId,
            'amount' => $amount,
            'payment_method' => 'bank',
            'paid_at' => '2026-12-26 10:00:00',
            'reference_no' => 'BANK-20261226-001',
            'remark' => '首笔回款',
        ];
    }

    public function test_payment_create_updates_order_received_and_audited(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $order = $this->makeOrder($f['tenant'], $customer, $f['salesA']->id, $f['sales']->id, 1000);
        $cancelledOrder = $this->makeOrder($f['tenant'], $customer, $f['salesA']->id, $f['sales']->id, 500, OrderStatus::Cancelled);

        $this->actingAsUser($f['finance']);

        $created = $this->postJson('/api/v1/payments', $this->paymentPayload($customer->id, $order->id, 600))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.payment_method', 'bank')
            ->assertJsonPath('data.amount', '600.00')
            ->assertJsonPath('data.refundable_amount', '600.00')
            ->assertJsonPath('data.refunded_amount', '0.00')
            ->assertJsonPath('data.order.id', $order->id)
            ->assertJsonPath('data.receiver.name', '财务专员');

        $this->assertMatchesRegularExpression('/^SK-\d{4}-0001$/', $created->json('data.payment_no'));
        $this->assertSame('600.00', (string) $order->fresh()->received_amount);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'payment.created',
            'subject_id' => $created->json('data.id'),
        ]);

        // 无订单收款不影响订单已收金额
        $this->postJson('/api/v1/payments', $this->paymentPayload($customer->id, null, 300))
            ->assertStatus(201)
            ->assertJsonPath('data.order_id', null);
        $this->assertSame('600.00', (string) $order->fresh()->received_amount);

        // 订单不属于所选客户
        $otherCustomer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $this->postJson('/api/v1/payments', $this->paymentPayload($otherCustomer->id, $order->id, 100))
            ->assertStatus(422)
            ->assertJsonPath('code', 'ORDER_CUSTOMER_MISMATCH');

        // 已取消订单不能登记收款
        $this->postJson('/api/v1/payments', $this->paymentPayload($customer->id, $cancelledOrder->id, 100))
            ->assertStatus(422)
            ->assertJsonPath('code', 'ORDER_CANCELLED');

        // 金额校验
        $this->postJson('/api/v1/payments', $this->paymentPayload($customer->id, $order->id, 0))
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // 列表筛选与金额字段
        $this->getJson('/api/v1/payments?keyword=SK-&status=confirmed')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/payments/{$created->json('data.id')}")
            ->assertOk()
            ->assertJsonPath('data.payment_no', $created->json('data.payment_no'))
            ->assertJsonCount(0, 'data.refunds');
    }

    public function test_refund_flow_balance_and_order_received(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $order = $this->makeOrder($f['tenant'], $customer, $f['salesA']->id, $f['sales']->id, 1000);

        $this->actingAsUser($f['finance']);
        $payment = $this->postJson('/api/v1/payments', $this->paymentPayload($customer->id, $order->id, 1000))
            ->assertStatus(201)->json('data');
        $this->assertSame('1000.00', (string) $order->fresh()->received_amount);

        // 销售人员可为可见订单申请退款
        $this->actingAsUser($f['salesA']);
        $refund = $this->postJson('/api/v1/refunds', [
            'payment_id' => $payment['id'],
            'amount' => 400,
            'reason' => '客户减少一项服务',
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount', '400.00')
            ->assertJsonPath('data.requester.name', '销售A')
            ->assertJsonPath('data.order.id', $order->id)
            ->json('data');

        $this->assertMatchesRegularExpression('/^TK-\d{4}-0001$/', $refund['refund_no']);

        // 待审批退款占用可退余额，超额申请被拒绝
        $this->getJson("/api/v1/payments/{$payment['id']}")
            ->assertOk()
            ->assertJsonPath('data.reserved_refund_amount', '400.00')
            ->assertJsonPath('data.refunded_amount', '0.00')
            ->assertJsonPath('data.refundable_amount', '600.00');

        $this->postJson('/api/v1/refunds', [
            'payment_id' => $payment['id'],
            'amount' => 700,
            'reason' => '超额申请',
        ])->assertStatus(422)->assertJsonPath('code', 'REFUND_EXCEEDS_BALANCE');

        // 普通销售无审批权限
        $this->patchJson("/api/v1/refunds/{$refund['id']}/status", ['status' => 'approved'])
            ->assertStatus(403);

        // 财务审批通过
        $this->actingAsUser($f['finance']);
        $this->patchJson("/api/v1/refunds/{$refund['id']}/status", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.approver.name', '财务专员');
        $this->assertDatabaseHas('audit_logs', ['action' => 'refund.approved', 'subject_id' => $refund['id']]);

        // 未批准前不能登记退款完成
        $this->actingAsUser($f['salesA']);
        $this->postJson('/api/v1/refunds', [
            'payment_id' => $payment['id'],
            'amount' => 600,
            'reason' => '剩余款项退款',
        ])->assertStatus(201)->assertJsonPath('data.status', 'pending');

        $this->actingAsUser($f['finance']);
        $this->patchJson("/api/v1/refunds/{$refund['id']}/paid")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');
        $this->assertNotNull(Refund::query()->find($refund['id'])->refunded_at);
        $this->assertSame('600.00', (string) $order->fresh()->received_amount);
        $this->assertDatabaseHas('audit_logs', ['action' => 'refund.paid', 'subject_id' => $refund['id']]);

        // 存在未驳回退款时不能作废原收款
        $this->patchJson("/api/v1/payments/{$payment['id']}/void")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PAYMENT_HAS_REFUNDS');

        // 驳回第二笔退款释放余额，但仍存在已退款记录，不能作废收款
        $secondRefundId = Refund::query()->where('status', 'pending')->value('id');
        $this->patchJson("/api/v1/refunds/{$secondRefundId}/status", ['status' => 'rejected'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
        $this->assertDatabaseHas('audit_logs', ['action' => 'refund.rejected', 'subject_id' => $secondRefundId]);

        $this->getJson("/api/v1/payments/{$payment['id']}")
            ->assertOk()
            ->assertJsonPath('data.reserved_refund_amount', '400.00')
            ->assertJsonPath('data.refunded_amount', '400.00')
            ->assertJsonPath('data.refundable_amount', '600.00');

        $this->patchJson("/api/v1/payments/{$payment['id']}/void")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PAYMENT_HAS_REFUNDS');

        // 非法状态流转
        $this->patchJson("/api/v1/refunds/{$refund['id']}/status", ['status' => 'rejected'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'REFUND_STATUS_INVALID');

        // 无退款记录的收款可作废，重复作废被拒绝
        $secondPayment = $this->postJson('/api/v1/payments', $this->paymentPayload($customer->id, $order->id, 200))
            ->assertStatus(201)->json('data');
        $this->assertSame('800.00', (string) $order->fresh()->received_amount);

        $this->patchJson("/api/v1/payments/{$secondPayment['id']}/void")
            ->assertOk()
            ->assertJsonPath('data.status', 'voided');
        $this->assertSame('600.00', (string) $order->fresh()->received_amount);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.voided', 'subject_id' => $secondPayment['id']]);

        $this->patchJson("/api/v1/payments/{$secondPayment['id']}/void")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PAYMENT_STATUS_INVALID');

        // 作废收款不能申请退款
        $this->postJson('/api/v1/refunds', [
            'payment_id' => $secondPayment['id'],
            'amount' => 100,
            'reason' => '作废后申请',
        ])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_NOT_REFUNDABLE');

        // 未批准的退款不能登记完成
        $this->actingAsUser($f['salesA']);
        $pendingRefund = $this->postJson('/api/v1/refunds', [
            'payment_id' => $payment['id'],
            'amount' => 100,
            'reason' => '新申请',
        ])->assertStatus(201)->json('data');

        $this->actingAsUser($f['finance']);
        $this->patchJson("/api/v1/refunds/{$pendingRefund['id']}/paid")
            ->assertStatus(422)
            ->assertJsonPath('code', 'REFUND_STATUS_INVALID');
    }

    public function test_payment_refund_permissions_data_scope_and_tenant_isolation(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'name' => '客户B', 'owner_user_id' => $f['salesB']->id, 'department_id' => $f['sales']->id,
        ]);
        $orderA = $this->makeOrder($f['tenant'], $customerA, $f['salesA']->id, $f['sales']->id, 1000);
        $orderB = $this->makeOrder($f['tenant'], $customerB, $f['salesB']->id, $f['sales']->id, 800);

        $this->actingAsUser($f['salesA']);
        $paymentA = $this->postJson('/api/v1/payments', $this->paymentPayload($customerA->id, $orderA->id, 500))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesB']);
        $paymentB = $this->postJson('/api/v1/payments', $this->paymentPayload($customerB->id, $orderB->id, 400))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $paymentA['id']);
        $this->getJson("/api/v1/payments/{$paymentB['id']}")->assertStatus(403);
        $this->postJson('/api/v1/payments', $this->paymentPayload($customerB->id, $orderB->id, 100))
            ->assertStatus(403);
        $this->patchJson("/api/v1/payments/{$paymentA['id']}/void")->assertStatus(403);

        // 选项接口按数据范围返回
        $options = $this->getJson('/api/v1/payments/options')->assertOk();
        $this->assertSame([$customerA->id], array_column($options->json('data.customers'), 'id'));
        $this->assertSame([$orderA->id], array_column($options->json('data.orders'), 'id'));

        // 退款数据范围跟随原收款
        $refundA = $this->postJson('/api/v1/refunds', [
            'payment_id' => $paymentA['id'],
            'amount' => 100,
            'reason' => '部分退款',
        ])->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesB']);
        $this->getJson('/api/v1/refunds')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/refunds/{$refundA['id']}")->assertStatus(403);
        $this->postJson('/api/v1/refunds', [
            'payment_id' => $paymentA['id'],
            'amount' => 50,
            'reason' => '越权申请',
        ])->assertStatus(403);

        // 经理数据范围为本人及下属，可见两人数据
        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/refunds')->assertOk()->assertJsonPath('meta.total', 1);

        // 跨租户访问返回 404 / 校验失败
        $otherTenant = $this->makeTenant('t2');
        $otherDept = $this->makeDepartment($otherTenant, 'OTHER');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherOwner = $this->makeUser($otherTenant);
        $otherOrder = $this->makeOrder($otherTenant, $otherCustomer, $otherOwner->id, $otherDept->id, 300);
        $otherPayment = Payment::query()->create([
            'tenant_id' => $otherTenant->id,
            'payment_no' => 'SK-2026-9999',
            'customer_id' => $otherCustomer->id,
            'order_id' => $otherOrder->id,
            'amount' => 100,
            'payment_method' => 'cash',
            'paid_at' => '2026-12-26 09:00:00',
            'status' => 'confirmed',
            'received_by' => $otherOwner->id,
        ]);
        $otherRefund = Refund::query()->create([
            'tenant_id' => $otherTenant->id,
            'refund_no' => 'TK-2026-9999',
            'payment_id' => $otherPayment->id,
            'order_id' => $otherOrder->id,
            'amount' => 50,
            'reason' => '其他租户退款',
            'status' => 'pending',
            'requested_by' => $otherOwner->id,
        ]);

        $this->actingAsUser($f['finance']);
        $this->getJson("/api/v1/payments/{$otherPayment->id}")->assertStatus(404);
        $this->patchJson("/api/v1/payments/{$otherPayment->id}/void")->assertStatus(404);
        $this->getJson("/api/v1/refunds/{$otherRefund->id}")->assertStatus(404);
        $this->patchJson("/api/v1/refunds/{$otherRefund->id}/status", ['status' => 'approved'])->assertStatus(404);
        $this->postJson('/api/v1/refunds', [
            'payment_id' => $otherPayment->id,
            'amount' => 10,
            'reason' => '跨租户',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 无权限用户
        $noPermission = $this->makeUser($f['tenant']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/payments')->assertStatus(403);
        $this->getJson('/api/v1/payments/options')->assertStatus(403);
        $this->getJson('/api/v1/refunds')->assertStatus(403);
        $this->getJson('/api/v1/reports/summary')->assertStatus(403);
        $this->getJson('/api/v1/reports/export?type=payments')->assertStatus(403);
    }
}

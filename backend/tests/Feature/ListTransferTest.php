<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\OrderStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerTag;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ListExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ListTransferTest extends TestCase
{
    use RefreshDatabase;

    private const ALL_PERMISSIONS = [
        'customers.view', 'customers.create',
        'contacts.view', 'contacts.create',
        'customer-tags.view', 'customer-tags.manage',
        'leads.view', 'leads.create',
        'follow-ups.view', 'follow-ups.create',
        'opportunities.view', 'opportunities.create',
        'opportunity-stages.view', 'opportunity-stages.manage',
        'quotes.view',
        'service-items.view', 'service-items.manage',
        'contracts.view', 'orders.view', 'ip-cases.view', 'payments.view', 'refunds.view',
        'customers.export', 'customers.import',
        'contacts.export', 'contacts.import',
        'customer-tags.export', 'customer-tags.import',
        'leads.export', 'leads.import',
        'follow-ups.export', 'follow-ups.import',
        'opportunities.export', 'opportunities.import',
        'opportunity-stages.export', 'opportunity-stages.import',
        'quotes.export',
        'service-items.export', 'service-items.import',
        'contracts.export', 'orders.export', 'ip-cases.export', 'payments.export', 'refunds.export',
    ];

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

    private function csv(string $content, string $name = 'import.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "\xEF\xBB\xBF".$content);
    }

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $sales = $this->makeDepartment($tenant, 'SALES');
        $admin = $this->makeUserWithPermissions($tenant, self::ALL_PERMISSIONS, [
            'name' => '管理员',
            'department_id' => $sales->id,
            'data_scope' => DataScope::Company,
        ]);
        $salesA = $this->makeUserWithPermissions($tenant, self::ALL_PERMISSIONS, [
            'name' => '销售A',
            'department_id' => $sales->id,
            'data_scope' => DataScope::SelfOnly,
        ]);
        $salesB = $this->makeUserWithPermissions($tenant, self::ALL_PERMISSIONS, [
            'name' => '销售B',
            'department_id' => $sales->id,
            'data_scope' => DataScope::SelfOnly,
        ]);

        return compact('tenant', 'sales', 'admin', 'salesA', 'salesB');
    }

    public function test_customer_export_applies_filters_data_scope_and_permission(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A',
            'owner_user_id' => $f['salesA']->id,
            'department_id' => $f['sales']->id,
            'phone' => '13800000001',
        ]);
        $this->makeCustomer($f['tenant'], [
            'name' => '客户B',
            'owner_user_id' => $f['salesB']->id,
            'department_id' => $f['sales']->id,
            'phone' => '13800000002',
        ]);

        $this->actingAsUser($f['salesA']);
        $response = $this->get('/api/v1/customers/export');
        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        $content = $response->streamedContent();
        $this->assertStringContainsString('客户编号,客户名称,客户类型', $content);
        $this->assertStringContainsString($customerA->customer_no, $content);
        $this->assertStringContainsString('客户A', $content);
        $this->assertStringNotContainsString('客户B', $content);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.exported']);

        // 筛选条件生效
        $filtered = $this->get('/api/v1/customers/export?keyword=不存在');
        $filtered->assertOk();
        $filteredContent = $filtered->streamedContent();
        $this->assertStringContainsString('客户名称', $filteredContent);
        $this->assertStringNotContainsString('客户A', $filteredContent);

        // 无导出权限
        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限', 'data_scope' => DataScope::SelfOnly]);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/customers/export')->assertStatus(403);

        // 只有查看权限、没有独立导出权限时不能导出
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['customers.view'], [
            'name' => '仅查看客户',
            'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->getJson('/api/v1/customers/export')->assertStatus(403);

        // 拥有独立导出权限即可导出，无需额外查看权限
        $exporter = $this->makeUserWithPermissions($f['tenant'], ['customers.export'], [
            'name' => '仅导出客户',
            'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($exporter);
        $exporterResponse = $this->get('/api/v1/customers/export');
        $exporterResponse->assertOk();
        $this->assertStringContainsString('客户A', $exporterResponse->streamedContent());
    }

    public function test_all_business_modules_export_and_complex_import_is_disabled(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['admin']);

        foreach (array_keys(ListExportService::MODULES) as $module) {
            $response = $this->get("/api/v1/{$module}/export");
            $response->assertOk();
            $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
            $this->assertNotSame('', trim($response->streamedContent()), "模块 {$module} 导出内容为空");
        }

        foreach (['quotes', 'contracts', 'orders', 'ip-cases', 'payments', 'refunds'] as $module) {
            $this->getJson("/api/v1/{$module}/import-template")->assertStatus(404);
            $importResponse = $this->post("/api/v1/{$module}/import", [
                'file' => $this->csv("a,b\n1,2\n"),
            ]);
            $this->assertContains($importResponse->status(), [404, 405]);
        }
    }

    public function test_payment_and_order_export_contains_calculated_amounts(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['admin']->id,
            'department_id' => $f['sales']->id,
        ]);
        $order = Order::query()->create([
            'tenant_id' => $f['tenant']->id,
            'order_no' => 'DD-TEST-001',
            'customer_id' => $customer->id,
            'order_date' => '2026-12-20',
            'total_amount' => 1000,
            'received_amount' => 300,
            'status' => OrderStatus::InProgress,
            'owner_user_id' => $f['admin']->id,
            'department_id' => $f['sales']->id,
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $f['tenant']->id,
            'payment_no' => 'SK-TEST-001',
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'amount' => 400,
            'payment_method' => 'bank',
            'paid_at' => '2026-12-21 10:00:00',
            'status' => 'confirmed',
            'received_by' => $f['admin']->id,
        ]);
        Refund::query()->create([
            'tenant_id' => $f['tenant']->id,
            'refund_no' => 'TK-TEST-001',
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'amount' => 100,
            'reason' => '部分退款',
            'status' => 'pending',
            'requested_by' => $f['admin']->id,
        ]);

        $this->actingAsUser($f['admin']);

        $orders = $this->get('/api/v1/orders/export')->streamedContent();
        $this->assertStringContainsString('DD-TEST-001', $orders);
        $this->assertStringContainsString('1000.00', $orders);
        $this->assertStringContainsString('300.00', $orders);
        $this->assertStringContainsString('700.00', $orders);

        $payments = $this->get('/api/v1/payments/export')->streamedContent();
        $this->assertStringContainsString('SK-TEST-001', $payments);
        $this->assertStringContainsString('400.00', $payments);
        $this->assertStringContainsString('100.00', $payments);
        $this->assertStringContainsString('300.00', $payments);
    }

    public function test_import_template_and_customer_import_success(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['admin']);

        $template = $this->get('/api/v1/customers/import-template');
        $template->assertOk();
        $template->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $templateContent = $template->streamedContent();
        $this->assertStringContainsString('客户名称,客户类型,客户来源', $templateContent);
        $this->assertStringContainsString('负责人邮箱,标签,备注', $templateContent);

        $tag = CustomerTag::query()->create([
            'tenant_id' => $f['tenant']->id,
            'name' => '重点客户',
            'color' => 'danger',
            'sort' => 1,
            'status' => 'active',
        ]);
        $owner = $this->makeUser($f['tenant'], [
            'name' => '客户负责人',
            'email' => 'owner@example.test',
            'department_id' => $f['sales']->id,
        ]);

        $csv = implode("\n", [
            '客户名称,客户类型,客户来源,客户等级,行业,统一社会信用代码,电话,邮箱,省,市,区,地址,负责人邮箱,标签,备注',
            '导入客户甲,企业,官网,important,软件,91330000123456789X,13800000000,alpha@example.test,广东省,深圳市,南山区,科技园,owner@example.test,重点客户,导入备注',
            '导入客户乙,个人,,,,,,,,,,,,',
        ]);

        $response = $this->withHeader('Accept', 'application/json')->post('/api/v1/customers/import', [
            'file' => $this->csv($csv, 'customers.csv'),
        ]);

        $response->assertOk()->assertJsonPath('data.imported_count', 2);

        $customer = Customer::query()->where('name', '导入客户甲')->firstOrFail();
        $this->assertStringStartsWith('KH-', $customer->customer_no);
        $this->assertSame(CustomerType::Company, $customer->customer_type);
        $this->assertSame($owner->id, (int) $customer->owner_user_id);
        $this->assertSame($f['sales']->id, (int) $customer->department_id);
        $this->assertTrue($customer->tags()->where('customer_tags.id', $tag->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.created', 'subject_id' => $customer->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.imported']);
    }

    public function test_import_validation_is_all_or_nothing(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['admin']);

        $csv = implode("\n", [
            '客户名称,客户类型,客户来源,客户等级,行业,统一社会信用代码,电话,邮箱,省,市,区,地址,负责人邮箱,标签,备注',
            '合法客户,企业,,,,,,,,,,,,,',
            '非法客户,企业,,,,,,,,,,,not-an-email,,',
        ]);

        $response = $this->withHeader('Accept', 'application/json')->post('/api/v1/customers/import', [
            'file' => $this->csv($csv, 'customers.csv'),
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'IMPORT_VALIDATION_FAILED')
            ->assertJsonStructure(['errors' => ['第 3 行'], 'meta' => ['row_errors']]);

        $this->assertSame(0, Customer::query()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.import_failed']);

        // 表头不一致
        $badHeader = $this->withHeader('Accept', 'application/json')->post('/api/v1/customers/import', [
            'file' => $this->csv("错误列\n值\n", 'bad.csv'),
        ]);
        $badHeader->assertStatus(422)->assertJsonPath('code', 'IMPORT_VALIDATION_FAILED');
    }

    public function test_import_supported_modules_success(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['admin']);

        // 客户标签
        $this->withHeader('Accept', 'application/json')->post('/api/v1/customer-tags/import', [
            'file' => $this->csv("标签名称,颜色,排序,状态\nVIP客户,红色,10,启用\n", 'tags.csv'),
        ])->assertOk()->assertJsonPath('data.imported_count', 1);
        $this->assertDatabaseHas('customer_tags', ['name' => 'VIP客户', 'color' => 'danger', 'status' => 'active']);

        // 商机阶段
        $this->withHeader('Accept', 'application/json')->post('/api/v1/opportunity-stages/import', [
            'file' => $this->csv("阶段编码,阶段名称,排序,是否赢单,是否输单,状态\nlead_in,初步接洽,1,否,否,启用\nwon_stage,赢单,99,是,否,启用\n", 'stages.csv'),
        ])->assertOk()->assertJsonPath('data.imported_count', 2);
        $this->assertDatabaseHas('opportunity_stages', ['code' => 'won_stage', 'is_won' => true]);

        // 服务项目
        $this->withHeader('Accept', 'application/json')->post('/api/v1/service-items/import', [
            'file' => $this->csv("项目编码,项目名称,服务类别,默认价格,描述,状态\nTM-IMPORT,商标注册导入,商标,800.50,导入服务,启用\n", 'items.csv'),
        ])->assertOk()->assertJsonPath('data.imported_count', 1);
        $this->assertDatabaseHas('service_items', ['code' => 'TM-IMPORT', 'default_price' => 800.50]);

        $customer = $this->makeCustomer($f['tenant'], [
            'customer_no' => 'KH-IMPORT-001',
            'name' => '导入关联客户',
            'owner_user_id' => $f['admin']->id,
            'department_id' => $f['sales']->id,
        ]);

        // 联系人
        $this->withHeader('Accept', 'application/json')->post('/api/v1/contacts/import', [
            'file' => $this->csv("客户编号,联系人姓名,职位,电话,邮箱,微信,是否主要联系人,备注\nKH-IMPORT-001,张三,经理,13800000000,zhangsan@example.test,wx001,是,主要联系人\n", 'contacts.csv'),
        ])->assertOk()->assertJsonPath('data.imported_count', 1);
        $contact = Contact::query()->where('name', '张三')->firstOrFail();
        $this->assertTrue((bool) $contact->is_primary);
        $this->assertSame($customer->id, (int) $contact->customer_id);

        // 线索
        $this->withHeader('Accept', 'application/json')->post('/api/v1/leads/import', [
            'file' => $this->csv("线索名称/公司,联系人,电话,邮箱,来源,需求,负责人邮箱\n导入线索公司,李四,13900000000,lead@example.test,官网,需要商标注册,{$f['admin']->email}\n", 'leads.csv'),
        ])->assertOk()->assertJsonPath('data.imported_count', 1);
        $lead = Lead::query()->where('company_name', '导入线索公司')->firstOrFail();
        $this->assertStringStartsWith('XS-', $lead->lead_no);
        $this->assertSame($f['admin']->id, (int) $lead->owner_user_id);
        $this->assertTrue(LeadAssignment::query()->where('lead_id', $lead->id)->exists());

        // 商机
        $this->withHeader('Accept', 'application/json')->post('/api/v1/opportunities/import', [
            'file' => $this->csv("客户编号,商机名称,服务类型,预计金额,赢单概率,阶段编码,预计成交日期,负责人邮箱,联系人姓名,输单原因,备注\nKH-IMPORT-001,导入商机,商标服务,5000,60,lead_in,2027-01-01,{$f['admin']->email},张三,,导入备注\n", 'opps.csv'),
        ])->assertOk()->assertJsonPath('data.imported_count', 1);
        $opportunity = Opportunity::query()->where('name', '导入商机')->firstOrFail();
        $this->assertStringStartsWith('SJ-', $opportunity->opportunity_no);
        $this->assertSame('trademark', $opportunity->service_type);
        $this->assertSame('open', $opportunity->status?->value);
        $this->assertSame(60, $opportunity->probability);
        $this->assertSame($contact->id, (int) $opportunity->contact_id);

        // 跟进记录
        $this->withHeader('Accept', 'application/json')->post('/api/v1/follow-ups/import', [
            'file' => $this->csv("客户编号,线索编号,商机编号,联系人姓名,跟进方式,跟进内容,下次跟进时间,跟进结果\nKH-IMPORT-001,,,张三,电话沟通,首次沟通,2027-01-02 10:00:00,有意向\n", 'followups.csv'),
        ])->assertOk()->assertJsonPath('data.imported_count', 1);
        $followUp = FollowUp::query()->where('content', '首次沟通')->firstOrFail();
        $this->assertSame($customer->id, (int) $followUp->customer_id);
        $this->assertSame($contact->id, (int) $followUp->contact_id);
        $this->assertSame($f['admin']->id, (int) $followUp->user_id);
    }

    public function test_import_unique_validation_permission_and_tenant_scope(): void
    {
        $f = $this->makeFixture();
        CustomerTag::query()->create([
            'tenant_id' => $f['tenant']->id,
            'name' => '已存在标签',
            'color' => 'primary',
            'sort' => 0,
            'status' => 'active',
        ]);

        $this->actingAsUser($f['admin']);
        // 与已有数据重复 + 文件内重复
        $duplicate = $this->withHeader('Accept', 'application/json')->post('/api/v1/customer-tags/import', [
            'file' => $this->csv("标签名称,颜色,排序,状态\n已存在标签,蓝色,1,启用\n新标签,蓝色,1,启用\n新标签,蓝色,2,启用\n", 'tags.csv'),
        ]);
        $duplicate->assertStatus(422)->assertJsonPath('code', 'IMPORT_VALIDATION_FAILED');
        $this->assertSame(1, CustomerTag::query()->count());

        // 有新增权限但没有独立导入权限时不能导入或下载模板
        $creator = $this->makeUserWithPermissions($f['tenant'], ['customers.view', 'customers.create'], [
            'name' => '仅新增客户',
            'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($creator);
        $this->getJson('/api/v1/customers/import-template')->assertStatus(403);
        $this->withHeader('Accept', 'application/json')->post('/api/v1/customers/import', [
            'file' => $this->csv("客户名称,客户类型,客户来源,客户等级,行业,统一社会信用代码,电话,邮箱,省,市,区,地址,负责人邮箱,标签,备注\n无权导入,企业,,,,,,,,,,,,,\n", 'customers.csv'),
        ])->assertStatus(403);

        // 跨租户客户编号不可引用
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['customer_no' => 'KH-OTHER-001', 'name' => '其他租户客户']);

        $importer = $this->makeUserWithPermissions($f['tenant'], ['contacts.import'], [
            'name' => '联系人导入员',
            'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($importer);
        $this->withHeader('Accept', 'application/json')->post('/api/v1/contacts/import', [
            'file' => $this->csv("客户编号,联系人姓名,职位,电话,邮箱,微信,是否主要联系人,备注\n{$otherCustomer->customer_no},越权联系人,,,,,否,\n", 'contacts.csv'),
        ])->assertStatus(422)->assertJsonPath('code', 'IMPORT_VALIDATION_FAILED');
        $this->assertSame(0, Contact::query()->where('name', '越权联系人')->count());

        // 数据范围内不可见的同租户客户也不可引用
        $this->makeCustomer($f['tenant'], [
            'customer_no' => 'KH-VISIBLE-001',
            'name' => '他人客户',
            'owner_user_id' => $f['salesA']->id,
            'department_id' => $f['sales']->id,
        ]);
        $selfImporter = $this->makeUserWithPermissions($f['tenant'], ['contacts.import'], [
            'name' => '仅本人导入员',
            'department_id' => $f['sales']->id,
            'data_scope' => DataScope::SelfOnly,
        ]);
        $this->actingAsUser($selfImporter);
        $this->withHeader('Accept', 'application/json')->post('/api/v1/contacts/import', [
            'file' => $this->csv("客户编号,联系人姓名,职位,电话,邮箱,微信,是否主要联系人,备注\nKH-VISIBLE-001,数据范围外联系人,,,,,否,\n", 'contacts.csv'),
        ])->assertStatus(422)->assertJsonPath('code', 'IMPORT_VALIDATION_FAILED');
        $this->assertSame(0, Contact::query()->where('name', '数据范围外联系人')->count());
    }
}

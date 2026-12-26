<?php

namespace Database\Seeders;

use App\Enums\CommonStatus;
use App\Enums\DataScope;
use App\Models\Department;
use App\Models\Dictionary;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    /**
     * 角色默认权限矩阵：'*' 表示全部权限
     *
     * @var array<string, list<string>>
     */
    private const ROLE_MATRIX = [
        '超级管理员' => ['*'],
        '企业管理员' => ['*'],
        '销售经理' => [
            'dashboard.view',
            'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
            'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
            'customer-tags.view', 'customer-tags.manage',
            'leads.view', 'leads.create', 'leads.update', 'leads.assign', 'leads.status', 'leads.convert',
            'follow-ups.view', 'follow-ups.create',
            'opportunities.view', 'opportunities.create', 'opportunities.update', 'opportunities.stage',
            'opportunity-stages.view', 'opportunity-stages.manage',
            'quotes.view', 'quotes.create', 'quotes.update', 'quotes.status',
            'service-items.view', 'service-items.manage',
            'contracts.view', 'contracts.create', 'contracts.update', 'contracts.status', 'contracts.attachments',
            'orders.view', 'orders.create', 'orders.update', 'orders.status', 'orders.generate_cases',
            'ip-cases.view', 'ip-cases.create', 'ip-cases.update', 'ip-cases.status', 'ip-cases.events', 'ip-cases.attachments',
            'payments.view', 'payments.create', 'refunds.view', 'refunds.create', 'reports.view',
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
        ],
        '销售人员' => [
            'dashboard.view',
            'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
            'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
            'customer-tags.view',
            'leads.view', 'leads.create', 'leads.update', 'leads.assign', 'leads.status', 'leads.convert',
            'follow-ups.view', 'follow-ups.create',
            'opportunities.view', 'opportunities.create', 'opportunities.update', 'opportunities.stage',
            'opportunity-stages.view',
            'quotes.view', 'quotes.create', 'quotes.update', 'quotes.status',
            'service-items.view',
            'contracts.view', 'contracts.create', 'contracts.update', 'contracts.status', 'contracts.attachments',
            'orders.view', 'orders.create', 'orders.update', 'orders.status', 'orders.generate_cases',
            'ip-cases.view', 'ip-cases.create', 'ip-cases.update', 'ip-cases.status', 'ip-cases.events', 'ip-cases.attachments',
            'payments.view', 'payments.create', 'refunds.view', 'refunds.create', 'reports.view',
            'customers.export', 'customers.import',
            'contacts.export', 'contacts.import',
            'customer-tags.export',
            'leads.export', 'leads.import',
            'follow-ups.export', 'follow-ups.import',
            'opportunities.export', 'opportunities.import',
            'opportunity-stages.export',
            'quotes.export',
            'service-items.export',
            'contracts.export', 'orders.export', 'ip-cases.export', 'payments.export', 'refunds.export',
        ],
        '案件主管' => [
            'dashboard.view', 'customers.view', 'orders.view',
            'ip-cases.view', 'ip-cases.create', 'ip-cases.update', 'ip-cases.status', 'ip-cases.events', 'ip-cases.attachments',
            'customers.export', 'orders.export', 'ip-cases.export',
        ],
        '案件经办人' => [
            'dashboard.view', 'customers.view', 'orders.view',
            'ip-cases.view', 'ip-cases.update', 'ip-cases.status', 'ip-cases.events', 'ip-cases.attachments',
            'ip-cases.export',
        ],
        '财务人员' => [
            'dashboard.view',
            'payments.view', 'payments.create', 'payments.void',
            'refunds.view', 'refunds.create', 'refunds.approve', 'refunds.pay',
            'reports.view', 'reports.export',
            'payments.export', 'refunds.export',
        ],
        '只读审计人员' => [
            'dashboard.view', 'audit-logs.view', 'customers.view', 'leads.view', 'follow-ups.view',
            'opportunities.view', 'opportunity-stages.view', 'quotes.view',
            'service-items.view', 'contracts.view', 'orders.view', 'ip-cases.view',
            'payments.view', 'refunds.view', 'reports.view',
            'customers.export', 'contacts.export', 'customer-tags.export', 'leads.export', 'follow-ups.export',
            'opportunities.export', 'opportunity-stages.export', 'quotes.export', 'service-items.export',
            'contracts.export', 'orders.export', 'ip-cases.export', 'payments.export', 'refunds.export',
        ],
    ];

    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(
            ['code' => 'default'],
            ['name' => '知枢示例企业', 'status' => 'active', 'timezone' => 'Asia/Shanghai']
        );

        // 设置租户上下文，后续创建的数据自动带上 tenant_id
        app(\App\Support\TenantContext::class)->set($tenant);

        // 同步权限点（以 config/permissions.php 为单一事实来源）
        $permissionNames = array_keys(config('permissions.permissions', []));
        foreach ($permissionNames as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // Spatie 团队模式：按租户隔离角色
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);

        foreach (self::ROLE_MATRIX as $roleName => $permissions) {
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
                'tenant_id' => $tenant->id,
            ]);

            $role->syncPermissions($permissions === ['*'] ? $permissionNames : $permissions);
        }

        // 示例部门
        $hq = Department::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'HQ'],
            ['name' => '总部', 'parent_id' => null, 'sort' => 0, 'status' => 'active']
        );

        $sales = Department::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'SALES'],
            ['name' => '销售部', 'parent_id' => $hq->id, 'sort' => 10, 'status' => 'active']
        );

        Department::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'CASES'],
            ['name' => '案件部', 'parent_id' => $hq->id, 'sort' => 20, 'status' => 'active']
        );

        Department::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'FINANCE'],
            ['name' => '财务部', 'parent_id' => $hq->id, 'sort' => 30, 'status' => 'active']
        );

        // 默认管理员（仅用于初始化；生产环境通过 INITIAL_ADMIN_PASSWORD 设置强密码，首次登录后立即修改）
        $initialPassword = (string) (env('INITIAL_ADMIN_PASSWORD') ?: 'Admin@123456');

        $admin = User::query()->withoutGlobalScope('tenant')->firstOrCreate(
            ['tenant_id' => $tenant->id, 'email' => 'admin@zhiflow.test'],
            [
                'name' => '系统管理员',
                'phone' => null,
                'password' => Hash::make($initialPassword),
                'department_id' => $sales->id,
                'status' => CommonStatus::Active,
                'data_scope' => DataScope::Company,
            ]
        );
        $admin->syncRoles(['超级管理员']);

        $this->seedDictionaries($tenant);
        $this->seedOpportunityStages($tenant);
        $this->seedServiceItems($tenant);

        app(\App\Support\TenantContext::class)->clear();

        if (app()->environment(['local', 'testing'])) {
            $this->command?->info('初始化完成：管理员账号 admin@zhiflow.test / '.$initialPassword.'（仅限本地开发，请及时修改）');
        } else {
            $this->command?->info('初始化完成：管理员账号 admin@zhiflow.test（请使用 INITIAL_ADMIN_PASSWORD 设置的初始密码登录并立即修改）');
        }
    }

    private function seedDictionaries(Tenant $tenant): void
    {
        $dictionaries = [
            'customer_source' => [
                'name' => '客户来源',
                'items' => [
                    ['value' => 'website', 'label' => '官网'],
                    ['value' => 'referral', 'label' => '客户转介绍'],
                    ['value' => 'phone', 'label' => '电话咨询'],
                    ['value' => 'exhibition', 'label' => '展会'],
                    ['value' => 'other', 'label' => '其他'],
                ],
            ],
            'customer_level' => [
                'name' => '客户等级',
                'items' => [
                    ['value' => 'normal', 'label' => '普通'],
                    ['value' => 'important', 'label' => '重点'],
                    ['value' => 'vip', 'label' => 'VIP'],
                ],
            ],
            'case_type' => [
                'name' => '案件类型',
                'items' => [
                    ['value' => 'trademark', 'label' => '商标'],
                    ['value' => 'patent', 'label' => '专利'],
                    ['value' => 'copyright', 'label' => '版权'],
                    ['value' => 'other', 'label' => '其他'],
                ],
            ],
            'service_type' => [
                'name' => '服务类型',
                'items' => [
                    ['value' => 'trademark', 'label' => '商标服务'],
                    ['value' => 'patent', 'label' => '专利服务'],
                    ['value' => 'copyright', 'label' => '版权服务'],
                    ['value' => 'other', 'label' => '其他'],
                ],
            ],
        ];

        foreach ($dictionaries as $code => $config) {
            $dictionary = Dictionary::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                ['name' => $config['name'], 'status' => 'active']
            );

            foreach ($config['items'] as $index => $item) {
                $dictionary->items()->firstOrCreate(
                    ['value' => $item['value']],
                    ['label' => $item['label'], 'sort' => $index * 10, 'status' => 'active']
                );
            }
        }
    }

    private function seedServiceItems(Tenant $tenant): void
    {
        $items = [
            ['code' => 'TM-REG', 'name' => '商标注册', 'category' => 'trademark', 'default_price' => 800.00],
            ['code' => 'PT-APP', 'name' => '发明专利申请', 'category' => 'patent', 'default_price' => 4500.00],
            ['code' => 'CR-REG', 'name' => '软件著作权登记', 'category' => 'copyright', 'default_price' => 1200.00],
        ];

        foreach ($items as $item) {
            \App\Models\ServiceItem::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $item['code']],
                [
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'default_price' => $item['default_price'],
                    'status' => 'active',
                ]
            );
        }
    }

    private function seedOpportunityStages(Tenant $tenant): void
    {
        $stages = [
            ['code' => 'initial', 'name' => '初步接洽', 'sort' => 0, 'is_won' => false, 'is_lost' => false],
            ['code' => 'qualification', 'name' => '需求确认', 'sort' => 10, 'is_won' => false, 'is_lost' => false],
            ['code' => 'proposal', 'name' => '方案报价', 'sort' => 20, 'is_won' => false, 'is_lost' => false],
            ['code' => 'negotiation', 'name' => '商务谈判', 'sort' => 30, 'is_won' => false, 'is_lost' => false],
            ['code' => 'won', 'name' => '赢单', 'sort' => 40, 'is_won' => true, 'is_lost' => false],
            ['code' => 'lost', 'name' => '输单', 'sort' => 50, 'is_won' => false, 'is_lost' => true],
        ];

        foreach ($stages as $stage) {
            \App\Models\OpportunityStage::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $stage['code']],
                [
                    'name' => $stage['name'],
                    'sort' => $stage['sort'],
                    'is_won' => $stage['is_won'],
                    'is_lost' => $stage['is_lost'],
                    'status' => 'active',
                ]
            );
        }
    }
}

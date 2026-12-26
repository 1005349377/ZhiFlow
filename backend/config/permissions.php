<?php

/**
 * 权限点定义（单一事实来源）
 *
 * 新增权限时在此登记，并在 Seeder 中同步到 permissions 表。
 * 命名规范：{资源}.{动作}，动作如 view / create / update / delete / export / assign / approve。
 */
return [
    'groups' => [
        'dashboard' => '工作台',
        'customer' => '客户管理',
        'sales' => '销售管理',
        'contract' => '合同与订单',
        'case' => '案件管理',
        'finance' => '财务管理',
        'report' => '统计报表',
        'system' => '组织与权限',
        'audit' => '操作审计',
        'dictionary' => '数据字典',
    ],

    // 系统预置角色，不允许通过接口删除
    'protected_roles' => ['超级管理员'],

    'permissions' => [
        'dashboard.view' => ['label' => '查看工作台', 'group' => 'dashboard'],

        'customers.view' => ['label' => '查看客户', 'group' => 'customer'],
        'customers.create' => ['label' => '新增客户', 'group' => 'customer'],
        'customers.update' => ['label' => '编辑客户', 'group' => 'customer'],
        'customers.status' => ['label' => '启用/停用客户', 'group' => 'customer'],
        'customers.assign' => ['label' => '变更客户负责人', 'group' => 'customer'],
        'customers.export' => ['label' => '导出客户', 'group' => 'customer'],
        'customers.import' => ['label' => '导入客户', 'group' => 'customer'],

        'contacts.view' => ['label' => '查看联系人', 'group' => 'customer'],
        'contacts.create' => ['label' => '新增联系人', 'group' => 'customer'],
        'contacts.update' => ['label' => '编辑联系人', 'group' => 'customer'],
        'contacts.delete' => ['label' => '删除联系人', 'group' => 'customer'],
        'contacts.export' => ['label' => '导出联系人', 'group' => 'customer'],
        'contacts.import' => ['label' => '导入联系人', 'group' => 'customer'],

        'customer-tags.view' => ['label' => '查看客户标签', 'group' => 'customer'],
        'customer-tags.manage' => ['label' => '维护客户标签', 'group' => 'customer'],
        'customer-tags.export' => ['label' => '导出客户标签', 'group' => 'customer'],
        'customer-tags.import' => ['label' => '导入客户标签', 'group' => 'customer'],

        'leads.view' => ['label' => '查看线索', 'group' => 'sales'],
        'leads.create' => ['label' => '新增线索', 'group' => 'sales'],
        'leads.update' => ['label' => '编辑线索', 'group' => 'sales'],
        'leads.assign' => ['label' => '分配/转派/退回线索', 'group' => 'sales'],
        'leads.status' => ['label' => '变更线索状态', 'group' => 'sales'],
        'leads.convert' => ['label' => '线索转客户', 'group' => 'sales'],
        'leads.export' => ['label' => '导出线索', 'group' => 'sales'],
        'leads.import' => ['label' => '导入线索', 'group' => 'sales'],

        'follow-ups.view' => ['label' => '查看跟进记录', 'group' => 'sales'],
        'follow-ups.create' => ['label' => '新增跟进记录', 'group' => 'sales'],
        'follow-ups.export' => ['label' => '导出跟进记录', 'group' => 'sales'],
        'follow-ups.import' => ['label' => '导入跟进记录', 'group' => 'sales'],

        'opportunities.view' => ['label' => '查看商机', 'group' => 'sales'],
        'opportunities.create' => ['label' => '新增商机', 'group' => 'sales'],
        'opportunities.update' => ['label' => '编辑商机', 'group' => 'sales'],
        'opportunities.stage' => ['label' => '变更商机阶段', 'group' => 'sales'],
        'opportunities.export' => ['label' => '导出商机', 'group' => 'sales'],
        'opportunities.import' => ['label' => '导入商机', 'group' => 'sales'],

        'opportunity-stages.view' => ['label' => '查看商机阶段', 'group' => 'sales'],
        'opportunity-stages.manage' => ['label' => '维护商机阶段', 'group' => 'sales'],
        'opportunity-stages.export' => ['label' => '导出商机阶段', 'group' => 'sales'],
        'opportunity-stages.import' => ['label' => '导入商机阶段', 'group' => 'sales'],

        'quotes.view' => ['label' => '查看报价单', 'group' => 'sales'],
        'quotes.create' => ['label' => '新增报价单', 'group' => 'sales'],
        'quotes.update' => ['label' => '编辑报价单', 'group' => 'sales'],
        'quotes.status' => ['label' => '变更报价状态', 'group' => 'sales'],
        'quotes.export' => ['label' => '导出报价单', 'group' => 'sales'],

        'service-items.view' => ['label' => '查看服务项目', 'group' => 'contract'],
        'service-items.manage' => ['label' => '维护服务项目', 'group' => 'contract'],
        'service-items.export' => ['label' => '导出服务项目', 'group' => 'contract'],
        'service-items.import' => ['label' => '导入服务项目', 'group' => 'contract'],

        'contracts.view' => ['label' => '查看合同', 'group' => 'contract'],
        'contracts.create' => ['label' => '新增合同', 'group' => 'contract'],
        'contracts.update' => ['label' => '编辑合同', 'group' => 'contract'],
        'contracts.status' => ['label' => '变更合同状态', 'group' => 'contract'],
        'contracts.attachments' => ['label' => '管理合同附件', 'group' => 'contract'],
        'contracts.export' => ['label' => '导出合同', 'group' => 'contract'],

        'orders.view' => ['label' => '查看订单', 'group' => 'contract'],
        'orders.create' => ['label' => '新增订单', 'group' => 'contract'],
        'orders.update' => ['label' => '编辑订单', 'group' => 'contract'],
        'orders.status' => ['label' => '变更订单状态', 'group' => 'contract'],
        'orders.generate_cases' => ['label' => '订单生成案件', 'group' => 'contract'],
        'orders.export' => ['label' => '导出订单', 'group' => 'contract'],

        'ip-cases.view' => ['label' => '查看案件', 'group' => 'case'],
        'ip-cases.create' => ['label' => '新增案件', 'group' => 'case'],
        'ip-cases.update' => ['label' => '编辑案件', 'group' => 'case'],
        'ip-cases.status' => ['label' => '变更案件状态', 'group' => 'case'],
        'ip-cases.events' => ['label' => '登记案件进度', 'group' => 'case'],
        'ip-cases.attachments' => ['label' => '管理案件附件', 'group' => 'case'],
        'ip-cases.export' => ['label' => '导出案件', 'group' => 'case'],

        'payments.view' => ['label' => '查看收款记录', 'group' => 'finance'],
        'payments.create' => ['label' => '登记收款', 'group' => 'finance'],
        'payments.void' => ['label' => '作废收款', 'group' => 'finance'],
        'payments.export' => ['label' => '导出收款记录', 'group' => 'finance'],

        'refunds.view' => ['label' => '查看退款记录', 'group' => 'finance'],
        'refunds.create' => ['label' => '申请退款', 'group' => 'finance'],
        'refunds.approve' => ['label' => '审批退款', 'group' => 'finance'],
        'refunds.pay' => ['label' => '登记退款完成', 'group' => 'finance'],
        'refunds.export' => ['label' => '导出退款记录', 'group' => 'finance'],

        'reports.view' => ['label' => '查看统计报表', 'group' => 'report'],
        'reports.export' => ['label' => '导出报表数据', 'group' => 'report'],

        'users.view' => ['label' => '查看员工', 'group' => 'system'],
        'users.create' => ['label' => '新增员工', 'group' => 'system'],
        'users.update' => ['label' => '编辑员工', 'group' => 'system'],
        'users.status' => ['label' => '启用/停用员工', 'group' => 'system'],

        'departments.view' => ['label' => '查看部门', 'group' => 'system'],
        'departments.create' => ['label' => '新增部门', 'group' => 'system'],
        'departments.update' => ['label' => '编辑部门', 'group' => 'system'],

        'roles.view' => ['label' => '查看角色', 'group' => 'system'],
        'roles.create' => ['label' => '新增角色', 'group' => 'system'],
        'roles.update' => ['label' => '编辑角色', 'group' => 'system'],
        'roles.delete' => ['label' => '删除角色', 'group' => 'system'],

        'permissions.view' => ['label' => '查看权限列表', 'group' => 'system'],

        'dictionaries.view' => ['label' => '查看字典', 'group' => 'dictionary'],
        'dictionaries.manage' => ['label' => '维护字典', 'group' => 'dictionary'],

        'audit-logs.view' => ['label' => '查看操作日志', 'group' => 'audit'],
    ],
];

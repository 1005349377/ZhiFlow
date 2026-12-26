<?php

/**
 * 后台菜单配置（按权限过滤后返回给前端）
 *
 * icon 为 lucide-react 图标名，前端通过固定映射渲染。
 */
return [
    [
        'key' => 'dashboard',
        'label' => '工作台',
        'icon' => 'LayoutDashboard',
        'path' => '/dashboard',
        'permission' => 'dashboard.view',
    ],
    [
        'key' => 'customers',
        'label' => '客户中心',
        'icon' => 'Building2',
        'path' => null,
        'permission' => null,
        'children' => [
            [
                'key' => 'customers',
                'label' => '客户管理',
                'icon' => 'Building2',
                'path' => '/customers',
                'permission' => 'customers.view',
            ],
            [
                'key' => 'leads',
                'label' => '线索管理',
                'icon' => 'Target',
                'path' => '/leads',
                'permission' => 'leads.view',
            ],
            [
                'key' => 'opportunities',
                'label' => '商机管理',
                'icon' => 'TrendingUp',
                'path' => '/opportunities',
                'permission' => 'opportunities.view',
            ],
            [
                'key' => 'quotes',
                'label' => '报价管理',
                'icon' => 'FileText',
                'path' => '/quotes',
                'permission' => 'quotes.view',
            ],
            [
                'key' => 'follow-ups',
                'label' => '跟进记录',
                'icon' => 'ClipboardList',
                'path' => '/follow-ups',
                'permission' => 'follow-ups.view',
            ],
            [
                'key' => 'follow-up-reminders',
                'label' => '跟进提醒',
                'icon' => 'BellRing',
                'path' => '/follow-up-reminders',
                'permission' => 'follow-ups.view',
            ],
            [
                'key' => 'customer-tags',
                'label' => '客户标签',
                'icon' => 'Tags',
                'path' => '/customer-tags',
                'permission' => 'customer-tags.view',
            ],
            [
                'key' => 'opportunity-stages',
                'label' => '商机阶段',
                'icon' => 'Workflow',
                'path' => '/opportunity-stages',
                'permission' => 'opportunity-stages.view',
            ],
        ],
    ],
    [
        'key' => 'contracts',
        'label' => '合同与订单',
        'icon' => 'FileCheck',
        'path' => null,
        'permission' => null,
        'children' => [
            [
                'key' => 'contracts',
                'label' => '合同管理',
                'icon' => 'FileCheck',
                'path' => '/contracts',
                'permission' => 'contracts.view',
            ],
            [
                'key' => 'orders',
                'label' => '订单管理',
                'icon' => 'Receipt',
                'path' => '/orders',
                'permission' => 'orders.view',
            ],
            [
                'key' => 'service-items',
                'label' => '服务项目',
                'icon' => 'Package',
                'path' => '/service-items',
                'permission' => 'service-items.view',
            ],
        ],
    ],
    [
        'key' => 'cases',
        'label' => '案件管理',
        'icon' => 'Briefcase',
        'path' => null,
        'permission' => null,
        'children' => [
            [
                'key' => 'cases',
                'label' => '案件列表',
                'icon' => 'Briefcase',
                'path' => '/cases',
                'permission' => 'ip-cases.view',
            ],
            [
                'key' => 'case-deadlines',
                'label' => '期限提醒',
                'icon' => 'CalendarClock',
                'path' => '/case-deadlines',
                'permission' => 'ip-cases.view',
            ],
        ],
    ],
    [
        'key' => 'finance',
        'label' => '财务管理',
        'icon' => 'Wallet',
        'path' => null,
        'permission' => null,
        'children' => [
            [
                'key' => 'payments',
                'label' => '收款记录',
                'icon' => 'Wallet',
                'path' => '/payments',
                'permission' => 'payments.view',
            ],
            [
                'key' => 'refunds',
                'label' => '退款记录',
                'icon' => 'RotateCcw',
                'path' => '/refunds',
                'permission' => 'refunds.view',
            ],
        ],
    ],
    [
        'key' => 'reports',
        'label' => '统计报表',
        'icon' => 'BarChart3',
        'path' => '/reports',
        'permission' => 'reports.view',
    ],
    [
        'key' => 'system',
        'label' => '系统设置',
        'icon' => 'Settings',
        'path' => null,
        'permission' => null,
        'children' => [
            [
                'key' => 'users',
                'label' => '员工管理',
                'icon' => 'Users',
                'path' => '/system/users',
                'permission' => 'users.view',
            ],
            [
                'key' => 'departments',
                'label' => '部门管理',
                'icon' => 'Network',
                'path' => '/system/departments',
                'permission' => 'departments.view',
            ],
            [
                'key' => 'roles',
                'label' => '角色权限',
                'icon' => 'ShieldCheck',
                'path' => '/system/roles',
                'permission' => 'roles.view',
            ],
            [
                'key' => 'dictionaries',
                'label' => '字典管理',
                'icon' => 'BookOpen',
                'path' => '/system/dictionaries',
                'permission' => 'dictionaries.view',
            ],
            [
                'key' => 'audit-logs',
                'label' => '操作日志',
                'icon' => 'ScrollText',
                'path' => '/system/audit-logs',
                'permission' => 'audit-logs.view',
            ],
        ],
    ],
];

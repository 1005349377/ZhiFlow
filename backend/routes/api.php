<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\ContractController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\CustomerTagController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\DictionaryController;
use App\Http\Controllers\Api\V1\FollowUpController;
use App\Http\Controllers\Api\V1\IpCaseController;
use App\Http\Controllers\Api\V1\LeadAssignmentController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\ListTransferController;
use App\Http\Controllers\Api\V1\OpportunityController;
use App\Http\Controllers\Api\V1\OpportunityStageController;
use App\Http\Controllers\Api\V1\OptionController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\RefundController;
use App\Http\Controllers\Api\V1\RegionController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\ServiceItemController;
use App\Http\Controllers\Api\V1\UserController;
use App\Services\ListExportService;
use App\Services\ListImportService;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'tenant.context'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);

        Route::get('dashboard/summary', [DashboardController::class, 'summary'])
            ->middleware('can:dashboard.view');

        // 通用选项（业务表单与筛选用，登录即可访问）
        Route::get('options', [OptionController::class, 'index']);
        Route::get('regions', [RegionController::class, 'index']);

        // 业务列表导入导出（需置于具体资源路由之前，避免与 {id} 冲突）
        Route::get('{module}/export', [ListTransferController::class, 'export'])
            ->whereIn('module', array_keys(ListExportService::MODULES))
            ->middleware('throttle:30,1');
        Route::get('{module}/import-template', [ListTransferController::class, 'importTemplate'])
            ->whereIn('module', array_keys(ListImportService::TEMPLATE_HEADERS))
            ->middleware('throttle:30,1');
        Route::post('{module}/import', [ListTransferController::class, 'import'])
            ->whereIn('module', array_keys(ListImportService::TEMPLATE_HEADERS))
            ->middleware('throttle:10,1');

        // 客户
        Route::get('customers', [CustomerController::class, 'index'])->middleware('can:customers.view');
        Route::post('customers', [CustomerController::class, 'store'])->middleware('can:customers.create');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->middleware('can:customers.view');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware('can:customers.update');
        Route::patch('customers/{customer}/status', [CustomerController::class, 'status'])->middleware('can:customers.status');
        Route::put('customers/{customer}/tags', [CustomerController::class, 'syncTags'])->middleware('can:customers.update');

        // 联系人
        Route::get('contacts', [ContactController::class, 'index'])->middleware('can:contacts.view');
        Route::post('contacts', [ContactController::class, 'store'])->middleware('can:contacts.create');
        Route::get('contacts/{contact}', [ContactController::class, 'show'])->middleware('can:contacts.view');
        Route::put('contacts/{contact}', [ContactController::class, 'update'])->middleware('can:contacts.update');
        Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->middleware('can:contacts.delete');

        // 客户标签
        Route::get('customer-tags', [CustomerTagController::class, 'index'])->middleware('can:customer-tags.view');
        Route::post('customer-tags', [CustomerTagController::class, 'store'])->middleware('can:customer-tags.manage');
        Route::put('customer-tags/{customerTag}', [CustomerTagController::class, 'update'])->middleware('can:customer-tags.manage');
        Route::delete('customer-tags/{customerTag}', [CustomerTagController::class, 'destroy'])->middleware('can:customer-tags.manage');

        // 线索
        Route::get('leads', [LeadController::class, 'index'])->middleware('can:leads.view');
        Route::post('leads', [LeadController::class, 'store'])->middleware('can:leads.create');
        Route::get('leads/{lead}', [LeadController::class, 'show'])->middleware('can:leads.view');
        Route::put('leads/{lead}', [LeadController::class, 'update'])->middleware('can:leads.update');
        Route::post('leads/{lead}/assign', [LeadController::class, 'assign'])->middleware('can:leads.assign');
        Route::patch('leads/{lead}/status', [LeadController::class, 'status'])->middleware('can:leads.status');
        Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->middleware('can:leads.convert');

        // 线索分配历史
        Route::get('lead-assignments', [LeadAssignmentController::class, 'index'])->middleware('can:leads.view');

        // 跟进记录与提醒
        Route::get('follow-ups', [FollowUpController::class, 'index'])->middleware('can:follow-ups.view');
        Route::post('follow-ups', [FollowUpController::class, 'store'])->middleware('can:follow-ups.create');
        Route::get('follow-up-reminders', [FollowUpController::class, 'reminders'])->middleware('can:follow-ups.view');
        Route::get('follow-ups/{followUp}', [FollowUpController::class, 'show'])->middleware('can:follow-ups.view');

        // 商机阶段
        Route::get('opportunity-stages', [OpportunityStageController::class, 'index'])->middleware('can:opportunity-stages.view');
        Route::post('opportunity-stages', [OpportunityStageController::class, 'store'])->middleware('can:opportunity-stages.manage');
        Route::put('opportunity-stages/{opportunityStage}', [OpportunityStageController::class, 'update'])->middleware('can:opportunity-stages.manage');
        Route::delete('opportunity-stages/{opportunityStage}', [OpportunityStageController::class, 'destroy'])->middleware('can:opportunity-stages.manage');

        // 商机
        Route::get('opportunities', [OpportunityController::class, 'index'])->middleware('can:opportunities.view');
        Route::post('opportunities', [OpportunityController::class, 'store'])->middleware('can:opportunities.create');
        Route::get('opportunities/{opportunity}', [OpportunityController::class, 'show'])->middleware('can:opportunities.view');
        Route::put('opportunities/{opportunity}', [OpportunityController::class, 'update'])->middleware('can:opportunities.update');
        Route::patch('opportunities/{opportunity}/stage', [OpportunityController::class, 'stage'])->middleware('can:opportunities.stage');

        // 报价
        Route::get('quotes', [QuoteController::class, 'index'])->middleware('can:quotes.view');
        Route::post('quotes', [QuoteController::class, 'store'])->middleware('can:quotes.create');
        Route::get('quotes/{quote}', [QuoteController::class, 'show'])->middleware('can:quotes.view');
        Route::put('quotes/{quote}', [QuoteController::class, 'update'])->middleware('can:quotes.update');
        Route::patch('quotes/{quote}/status', [QuoteController::class, 'status'])->middleware('can:quotes.status');

        // 服务项目
        Route::get('service-items', [ServiceItemController::class, 'index'])->middleware('can:service-items.view');
        Route::post('service-items', [ServiceItemController::class, 'store'])->middleware('can:service-items.manage');
        Route::put('service-items/{serviceItem}', [ServiceItemController::class, 'update'])->middleware('can:service-items.manage');

        // 合同与附件
        Route::get('contracts', [ContractController::class, 'index'])->middleware('can:contracts.view');
        Route::post('contracts', [ContractController::class, 'store'])->middleware('can:contracts.create');
        Route::get('contracts/{contract}', [ContractController::class, 'show'])->middleware('can:contracts.view');
        Route::put('contracts/{contract}', [ContractController::class, 'update'])->middleware('can:contracts.update');
        Route::patch('contracts/{contract}/status', [ContractController::class, 'status'])->middleware('can:contracts.status');
        Route::post('contracts/{contract}/attachments', [ContractController::class, 'uploadAttachment'])->middleware('can:contracts.attachments');
        Route::delete('contracts/{contract}/attachments/{attachment}', [ContractController::class, 'deleteAttachment'])->middleware('can:contracts.attachments');
        Route::get('contracts/{contract}/attachments/{attachment}/download', [ContractController::class, 'downloadAttachment'])->middleware('can:contracts.view');

        // 订单与案件生成
        Route::get('orders', [OrderController::class, 'index'])->middleware('can:orders.view');
        Route::post('orders', [OrderController::class, 'store'])->middleware('can:orders.create');
        Route::get('orders/{order}', [OrderController::class, 'show'])->middleware('can:orders.view');
        Route::put('orders/{order}', [OrderController::class, 'update'])->middleware('can:orders.update');
        Route::patch('orders/{order}/status', [OrderController::class, 'status'])->middleware('can:orders.status');
        Route::post('orders/{order}/generate-cases', [OrderController::class, 'generateCases'])->middleware('can:orders.generate_cases');

        // 案件管理
        Route::get('ip-cases', [IpCaseController::class, 'index'])->middleware('can:ip-cases.view');
        Route::post('ip-cases', [IpCaseController::class, 'store'])->middleware('can:ip-cases.create');
        Route::get('ip-cases/{ipCase}', [IpCaseController::class, 'show'])->middleware('can:ip-cases.view');
        Route::put('ip-cases/{ipCase}', [IpCaseController::class, 'update'])->middleware('can:ip-cases.update');
        Route::patch('ip-cases/{ipCase}/status', [IpCaseController::class, 'status'])->middleware('can:ip-cases.status');
        Route::patch('ip-cases/{ipCase}/deadline', [IpCaseController::class, 'deadline'])->middleware('can:ip-cases.update');
        Route::post('ip-cases/{ipCase}/parties', [IpCaseController::class, 'storeParty'])->middleware('can:ip-cases.update');
        Route::put('ip-cases/{ipCase}/parties/{party}', [IpCaseController::class, 'updateParty'])->middleware('can:ip-cases.update');
        Route::delete('ip-cases/{ipCase}/parties/{party}', [IpCaseController::class, 'deleteParty'])->middleware('can:ip-cases.update');
        Route::get('ip-cases/{ipCase}/events', [IpCaseController::class, 'events'])->middleware('can:ip-cases.view');
        Route::post('ip-cases/{ipCase}/events', [IpCaseController::class, 'storeEvent'])->middleware('can:ip-cases.events');
        Route::post('ip-cases/{ipCase}/attachments', [IpCaseController::class, 'uploadAttachment'])->middleware('can:ip-cases.attachments');
        Route::delete('ip-cases/{ipCase}/attachments/{attachment}', [IpCaseController::class, 'deleteAttachment'])->middleware('can:ip-cases.attachments');
        Route::get('ip-cases/{ipCase}/attachments/{attachment}/download', [IpCaseController::class, 'downloadAttachment'])->middleware('can:ip-cases.view');
        Route::get('ip-case-deadlines', [IpCaseController::class, 'deadlines'])->middleware('can:ip-cases.view');

        // 财务：收款与退款
        Route::get('payments/options', [PaymentController::class, 'options'])->middleware('can:payments.view');
        Route::get('payments', [PaymentController::class, 'index'])->middleware('can:payments.view');
        Route::post('payments', [PaymentController::class, 'store'])->middleware('can:payments.create');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->middleware('can:payments.view');
        Route::patch('payments/{payment}/void', [PaymentController::class, 'void'])->middleware('can:payments.void');

        Route::get('refunds', [RefundController::class, 'index'])->middleware('can:refunds.view');
        Route::post('refunds', [RefundController::class, 'store'])->middleware('can:refunds.create');
        Route::get('refunds/{refund}', [RefundController::class, 'show'])->middleware('can:refunds.view');
        Route::patch('refunds/{refund}/status', [RefundController::class, 'status'])->middleware('can:refunds.approve');
        Route::patch('refunds/{refund}/paid', [RefundController::class, 'paid'])->middleware('can:refunds.pay');

        // 统计报表与导出
        Route::get('reports/summary', [ReportController::class, 'summary'])->middleware('can:reports.view');
        Route::get('reports/export', [ReportController::class, 'export'])->middleware(['can:reports.export', 'throttle:10,1']);

        // 部门
        Route::get('departments', [DepartmentController::class, 'index'])->middleware('can:departments.view');
        Route::post('departments', [DepartmentController::class, 'store'])->middleware('can:departments.create');
        Route::put('departments/{department}', [DepartmentController::class, 'update'])->middleware('can:departments.update');

        // 员工
        Route::get('users', [UserController::class, 'index'])->middleware('can:users.view');
        Route::post('users', [UserController::class, 'store'])->middleware('can:users.create');
        Route::get('users/{user}', [UserController::class, 'show'])->middleware('can:users.view');
        Route::put('users/{user}', [UserController::class, 'update'])->middleware('can:users.update');
        Route::patch('users/{user}/status', [UserController::class, 'status'])->middleware('can:users.status');

        // 角色与权限
        Route::get('permissions', [PermissionController::class, 'index'])->middleware('can:permissions.view');
        Route::get('roles', [RoleController::class, 'index'])->middleware('can:roles.view');
        Route::post('roles', [RoleController::class, 'store'])->middleware('can:roles.create');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.delete');

        // 字典
        Route::get('dictionaries', [DictionaryController::class, 'index'])->middleware('can:dictionaries.view');
        Route::post('dictionaries', [DictionaryController::class, 'store'])->middleware('can:dictionaries.manage');
        Route::put('dictionaries/{dictionary}', [DictionaryController::class, 'update'])->middleware('can:dictionaries.manage');
        Route::put('dictionaries/{dictionary}/items', [DictionaryController::class, 'syncItems'])->middleware('can:dictionaries.manage');

        // 操作日志
        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit-logs.view');
    });
});

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 列表页默认按 created_at 排序与日期筛选，报表按业务日期聚合；
 * 补充租户 + 软删除 + 创建时间组合索引，以及退款完成时间索引。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'customers_tenant_deleted_created_index');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'leads_tenant_deleted_created_index');
        });

        Schema::table('opportunities', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'opportunities_tenant_deleted_created_index');
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->index(['tenant_id', 'created_at'], 'quotes_tenant_created_index');
        });

        Schema::table('follow_ups', function (Blueprint $table) {
            $table->index(['tenant_id', 'created_at'], 'follow_ups_tenant_created_index');
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'contracts_tenant_deleted_created_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'orders_tenant_deleted_created_index');
        });

        Schema::table('ip_cases', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'ip_cases_tenant_deleted_created_index');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'payments_tenant_deleted_created_index');
        });

        Schema::table('refunds', function (Blueprint $table) {
            $table->index(['tenant_id', 'deleted_at', 'created_at'], 'refunds_tenant_deleted_created_index');
            $table->index(['tenant_id', 'status', 'refunded_at'], 'refunds_tenant_status_refunded_index');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropIndex('refunds_tenant_deleted_created_index');
            $table->dropIndex('refunds_tenant_status_refunded_index');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_tenant_deleted_created_index');
        });

        Schema::table('ip_cases', function (Blueprint $table) {
            $table->dropIndex('ip_cases_tenant_deleted_created_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_tenant_deleted_created_index');
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->dropIndex('contracts_tenant_deleted_created_index');
        });

        Schema::table('follow_ups', function (Blueprint $table) {
            $table->dropIndex('follow_ups_tenant_created_index');
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->dropIndex('quotes_tenant_created_index');
        });

        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropIndex('opportunities_tenant_deleted_created_index');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex('leads_tenant_deleted_created_index');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_tenant_deleted_created_index');
        });
    }
};

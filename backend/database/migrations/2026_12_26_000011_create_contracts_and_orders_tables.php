<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('category', 30)->default('other');
            $table->text('description')->nullable();
            $table->decimal('default_price', 12, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'name']);
            $table->index(['tenant_id', 'category']);
            $table->index(['tenant_id', 'status']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('contract_no', 40);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('quote_id')->nullable();
            $table->string('name', 200);
            $table->date('sign_date')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('owner_user_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'contract_no']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'quote_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'sign_date']);
            $table->index(['tenant_id', 'owner_user_id']);
            $table->index(['tenant_id', 'department_id']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('customer_id')->references('id')->on('customers');
            $table->foreign('quote_id')->references('id')->on('quotes')->nullOnDelete();
            $table->foreign('owner_user_id')->references('id')->on('users');
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
        });

        Schema::create('contract_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('service_item_id')->nullable();
            $table->string('item_name', 200);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'contract_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('contract_id')->references('id')->on('contracts')->cascadeOnDelete();
        });

        Schema::create('contract_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('contract_id');
            $table->string('file_name', 255);
            $table->string('file_path', 500);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'contract_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('contract_id')->references('id')->on('contracts')->cascadeOnDelete();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('order_no', 40);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->date('order_date');
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('received_amount', 12, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('owner_user_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'order_no']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'contract_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'order_date']);
            $table->index(['tenant_id', 'owner_user_id']);
            $table->index(['tenant_id', 'department_id']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('customer_id')->references('id')->on('customers');
            $table->foreign('contract_id')->references('id')->on('contracts')->nullOnDelete();
            $table->foreign('owner_user_id')->references('id')->on('users');
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('service_item_id')->nullable();
            $table->string('item_name', 200);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('service_category', 30)->default('other');
            $table->text('delivery_note')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'order_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });

        // Phase 4 仅建立最小案件表，支撑订单明细生成待办理案件；完整案件能力在 Phase 5 交付
        Schema::create('ip_cases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('case_no', 50);
            $table->string('case_type', 30);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->string('case_name', 200);
            $table->string('applicant_name', 200)->nullable();
            $table->string('application_no', 100)->nullable();
            $table->string('category_or_class', 100)->nullable();
            $table->string('jurisdiction', 100)->nullable();
            $table->date('filing_date')->nullable();
            $table->string('status', 30)->default('draft');
            $table->unsignedBigInteger('handler_user_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->dateTime('next_deadline_at')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'case_no']);
            // 同一订单明细只允许生成一个案件，用于保证生成操作幂等（order_item_id 为空时不受限制）
            $table->unique(['tenant_id', 'order_item_id']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'case_type']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'owner_user_id']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('customer_id')->references('id')->on('customers');
            $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_cases');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('contract_attachments');
        Schema::dropIfExists('contract_items');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('service_items');
    }
};

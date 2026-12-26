<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunity_stages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code', 30);
            $table->string('name', 50);
            $table->integer('sort')->default(0);
            $table->boolean('is_won')->default(false);
            $table->boolean('is_lost')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'name']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
        });

        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('opportunity_no', 40);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('name', 200);
            $table->string('service_type', 50);
            $table->decimal('amount', 12, 2)->default(0);
            $table->tinyInteger('probability')->default(0);
            $table->string('stage', 30);
            $table->date('expected_close_date')->nullable();
            $table->unsignedBigInteger('owner_user_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('status', 20)->default('open');
            $table->text('lost_reason')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'opportunity_no']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'stage']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'owner_user_id']);
            $table->index(['tenant_id', 'department_id']);
            $table->index(['tenant_id', 'expected_close_date']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('customer_id')->references('id')->on('customers');
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('owner_user_id')->references('id')->on('users');
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('quote_no', 40);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('opportunity_id')->nullable();
            $table->date('quote_date');
            $table->date('valid_until')->nullable();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'quote_no']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'opportunity_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'quote_date']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('customer_id')->references('id')->on('customers');
            $table->foreign('opportunity_id')->references('id')->on('opportunities')->nullOnDelete();
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('quote_id');
            $table->unsignedBigInteger('service_item_id')->nullable();
            $table->string('item_name', 200);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('remark', 255)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'quote_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('quote_id')->references('id')->on('quotes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('opportunities');
        Schema::dropIfExists('opportunity_stages');
    }
};

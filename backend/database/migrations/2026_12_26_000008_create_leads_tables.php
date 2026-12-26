<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('lead_no', 40);
            $table->string('company_name', 200)->nullable();
            $table->string('contact_name', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('source', 50)->nullable();
            $table->text('demand')->nullable();
            $table->string('status', 20)->default('new');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'lead_no']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'owner_user_id']);
            $table->index(['tenant_id', 'department_id']);
            $table->index(['tenant_id', 'source']);
            $table->index(['tenant_id', 'customer_id']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('owner_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });

        Schema::create('lead_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('from_user_id')->nullable();
            $table->unsignedBigInteger('to_user_id')->nullable();
            $table->string('action', 20);
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'lead_id']);
            $table->index(['tenant_id', 'created_at']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('lead_id')->references('id')->on('leads')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_assignments');
        Schema::dropIfExists('leads');
    }
};

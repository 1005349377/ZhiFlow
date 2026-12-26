<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->change();
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->after('id');
            $table->unsignedBigInteger('department_id')->nullable()->after('tenant_id');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('status', 20)->default('active')->after('password');
            $table->string('data_scope', 30)->default('self')->after('status');
            $table->timestamp('last_login_at')->nullable()->after('data_scope');
            $table->softDeletes();

            $table->unique(['tenant_id', 'email']);
            $table->unique(['tenant_id', 'phone']);
            $table->index(['tenant_id', 'department_id']);
            $table->index(['tenant_id', 'status']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropForeign(['department_id']);
            $table->dropUnique(['tenant_id', 'email']);
            $table->dropUnique(['tenant_id', 'phone']);
            $table->dropIndex(['tenant_id', 'department_id']);
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropColumn([
                'tenant_id',
                'department_id',
                'phone',
                'status',
                'data_scope',
                'last_login_at',
                'deleted_at',
            ]);
            $table->string('email')->nullable(false)->unique()->change();
        });
    }
};

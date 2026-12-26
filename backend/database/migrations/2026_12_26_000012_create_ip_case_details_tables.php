<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ip_cases', function (Blueprint $table) {
            $table->unsignedBigInteger('department_id')->nullable()->after('owner_user_id');
            $table->index(['tenant_id', 'handler_user_id']);
            $table->index(['tenant_id', 'department_id']);
            $table->index(['tenant_id', 'next_deadline_at']);
        });

        // 回填已有案件（如 Phase 4 由订单生成的案件）的所属部门
        DB::table('ip_cases')
            ->whereNull('department_id')
            ->update([
                'department_id' => DB::raw('(SELECT department_id FROM users WHERE users.id = ip_cases.owner_user_id)'),
            ]);

        Schema::create('ip_case_parties', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('ip_case_id');
            $table->string('party_type', 30);
            $table->string('name', 200);
            $table->string('identifier', 100)->nullable();
            $table->string('contact_info', 500)->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'ip_case_id']);
            $table->index(['tenant_id', 'party_type']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('ip_case_id')->references('id')->on('ip_cases')->cascadeOnDelete();
        });

        Schema::create('ip_case_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('ip_case_id');
            $table->string('event_type', 50);
            $table->date('event_date');
            $table->string('title', 200);
            $table->text('content')->nullable();
            $table->unsignedBigInteger('operator_user_id')->nullable();
            $table->dateTime('next_deadline_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'ip_case_id']);
            $table->index(['tenant_id', 'event_date']);
            $table->index(['tenant_id', 'next_deadline_at']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('ip_case_id')->references('id')->on('ip_cases')->cascadeOnDelete();
        });

        Schema::create('ip_case_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('ip_case_id');
            $table->string('file_name', 255);
            $table->string('file_path', 500);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'ip_case_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('ip_case_id')->references('id')->on('ip_cases')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_case_attachments');
        Schema::dropIfExists('ip_case_events');
        Schema::dropIfExists('ip_case_parties');

        Schema::table('ip_cases', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'handler_user_id']);
            $table->dropIndex(['tenant_id', 'department_id']);
            $table->dropIndex(['tenant_id', 'next_deadline_at']);
            $table->dropColumn('department_id');
        });
    }
};

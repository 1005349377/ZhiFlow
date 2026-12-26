<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dictionaries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('status', 20)->default('active');
            $table->string('remark', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->foreign('tenant_id')->references('id')->on('tenants');
        });

        Schema::create('dictionary_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('dictionary_id');
            $table->string('label', 100);
            $table->string('value', 100);
            $table->integer('sort')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'dictionary_id', 'value']);
            $table->index(['tenant_id', 'dictionary_id']);

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('dictionary_id')->references('id')->on('dictionaries')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dictionary_items');
        Schema::dropIfExists('dictionaries');
    }
};

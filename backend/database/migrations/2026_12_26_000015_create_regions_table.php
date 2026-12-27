<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('parent_code', 20)->nullable();
            $table->string('level', 20);
            $table->string('center_lng', 30)->nullable();
            $table->string('center_lat', 30)->nullable();
            $table->timestamps();

            $table->index(['level', 'parent_code']);
            $table->index('parent_code');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('province_code', 20)->nullable();
            $table->string('city_code', 20)->nullable();
            $table->string('district_code', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['province_code', 'city_code', 'district_code']);
        });

        Schema::dropIfExists('regions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('internet_package_id')->constrained('internet_packages')->cascadeOnDelete();
            $table->foreignId('network_router_id')->constrained('network_routers')->cascadeOnDelete();
            $table->unique(['internet_package_id', 'network_router_id']);
        });

        Schema::table('internet_packages', function (Blueprint $table) {
            $table->dropColumn('is_offered');
        });
    }

    public function down(): void
    {
        Schema::table('internet_packages', function (Blueprint $table) {
            $table->boolean('is_offered')->default(false)->after('is_active');
        });

        Schema::dropIfExists('package_offers');
    }
};

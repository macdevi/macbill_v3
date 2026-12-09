<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_onus', function (Blueprint $table): void {
            $table->unsignedInteger('distance_m')->nullable()->after('rx_power');
        });
    }

    public function down(): void
    {
        Schema::table('olt_onus', function (Blueprint $table): void {
            $table->dropColumn('distance_m');
        });
    }
};

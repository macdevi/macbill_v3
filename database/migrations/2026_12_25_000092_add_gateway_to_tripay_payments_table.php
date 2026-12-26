<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tripay_payments', function (Blueprint $table) {
            $table->string('gateway', 20)->default('tripay')->after('method_code');
            $table->index(['gateway', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('tripay_payments', function (Blueprint $table) {
            $table->dropIndex(['gateway', 'status']);
            $table->dropColumn('gateway');
        });
    }
};

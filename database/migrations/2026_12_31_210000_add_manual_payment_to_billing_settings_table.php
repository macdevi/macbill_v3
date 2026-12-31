<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->string('manual_bank_name', 60)->nullable();
            $table->string('manual_account_number', 40)->nullable();
            $table->string('manual_account_holder', 100)->nullable();
            $table->string('manual_admin_whatsapp', 30)->nullable();
            $table->string('manual_qris_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->dropColumn([
                'manual_bank_name', 'manual_account_number', 'manual_account_holder',
                'manual_admin_whatsapp', 'manual_qris_path',
            ]);
        });
    }
};

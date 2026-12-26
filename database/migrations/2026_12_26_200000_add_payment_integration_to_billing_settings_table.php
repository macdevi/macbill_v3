<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->string('payment_gateway', 20)->nullable();
            $table->string('midtrans_mode', 12)->nullable();
            $table->text('midtrans_server_key')->nullable();
            $table->text('midtrans_signature_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->dropColumn([
                'payment_gateway', 'midtrans_mode',
                'midtrans_server_key', 'midtrans_signature_key',
            ]);
        });
    }
};

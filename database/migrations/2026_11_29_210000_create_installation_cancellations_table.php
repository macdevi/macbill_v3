<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('installation_cancellations')) {
            throw new RuntimeException(
                'Tabel installation_cancellations sudah ada. Periksa pemasangan sebelumnya.'
            );
        }

        Schema::create('installation_cancellations', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->foreignId('customer_id')
                ->constrained()->restrictOnDelete();
            $table->foreignId('receipt_id')->nullable()
                ->constrained('billing_receipts')->restrictOnDelete();
            $table->foreignId('expense_id')->nullable()
                ->constrained('expenses')->restrictOnDelete();
            $table->foreignId('refund_expense_id')->nullable()
                ->constrained('expenses')->restrictOnDelete();
            $table->foreignId('device_receipt_id')->nullable()
                ->constrained('billing_receipts')->restrictOnDelete();
            $table->unsignedBigInteger('refund_amount')->default(0);
            $table->unsignedBigInteger('device_value')->default(0);
            $table->string('reason', 1000);
            $table->string('mode', 20);
            $table->foreignId('created_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('created_by_name', 255);
            $table->timestamps();
            $table->unique('customer_id');
            $table->unique('receipt_id');
        });
    }

    public function down(): void
    {
        if (DB::table('installation_cancellations')->exists()) {
            throw new RuntimeException(
                'Rollback ditolak karena tabel pembatalan pemasangan berisi data.'
            );
        }

        Schema::drop('installation_cancellations');
    }
};

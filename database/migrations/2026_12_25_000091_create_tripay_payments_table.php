<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tripay_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_uuid')->unique();
            $table->foreignId('customer_id')
                ->constrained()->restrictOnDelete();

            // Terisi selama upaya masih pending. UNIQUE: satu upaya aktif per pelanggan.
            $table->unsignedBigInteger('open_customer_id')->nullable()->unique();

            $table->string('kind', 20);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('fee_customer')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);

            $table->string('method_code', 30);
            $table->string('merchant_ref', 60)->unique();
            $table->string('tripay_reference', 60)->nullable()->unique();
            $table->string('status', 20)->default('pending');

            $table->string('pay_code', 120)->nullable();
            $table->text('qr_url')->nullable();
            $table->text('checkout_url')->nullable();

            $table->timestamp('expired_at')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->foreignId('receipt_id')->nullable()
                ->constrained('billing_receipts')->restrictOnDelete();

            $table->json('priority_ids')->nullable();
            $table->json('raw_create')->nullable();
            $table->json('raw_callback')->nullable();

            $table->timestamps();
            $table->index(['customer_id', 'status']);
            $table->index(['status', 'expired_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('tripay_payments')->exists()) {
            throw new RuntimeException(
                'Rollback ditolak karena tripay_payments berisi riwayat transaksi.'
            );
        }

        Schema::drop('tripay_payments');
    }
};

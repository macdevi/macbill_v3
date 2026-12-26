<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_usage_cursors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_rx')->default(0);
            $table->unsignedBigInteger('last_tx')->default(0);
            $table->boolean('session_up')->default(false);
            $table->dateTime('polled_at')->nullable();
        });

        Schema::create('customer_usage_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('rx_bytes')->default(0);
            $table->unsignedBigInteger('tx_bytes')->default(0);
            $table->unique(['customer_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_usage_periods');
        Schema::dropIfExists('customer_usage_cursors');
    }
};

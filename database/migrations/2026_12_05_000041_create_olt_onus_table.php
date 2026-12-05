<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_onus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('olt_id')->constrained('olts')->cascadeOnDelete();
            $table->unsignedBigInteger('snmp_index');
            $table->unsignedSmallInteger('pon_port');
            $table->unsignedSmallInteger('onu_number');
            $table->string('name', 100)->nullable();
            $table->string('mac', 17)->nullable();
            $table->string('vendor', 50)->nullable();
            $table->string('model', 50)->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->decimal('rx_power', 6, 2)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['olt_id', 'snmp_index']);
            $table->index(['olt_id', 'pon_port']);
            $table->index('mac');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_onus');
    }
};

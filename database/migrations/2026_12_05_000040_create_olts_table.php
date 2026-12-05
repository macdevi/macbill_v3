<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('vendor', 20);
            $table->string('host', 253);
            $table->unsignedInteger('snmp_port')->default(161);
            $table->string('snmp_version', 3)->default('2c');
            $table->text('snmp_community');
            $table->unsignedSmallInteger('pon_ports')->nullable();
            $table->foreignId('wilayah_id')->nullable()
                ->constrained('wilayah')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olts');
    }
};

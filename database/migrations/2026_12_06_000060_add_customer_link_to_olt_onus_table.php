<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_onus', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable()->unique()->after('mac');
            $table->string('linked_by', 100)->nullable()->after('customer_id');
            $table->timestamp('linked_at')->nullable()->after('linked_by');
        });
    }

    public function down(): void
    {
        Schema::table('olt_onus', function (Blueprint $table) {
            $table->dropUnique(['customer_id']);
            $table->dropColumn(['customer_id', 'linked_by', 'linked_at']);
        });
    }
};

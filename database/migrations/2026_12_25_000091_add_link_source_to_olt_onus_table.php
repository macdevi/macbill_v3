<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olt_onus', function (Blueprint $table) {
            $table->string('link_source', 10)->nullable()->after('linked_by');
        });

        DB::table('olt_onus')
            ->where('linked_by', 'otomatis')
            ->update(['link_source' => 'auto']);
    }

    public function down(): void
    {
        Schema::table('olt_onus', function (Blueprint $table) {
            $table->dropColumn('link_source');
        });
    }
};

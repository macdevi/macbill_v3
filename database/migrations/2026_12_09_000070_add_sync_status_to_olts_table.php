<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('olts', function (Blueprint $table) {
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->unsignedInteger('last_sync_count')->nullable();
            $table->string('last_sync_error', 255)->nullable();
            $table->timestamp('failing_since')->nullable();
            $table->boolean('needs_resync')->default(false);
            $table->boolean('empty_suspect')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('olts', function (Blueprint $table) {
            $table->dropColumn([
                'last_attempt_at', 'last_synced_at', 'last_sync_count',
                'last_sync_error', 'failing_since', 'needs_resync', 'empty_suspect',
            ]);
        });
    }
};

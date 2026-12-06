<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('olt_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('olt_id')->constrained('olts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['olt_id', 'user_id']);
        });

        $rows = DB::table('olts')
            ->join('wilayah_user', 'wilayah_user.wilayah_id', '=', 'olts.wilayah_id')
            ->select('olts.id as olt_id', 'wilayah_user.user_id')
            ->distinct()
            ->get()
            ->map(fn ($row): array => ['olt_id' => $row->olt_id, 'user_id' => $row->user_id])
            ->all();

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('olt_user')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_user');
    }
};

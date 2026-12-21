<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_targets', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20);
            $table->string('name', 80);
            $table->string('url', 255);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('service_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_target_id')->constrained()->cascadeOnDelete();
            $table->string('status', 8);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->unsignedSmallInteger('http_code')->nullable();
            $table->timestamp('checked_at')->index();
            $table->index(['service_target_id', 'checked_at']);
        });

        $targets = [
            ['sosmed', 'Facebook', 'https://www.facebook.com'],
            ['sosmed', 'Instagram', 'https://www.instagram.com'],
            ['sosmed', 'WhatsApp Web', 'https://web.whatsapp.com'],
            ['sosmed', 'TikTok', 'https://www.tiktok.com'],
            ['sosmed', 'X', 'https://x.com'],
            ['sosmed', 'YouTube', 'https://www.youtube.com'],
            ['sosmed', 'Telegram Web', 'https://web.telegram.org'],
            ['sosmed', 'Google', 'https://www.google.com'],
            ['shop', 'Shopee', 'https://shopee.co.id'],
            ['shop', 'Lazada', 'https://www.lazada.co.id'],
            ['game', 'Mobile Legends', 'https://www.mobilelegends.com'],
            ['game', 'Free Fire', 'https://ff.garena.com'],
            ['game', 'PUBG Mobile', 'https://www.pubgmobile.com'],
            ['game', 'Roblox', 'https://www.roblox.com'],
            ['game', 'Steam', 'https://store.steampowered.com'],
            ['game', 'Discord', 'https://discord.com'],
        ];

        $now = now();
        $rows = [];
        foreach ($targets as $index => [$category, $name, $url]) {
            $rows[] = [
                'category' => $category,
                'name' => $name,
                'url' => $url,
                'enabled' => true,
                'sort' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('service_targets')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('service_checks');
        Schema::dropIfExists('service_targets');
    }
};

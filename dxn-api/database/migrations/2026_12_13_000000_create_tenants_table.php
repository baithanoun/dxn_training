<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 32)->unique();
            $table->string('status', 16)->default('active');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        $name = 'حكاية تميّز';
        if (Schema::hasTable('settings')) {
            $raw = DB::table('settings')->where('key', 'team_name')->value('value');
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_string($decoded) && $decoded !== '') {
                    $name = $decoded;
                }
            }
        }

        DB::table('tenants')->insert([
            'name' => $name,
            'code' => 'dxn',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};

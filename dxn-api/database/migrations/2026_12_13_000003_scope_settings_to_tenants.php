<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants');
            $table->string('key');
            $table->json('value');
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
            $table->index(['tenant_id', 'key']);
        });

        $defaultId = DB::table('tenants')->where('is_default', true)->value('id');
        $rows = DB::table('settings')->get(['key', 'value', 'created_at', 'updated_at'])
            ->map(fn ($row) => [
                'tenant_id' => $defaultId,
                'key' => $row->key,
                'value' => $row->value,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])
            ->all();
        if ($rows !== []) {
            DB::table('settings_new')->insert($rows);
        }

        Schema::drop('settings');
        Schema::rename('settings_new', 'settings');
    }

    public function down(): void
    {
        Schema::create('settings_new', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value');
            $table->timestamps();
        });

        $defaultId = DB::table('tenants')->where('is_default', true)->value('id');
        $rows = DB::table('settings')->where('tenant_id', $defaultId)
            ->get(['key', 'value', 'created_at', 'updated_at'])
            ->map(fn ($row) => [
                'key' => $row->key,
                'value' => $row->value,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ])
            ->all();
        if ($rows !== []) {
            DB::table('settings_new')->insert($rows);
        }

        Schema::drop('settings');
        Schema::rename('settings_new', 'settings');
    }
};

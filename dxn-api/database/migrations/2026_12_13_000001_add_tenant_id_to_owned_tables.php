<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const OWNED_TABLES = ['users', 'sections', 'skills', 'levels', 'analytics_events'];

    public function up(): void
    {
        foreach (self::OWNED_TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('tenant_id')->nullable()->constrained('tenants');
            });
        }

        $defaultId = DB::table('tenants')->where('is_default', true)->value('id');
        foreach (self::OWNED_TABLES as $table) {
            DB::table($table)->update(['tenant_id' => $defaultId]);
        }
    }

    public function down(): void
    {
        foreach (self::OWNED_TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['tenant_id']);
            });
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('tenant_id');
            });
        }
    }
};

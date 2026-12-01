<?php

use App\Support\Authorization\PermissionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Political Party > Dashboard (owner, 2026-12-01): candidates and agents by
 * province, district and commune. Its own permission, so the menu can be
 * hidden by itself. Every role that can view Candidates & Agents gets it:
 * they already see the same counts on its Summary tab.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistry::class)->sync();
        $dashboard = DB::table('permissions')->where('slug', 'party-dashboard.view')->value('id');
        $members = DB::table('permissions')->where('slug', 'commune-members.view')->value('id');
        $rows = DB::table('permission_role')->where('permission_id', $members)->pluck('role_id')
            ->map(fn ($roleId) => ['role_id' => $roleId, 'permission_id' => $dashboard])->all();
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('permission_role')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->where('slug', 'party-dashboard.view')->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
    }
};

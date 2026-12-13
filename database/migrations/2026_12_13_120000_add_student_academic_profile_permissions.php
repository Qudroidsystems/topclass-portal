<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permissions for the Student Academic Profile page, granted to the admin roles.
 * Assign them to other roles (e.g. Principal, Class Teacher) from Roles & Permissions.
 */
return new class extends Migration
{
    private array $permissions = [
        'View student-academic-profile',
        'Compare student-academic-profile',
        'Export student-academic-profile',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) return;

        $now = now();
        $ids = [];
        foreach ($this->permissions as $name) {
            $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            if (Schema::hasColumn('permissions', 'title')) {
                DB::table('permissions')->where('id', $id)->update(['title' => 'Student Academic Profile']);
            }
            $ids[] = $id;
        }

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $roleIds = DB::table('roles')->whereIn('name', ['Super Admin', 'Admin', 'Administrator', 'super-admin', 'admin'])->pluck('id');
            foreach ($roleIds as $rid) {
                foreach ($ids as $pid) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
                }
            }
        }

        try { app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions(); } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) return;
        $ids = DB::table('permissions')->whereIn('name', $this->permissions)->pluck('id');
        if (Schema::hasTable('role_has_permissions')) DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        if (Schema::hasTable('model_has_permissions')) DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        try { app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions(); } catch (\Throwable $e) {}
    }
};

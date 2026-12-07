<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'exam-results.view',
        'exam-results.create',
        'exam-results.edit',
        'exam-results.replace',
        'exam-results.delete',
        'exam-results.download',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);
        }

        $roleGrants = [
            'super-admin' => self::PERMISSIONS,
            'admin' => self::PERMISSIONS,
            'veterinario' => [
                'exam-results.view',
                'exam-results.create',
                'exam-results.edit',
                'exam-results.replace',
                'exam-results.download',
            ],
            'recepcionista' => [
                'exam-results.view',
                'exam-results.create',
                'exam-results.download',
            ],
            'tecnico' => [
                'exam-results.view',
                'exam-results.create',
                'exam-results.download',
            ],
        ];

        foreach ($roleGrants as $roleName => $perms) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($perms);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

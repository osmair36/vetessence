<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'clinical-library.view',
        'clinical-library.manage',
        'clinical-library.review',
        'clinical-library.approve',
        'attendance-templates.manage',
        'pharmacology.evaluate',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $roleGrants = [
            'super-admin' => self::PERMISSIONS,
            'admin' => ['clinical-library.view', 'clinical-library.manage', 'clinical-library.review', 'attendance-templates.manage', 'pharmacology.evaluate'],
            'veterinario' => self::PERMISSIONS,
            'tecnico' => ['clinical-library.view', 'pharmacology.evaluate'],
        ];

        foreach ($roleGrants as $slug => $perms) {
            $role = Role::where('slug', $slug)->orWhere('name', $slug)->first();
            if ($role) {
                $role->givePermissionTo($perms);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::whereIn('name', self::PERMISSIONS)
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'schedule.consolidated.view',
        'schedule.fit-in',
        'resources.view',
        'resources.manage',
        'waitlist.view',
        'waitlist.manage',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $roleGrants = [
            'super-admin' => self::PERMISSIONS,
            'admin' => self::PERMISSIONS,
            'gerente' => self::PERMISSIONS,
            'veterinario' => ['schedule.consolidated.view', 'schedule.fit-in', 'resources.view', 'waitlist.view', 'waitlist.manage'],
            'recepcionista' => ['schedule.consolidated.view', 'schedule.fit-in', 'resources.view', 'waitlist.view', 'waitlist.manage'],
            'recepcao' => ['schedule.consolidated.view', 'schedule.fit-in', 'resources.view', 'waitlist.view', 'waitlist.manage'],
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private array $permissions = [
        'crm.view',
        'crm.contacts.create',
        'crm.segments.manage',
        'tutor-account.view',
        'tutor-account.credit',
        'tutor-account.debit',
        'tutor-account.adjust',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->permissions as $name) {
            Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
        }

        $fullIdentifiers = [
            'super-admin', 'Super Administrador',
            'admin', 'Administrador',
            'branch-admin', 'Administrador Unidade', 'Administrador de Unidade',
            'super-financial', 'Super Financeiro',
            'financial', 'Financeiro',
        ];

        $receptionIdentifiers = [
            'receptionist', 'Recepção', 'Recepcionista', 'Atendente',
        ];

        $receptionPerms = [
            'crm.view',
            'crm.contacts.create',
            'tutor-account.view',
            'tutor-account.credit',
        ];

        $hasSlugColumn = Schema::hasColumn('roles', 'slug');

        $fullRoles = Role::where('guard_name', 'web')
            ->where(function ($q) use ($fullIdentifiers, $hasSlugColumn) {
                $q->whereIn('name', $fullIdentifiers);
                if ($hasSlugColumn) {
                    $q->orWhereIn('slug', $fullIdentifiers);
                }
            })
            ->get();

        foreach ($fullRoles as $role) {
            $role->givePermissionTo($this->permissions);
        }

        $recepRoles = Role::where('guard_name', 'web')
            ->where(function ($q) use ($receptionIdentifiers, $hasSlugColumn) {
                $q->whereIn('name', $receptionIdentifiers);
                if ($hasSlugColumn) {
                    $q->orWhereIn('slug', $receptionIdentifiers);
                }
            })
            ->get();

        foreach ($recepRoles as $role) {
            $role->givePermissionTo($receptionPerms);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', $this->permissions)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

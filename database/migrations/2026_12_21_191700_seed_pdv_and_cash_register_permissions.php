<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private array $permissions = [
        'pdv.access',
        'pdv.discount',
        'pdv.cancel',
        'pdv.refund',
        'cash-register.open',
        'cash-register.supply',
        'cash-register.bleed',
        'cash-register.close',
        'cash-register.reports',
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

        $fullAccessIdentifiers = [
            'super-admin', 'Super Administrador',
            'admin', 'Administrador',
            'branch-admin', 'Administrador Unidade', 'Administrador de Unidade',
            'super-financial', 'Super Financeiro',
            'financial', 'Financeiro',
        ];

        $receptionistIdentifiers = [
            'receptionist', 'Recepção', 'Recepcionista', 'Atendente',
        ];

        $receptionistPerms = [
            'pdv.access',
            'pdv.cancel',
            'cash-register.open',
            'cash-register.supply',
            'cash-register.close',
        ];

        $hasSlugColumn = Schema::hasColumn('roles', 'slug');

        $fullRoles = Role::where('guard_name', 'web')
            ->where(function ($q) use ($fullAccessIdentifiers, $hasSlugColumn) {
                $q->whereIn('name', $fullAccessIdentifiers);
                if ($hasSlugColumn) {
                    $q->orWhereIn('slug', $fullAccessIdentifiers);
                }
            })
            ->get();

        foreach ($fullRoles as $role) {
            $role->givePermissionTo($this->permissions);
        }

        $recepRoles = Role::where('guard_name', 'web')
            ->where(function ($q) use ($receptionistIdentifiers, $hasSlugColumn) {
                $q->whereIn('name', $receptionistIdentifiers);
                if ($hasSlugColumn) {
                    $q->orWhereIn('slug', $receptionistIdentifiers);
                }
            })
            ->get();

        foreach ($recepRoles as $role) {
            $role->givePermissionTo($receptionistPerms);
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

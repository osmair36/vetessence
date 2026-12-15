<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\VaccineProtocol;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as SpatieRole;

class ApplyClinicMasterSetupCommand extends Command
{
    protected $signature = 'clinic:apply-master-setup {--dry-run : Simula todas as alterações sem gravar no banco}';

    protected $description = 'Aplica de forma auditável e idempotente: CNPJ oficial, Dra. Danieli CRMV-PR 10554, Dra. Joelma CRMV-PR 08147, restrição de login somente para super@vet.com, desativação de protocolos aprovados e configurações padrão de alertas de vencimento.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info('=== CONFIGURAÇÃO MESTRE AMIGO BICHO ===');
        $this->line('Modo: ' . ($dryRun ? 'SIMULAÇÃO (--dry-run)' : 'EXECUÇÃO REAL'));

        // 1. Validar super@vet.com ANTES de qualquer restrição de acesso
        $superUser = User::where('email', 'super@vet.com')->first();
        if (!$superUser) {
            $this->error('ABORTADO: conta administrativa super@vet.com não encontrada!');
            return self::FAILURE;
        }

        // 2. Atualizar CNPJ oficial na filial principal e em settings
        $mainBranch = Branch::where('is_main', true)->first() ?? Branch::orderBy('id')->first();
        if ($mainBranch) {
            $this->line("Filial #{$mainBranch->id} ({$mainBranch->name}): CNPJ {$mainBranch->cnpj} -> 14.961.720/0001-28");
            if (!$dryRun) {
                $mainBranch->update(['cnpj' => '14.961.720/0001-28']);
            }
        }
        if (!$dryRun) {
            Setting::set('clinic.cnpj', '14.961.720/0001-28');
        }

        // 3. Garantir super@vet.com ativo com acesso total
        $this->line("Conta administrativa #{$superUser->id} (super@vet.com): garantir is_active=true, can_login=true, super-admin");
        if (!$dryRun) {
            $superRole = Role::firstOrCreate(
                ['slug' => 'super-admin'],
                ['name' => 'super-admin', 'guard_name' => 'web']
            );
            $superUser->is_active = true;
            $superUser->can_login = true;
            $superUser->is_veterinarian = false;
            if (!$superUser->role_id) {
                $superUser->role_id = $superRole->id;
            }
            $superUser->save();
            if (SpatieRole::where('name', 'super-admin')->where('guard_name', 'web')->exists()) {
                $superUser->assignRole('super-admin');
            }
        }

        // 4. Garantir Dra. Joelma Scarabelli Neves (CRMV-PR 08147) e Dra. Danieli Cristiane Martins Hafemann (CRMV-PR 10554)
        $vetRole = Role::where('slug', 'veterinario')->first()
            ?? Role::firstOrCreate(['slug' => 'veterinario'], ['name' => 'Veterinário', 'guard_name' => 'web']);

        $joelma = User::where('email', 'vet@vet.com')
            ->orWhere('name', 'like', '%Joelma Scarabelli%')
            ->first();

        if ($joelma) {
            $this->line("Veterinária #{$joelma->id} ({$joelma->name}): garantir CRMV-PR 08147, is_veterinarian=true, is_active=true, can_login=false");
            if (!$dryRun) {
                $joelma->update([
                    'name' => 'Dra. Joelma Scarabelli Neves',
                    'crmv' => 'CRMV-PR 08147',
                    'is_veterinarian' => true,
                    'is_active' => true,
                    'can_login' => false,
                    'role_id' => $joelma->role_id ?: $vetRole->id,
                    'branch_id' => $joelma->branch_id ?: $mainBranch?->id,
                ]);
                $joelma->tokens()->delete();
            }
        }

        $danieli = User::where('name', 'like', '%Danieli%Hafemann%')
            ->orWhere('email', 'danieli@amigobicho.com.br')
            ->first();

        if ($danieli) {
            $this->line("Veterinária existente #{$danieli->id} ({$danieli->name}): atualizar para Danieli Cristiane Martins Hafemann, CRMV-PR 10554, can_login=false");
            if (!$dryRun) {
                $danieli->update([
                    'name' => 'Danieli Cristiane Martins Hafemann',
                    'crmv' => 'CRMV-PR 10554',
                    'is_veterinarian' => true,
                    'is_active' => true,
                    'can_login' => false,
                    'role_id' => $danieli->role_id ?: $vetRole->id,
                    'branch_id' => $danieli->branch_id ?: $mainBranch?->id,
                ]);
                $danieli->tokens()->delete();
            }
        } else {
            $this->line('Criar veterinária: Danieli Cristiane Martins Hafemann (CRMV-PR 10554, can_login=false)');
            if (!$dryRun) {
                $danieli = User::create([
                    'name' => 'Danieli Cristiane Martins Hafemann',
                    'email' => 'danieli@amigobicho.com.br',
                    'password' => Hash::make(Str::random(32)),
                    'crmv' => 'CRMV-PR 10554',
                    'is_veterinarian' => true,
                    'is_active' => true,
                    'can_login' => false,
                    'role_id' => $vetRole->id,
                    'branch_id' => $mainBranch?->id,
                ]);
            }
        }

        // 5. Desativar todas as demais contas (preservando 100% do histórico e auditoria)
        $keepActiveIds = array_values(array_filter([
            $superUser->id,
            $joelma?->id,
            $danieli?->id,
        ]));

        $otherUsers = User::whereNotIn('id', $keepActiveIds)->get();
        $deactivatedCount = 0;
        foreach ($otherUsers as $other) {
            if ($other->is_active || $other->can_login) {
                $this->line("Desativar usuário #{$other->id} ({$other->name} <{$other->email}>): is_active=false, can_login=false");
                $deactivatedCount++;
                if (!$dryRun) {
                    $other->update([
                        'is_active' => false,
                        'can_login' => false,
                    ]);
                    $other->tokens()->delete();
                    $other->forceFill(['remember_token' => Str::random(60)])->save();
                }
            }
        }
        $this->line("Total de contas desativadas nesta execução: {$deactivatedCount}");

        // 6. Desativar protocolos de vacinas aprovados (4 equinos + Leishmaniose canina) preservando histórico
        $protocolsToDisable = VaccineProtocol::where('is_active', true)
            ->where(function ($q) {
                $q->where('species', 'equine')
                  ->orWhere(function ($sub) {
                      $sub->where('species', 'canine')
                          ->where('vaccine_name', 'like', '%Leishmaniose%');
                  });
            })
            ->get();

        foreach ($protocolsToDisable as $protocol) {
            $this->line("Desativar protocolo #{$protocol->id} ({$protocol->species} / {$protocol->vaccine_name})");
            if (!$dryRun) {
                $protocol->update(['is_active' => false]);
            }
        }
        $this->line('Protocolos desativados nesta execução: ' . $protocolsToDisable->count());

        // 7. Configurações iniciais dos 3 avisos automáticos de vencimento de produtos (editáveis na interface)
        $defaults = [
            'product_expiry.alert_1_days' => '30',
            'product_expiry.alert_2_days' => '15',
            'product_expiry.alert_3_days' => '7',
        ];
        foreach ($defaults as $key => $defaultValue) {
            if (Setting::get($key) === null) {
                $this->line("Definir configuração inicial {$key} = {$defaultValue}");
                if (!$dryRun) {
                    Setting::set($key, $defaultValue);
                }
            }
        }

        $this->info($dryRun ? 'SIMULAÇÃO concluída sem alterações.' : 'Configuração mestre aplicada com sucesso!');
        return self::SUCCESS;
    }
}

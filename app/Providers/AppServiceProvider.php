<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Pagination\Paginator;
use App\Rules\Cpf;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
    }

    public function boot()
    {
        @ini_set('memory_limit', '512M');

        // Alta performance SQLite (WAL, cache 64MB, memory-mapped I/O)
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\ConnectionEstablished::class, function ($event) {
            if ($event->connection->getDriverName() === 'sqlite') {
                $event->connection->statement('PRAGMA synchronous = NORMAL;');
                $event->connection->statement('PRAGMA cache_size = -64000;');
                $event->connection->statement('PRAGMA mmap_size = 268435456;');
                $event->connection->statement('PRAGMA temp_store = MEMORY;');
            }
        });

        Paginator::useBootstrapFour();
        Paginator::defaultView('vendor.pagination.default');
        Paginator::defaultSimpleView('vendor.pagination.simple-default');

        Validator::extend('cpf', function ($attribute, $value, $parameters, $validator) {
            return (new Cpf)->passes($attribute, $value);
        });

        $this->registerGates();
    }

    protected function registerGates()
    {
        Gate::before(function ($user, $ability) {
            if ($user instanceof \App\Models\User && $user->hasRole(['super-admin', 'admin'])) {
                return true;
            }
        });

        // Admin
        Gate::define('admin', fn($user) => $user->checkPermissionTo('admin.view'));
        Gate::define('unidades', fn($user) => $user->checkPermissionTo('branches.view'));
        Gate::define('configuracoes', fn($user) => $user->checkPermissionTo('configuracoes.view'));

        // HR
        Gate::define('departments.view', fn($user) => $user->checkPermissionTo('departments.view'));
        Gate::define('positions.view', fn($user) => $user->checkPermissionTo('positions.view'));
        Gate::define('employees.view', fn($user) => $user->checkPermissionTo('employees.view'));

        // Cadastro
        Gate::define('tutores', fn($user) => $user->checkPermissionTo('tutors.view'));
        Gate::define('pets', fn($user) => $user->checkPermissionTo('pets.view'));
        Gate::define('convenios', fn($user) => $user->checkPermissionTo('convenios.view'));

        // Atendimento
        Gate::define('atendimentos', fn($user) => $user->checkPermissionTo('appointments.view'));
        Gate::define('prontuarios', fn($user) => $user->checkPermissionTo('medical-records.view'));
        Gate::define('vacinas', fn($user) => $user->checkPermissionTo('vaccinations.view'));
        Gate::define('exames', fn($user) => $user->checkPermissionTo('exams.view'));
        Gate::define('cirurgias', fn($user) => $user->checkPermissionTo('surgeries.view'));
        Gate::define('prescricoes', fn($user) => $user->checkPermissionTo('prescriptions.view'));
        Gate::define('hospitalizacao', fn($user) => $user->checkPermissionTo('hospitalizations.view'));
        Gate::define('laboratorio', fn($user) => $user->checkPermissionTo('laboratory.view'));
        Gate::define('imagem', fn($user) => $user->checkPermissionTo('imaging.view'));
        Gate::define('exam-results.view', fn($user) => $user->checkPermissionTo('exam-results.view'));
        Gate::define('exam-results.create', fn($user) => $user->checkPermissionTo('exam-results.create'));
        Gate::define('exam-results.edit', fn($user) => $user->checkPermissionTo('exam-results.edit'));
        Gate::define('exam-results.replace', fn($user) => $user->checkPermissionTo('exam-results.replace'));
        Gate::define('exam-results.delete', fn($user) => $user->checkPermissionTo('exam-results.delete'));
        Gate::define('exam-results.download', fn($user) => $user->checkPermissionTo('exam-results.download'));
        Gate::define('referral', fn($user) => $user->checkPermissionTo('referrals.view'));
        Gate::define('parasitario', fn($user) => $user->checkPermissionTo('parasite-controls.view'));
        Gate::define('protocolo-vacinas', fn($user) => $user->checkPermissionTo('vaccine-protocols.view'));
        Gate::define('lembrete-vacinas', fn($user) => $user->checkPermissionTo('vaccination-reminders.view'));
        Gate::define('teleconsulta', fn($user) => $user->checkPermissionTo('teleconsultations.view'));
        Gate::define('agendamento-online', fn($user) => $user->checkPermissionTo('online-bookings.view'));
        Gate::define('interacao-medicamentosa', fn($user) => $user->checkPermissionTo('drug-interactions.view'));
        Gate::define('modelo-laudo', fn($user) => $user->checkPermissionTo('clinical-report-templates.view'));
        Gate::define('certificado-sanitario', fn($user) => $user->checkPermissionTo('health-certificates.view'));
        Gate::define('obito', fn($user) => $user->checkPermissionTo('pet-death-records.view'));
        Gate::define('servicos', fn($user) => $user->checkPermissionTo('services.view'));
        Gate::define('terapias', fn($user) => $user->checkPermissionTo('therapy-sessions.view'));
        Gate::define('hospedagem', fn($user) => $user->checkPermissionTo('boardings.view'));
        Gate::define('zoonoses', fn($user) => $user->checkPermissionTo('zoonotic-diseases.view'));
        Gate::define('plano-tratamento', fn($user) => $user->checkPermissionTo('treatment-plans.view'));
        Gate::define('odontologia', fn($user) => $user->checkPermissionTo('dental-charts.view'));
        Gate::define('termo-consentimento', fn($user) => $user->checkPermissionTo('consent-forms.view'));
        Gate::define('controle-peso', fn($user) => $user->checkPermissionTo('weight-records.view'));

        // Financeiro
        Gate::define('financeiro', fn($user) => $user->checkPermissionTo('invoices.view'));
        Gate::define('gateway-pagamento', fn($user) => $user->checkPermissionTo('payment-gateways.view'));

        // PDV e Caixa (Etapa 1 — Evolução Funcional)
        Gate::define('pdv.access', fn($user) => $user->checkPermissionTo('pdv.access') || $user->checkPermissionTo('invoices.view'));
        Gate::define('pdv.discount', fn($user) => $user->checkPermissionTo('pdv.discount'));
        Gate::define('pdv.cancel', fn($user) => $user->checkPermissionTo('pdv.cancel') || $user->checkPermissionTo('invoices.edit'));
        Gate::define('pdv.refund', fn($user) => $user->checkPermissionTo('pdv.refund'));
        Gate::define('cash-register.open', fn($user) => $user->checkPermissionTo('cash-register.open') || $user->checkPermissionTo('invoices.view'));
        Gate::define('cash-register.supply', fn($user) => $user->checkPermissionTo('cash-register.supply'));
        Gate::define('cash-register.bleed', fn($user) => $user->checkPermissionTo('cash-register.bleed'));
        Gate::define('cash-register.close', fn($user) => $user->checkPermissionTo('cash-register.close') || $user->checkPermissionTo('invoices.view'));
        Gate::define('cash-register.reports', fn($user) => $user->checkPermissionTo('cash-register.reports') || $user->checkPermissionTo('invoices.view'));

        // Estoque
        Gate::define('estoque', fn($user) => $user->checkPermissionTo('products.view'));
        Gate::define('purchase-orders.view', fn($user) => $user->checkPermissionTo('purchase-orders.view'));
        Gate::define('purchase-orders.create', fn($user) => $user->checkPermissionTo('purchase-orders.create'));
        Gate::define('purchase-orders.edit', fn($user) => $user->checkPermissionTo('purchase-orders.edit'));
        Gate::define('purchase-orders.delete', fn($user) => $user->checkPermissionTo('purchase-orders.delete'));
        Gate::define('purchase-orders.approve', fn($user) => $user->checkPermissionTo('purchase-orders.approve'));
        Gate::define('purchase-orders.receive', fn($user) => $user->checkPermissionTo('purchase-orders.receive'));

        // Fase T
        Gate::define('drug-formulary.view', fn($user) => $user->checkPermissionTo('drug-formulary.view'));
        Gate::define('drug-formulary.create', fn($user) => $user->checkPermissionTo('drug-formulary.create'));
        Gate::define('drug-formulary.edit', fn($user) => $user->checkPermissionTo('drug-formulary.edit'));
        Gate::define('drug-formulary.delete', fn($user) => $user->checkPermissionTo('drug-formulary.delete'));
        Gate::define('stock.transfer', fn($user) => $user->checkPermissionTo('stock.transfer'));
        Gate::define('emergency-protocols.view', fn($user) => $user->checkPermissionTo('emergency-protocols.view'));
        Gate::define('emergency-protocols.create', fn($user) => $user->checkPermissionTo('emergency-protocols.create'));
        Gate::define('emergency-protocols.edit', fn($user) => $user->checkPermissionTo('emergency-protocols.edit'));
        Gate::define('emergency-protocols.delete', fn($user) => $user->checkPermissionTo('emergency-protocols.delete'));
        Gate::define('corporate-dashboard.view', fn($user) => $user->checkPermissionTo('corporate-dashboard.view'));
        Gate::define('system-update', fn($user) => $user->checkPermissionTo('system-update'));
        Gate::define('configuracoes.branding', fn($user) => $user->checkPermissionTo('configuracoes.branding'));
        Gate::define('docs.view', fn($user) => $user->checkPermissionTo('docs.view'));

        // Execution Maps
        Gate::define('execution-maps', fn($user) => $user->checkPermissionTo('execution-maps.view'));
        Gate::define('execution-maps.execute', fn($user) => $user->checkPermissionTo('execution-maps.execute'));
        Gate::define('execution-maps.manage', fn($user) => $user->checkPermissionTo('execution-maps.manage'));

        // Equipamentos
        Gate::define('integracao-equipamentos', fn($user) => $user->checkPermissionTo('lab-equipment.view'));

        // Comunicacao
        Gate::define('notificacoes', fn($user) => $user->checkPermissionTo('notification-logs.view'));
        Gate::define('nota-interna', fn($user) => $user->checkPermissionTo('staff-notes.view'));
        Gate::define('chat', fn($user) => $user->checkPermissionTo('chat.view'));

        // Agenda
        Gate::define('agenda-equipe', fn($user) => $user->checkPermissionTo('staff-schedules.view'));

        // Auditoria
        Gate::define('auditoria', fn($user) => $user->checkPermissionTo('audit-logs.view'));

        // Backup
        Gate::define('backup', fn($user) => $user->checkPermissionTo('backups.view') || $user->hasRole('admin'));

        // NFSe
        Gate::define('nfse.view', fn($user) => $user->checkPermissionTo('nfse.view'));
        Gate::define('nfse.emit', fn($user) => $user->checkPermissionTo('nfse.emit'));
        Gate::define('nfse.cancel', fn($user) => $user->checkPermissionTo('nfse.cancel'));
        Gate::define('nfse-config.edit', fn($user) => $user->checkPermissionTo('nfse-config.edit'));

        // NF-e
        Gate::define('nfe.view', fn($user) => $user->checkPermissionTo('nfe.view'));
        Gate::define('nfe.emit', fn($user) => $user->checkPermissionTo('nfe.emit'));
        Gate::define('nfe.cancel', fn($user) => $user->checkPermissionTo('nfe.cancel'));
        Gate::define('nfe-config.edit', fn($user) => $user->checkPermissionTo('nfe-config.edit'));

        // CRM e Conta-Corrente do Tutor (Etapa 2)
        Gate::define('crm.view', fn($user) => $user->checkPermissionTo('crm.view'));
        Gate::define('crm.contacts.create', fn($user) => $user->checkPermissionTo('crm.contacts.create'));
        Gate::define('crm.segments.manage', fn($user) => $user->checkPermissionTo('crm.segments.manage'));
        Gate::define('tutor-account.view', fn($user) => $user->checkPermissionTo('tutor-account.view'));
        Gate::define('tutor-account.credit', fn($user) => $user->checkPermissionTo('tutor-account.credit'));
        Gate::define('tutor-account.debit', fn($user) => $user->checkPermissionTo('tutor-account.debit'));
        Gate::define('tutor-account.adjust', fn($user) => $user->checkPermissionTo('tutor-account.adjust'));

        // Políticas Comerciais e Gestão de Preços (Etapa 3)
        Gate::define('pricing.view', fn($user) => $user->checkPermissionTo('pricing.view'));
        Gate::define('pricing.manage', fn($user) => $user->checkPermissionTo('pricing.manage'));
        Gate::define('pricing.bulk-adjust', fn($user) => $user->checkPermissionTo('pricing.bulk-adjust'));
        Gate::define('pricing.discount.tier1', fn($user) => $user->checkPermissionTo('pricing.discount.tier1'));
        Gate::define('pricing.discount.tier2', fn($user) => $user->checkPermissionTo('pricing.discount.tier2'));
        Gate::define('pricing.discount.unlimited', fn($user) => $user->checkPermissionTo('pricing.discount.unlimited'));

        // Estoque Operacional, Inventário Físico, Etiquetas e Scanner (Etapa 4)
        Gate::define('inventory-counts.view', fn($user) => $user->checkPermissionTo('inventory-counts.view'));
        Gate::define('inventory-counts.create', fn($user) => $user->checkPermissionTo('inventory-counts.create'));
        Gate::define('inventory-counts.approve', fn($user) => $user->checkPermissionTo('inventory-counts.approve'));
        Gate::define('labels.print', fn($user) => $user->checkPermissionTo('labels.print'));
        Gate::define('scanner.use', fn($user) => $user->checkPermissionTo('scanner.use'));
        Gate::define('stock.reorder.convert', fn($user) => $user->checkPermissionTo('stock.reorder.convert'));

        // Agenda Consolidada, Recursos Compartilhados e Lista de Espera (Etapa 5)
        Gate::define('schedule.consolidated.view', fn($user) => $user->checkPermissionTo('schedule.consolidated.view') || $user->checkPermissionTo('appointments.view'));
        Gate::define('schedule.fit-in', fn($user) => $user->checkPermissionTo('schedule.fit-in'));
        Gate::define('resources.view', fn($user) => $user->checkPermissionTo('resources.view'));
        Gate::define('resources.manage', fn($user) => $user->checkPermissionTo('resources.manage'));
        Gate::define('waitlist.view', fn($user) => $user->checkPermissionTo('waitlist.view'));
        Gate::define('waitlist.manage', fn($user) => $user->checkPermissionTo('waitlist.manage'));

        // Biblioteca Clínica, Farmacologia e Governança Editorial (Etapa 6)
        Gate::define('clinical-library.view', fn($user) => $user->checkPermissionTo('clinical-library.view') || $user->checkPermissionTo('medical-records.view'));
        Gate::define('clinical-library.manage', fn($user) => $user->checkPermissionTo('clinical-library.manage'));
        Gate::define('clinical-library.review', fn($user) => $user->checkPermissionTo('clinical-library.review'));
        Gate::define('clinical-library.approve', fn($user) => $user->checkPermissionTo('clinical-library.approve'));
        Gate::define('attendance-templates.manage', fn($user) => $user->checkPermissionTo('attendance-templates.manage'));
        Gate::define('pharmacology.evaluate', fn($user) => $user->checkPermissionTo('pharmacology.evaluate') || $user->checkPermissionTo('prescriptions.view'));
    }
}

<?php

namespace App\Services\Vaccination;

use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Pet;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use App\Services\Notification\NotificationChannel;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class VaccinationNotificationCenterService
{
    public const CACHE_STATS_KEY = 'vaccination_center_dashboard_stats';

    /** @var array<string, string> */
    protected array $protocolFamilies = [
        '001' => 'V10', '002' => 'V10', '003' => 'V10',
        '005' => 'GRIPE', '006' => 'GRIPE', '055' => 'GRIPE', '35' => 'GRIPE',
        '007' => 'GIARDIA', '008' => 'GIARDIA',
        '009' => 'FELOCEL_V4', '010' => 'FELOCEL_V4',
        '035' => 'QUINTUPLA_FELINA', '037' => 'QUINTUPLA_FELINA',
        '013' => 'FELOCELL_FELV', '014' => 'FELOCELL_FELV',
        '011' => 'VERMIFUGO', '032' => 'VERMIFUGO', '33' => 'VERMIFUGO', '111' => 'VERMIFUGO',
        '019' => 'ADVOCATE', '50' => 'ADVOCATE',
        '30' => 'REVOLUTION', '033' => 'REVOLUTION',
    ];

    public function __construct(
        protected NotificationService $notificationService,
    ) {}

    public function getSettings(): array
    {
        return [
            'auto_send_enabled' => Setting::get('vaccine_reminders.auto_send_enabled', '0') === '1',
            'enable_vaccinations' => Setting::get('vaccine_reminders.enable_vaccinations', '1') === '1',
            'remind_7_days_enabled' => Setting::get('vaccine_reminders.remind_7_days_enabled', '1') === '1',
            'remind_2_days_enabled' => Setting::get('vaccine_reminders.remind_2_days_enabled', '1') === '1',
            'remind_due_today_enabled' => Setting::get('vaccine_reminders.remind_due_today_enabled', '1') === '1',
            'remind_overdue_enabled' => Setting::get('vaccine_reminders.remind_overdue_enabled', '1') === '1',
            'enable_birthdays' => Setting::get('vaccine_reminders.enable_birthdays', '1') === '1',
            'enable_grooming' => Setting::get('vaccine_reminders.enable_grooming', '1') === '1',
            'grooming_remind_1_day_enabled' => Setting::get('vaccine_reminders.grooming_remind_1_day_enabled', '1') === '1',
            'grooming_remind_today_enabled' => Setting::get('vaccine_reminders.grooming_remind_today_enabled', '1') === '1',
            'overdue_interval_days' => max(1, (int) Setting::get('vaccine_reminders.overdue_interval_days', '7')),
            'max_overdue_attempts' => max(1, (int) Setting::get('vaccine_reminders.max_overdue_attempts', '3')),
            'overdue_max_age_days' => max(7, (int) Setting::get('vaccine_reminders.overdue_max_age_days', '180')),
            'daily_run_time' => (string) Setting::get('vaccine_reminders.daily_run_time', '09:00'),
            'template_7_days' => (string) Setting::get('vaccine_reminders.template_7_days', $this->defaultTemplate(VaccinationReminder::TYPE_BEFORE_7_DAYS)),
            'template_2_days' => (string) Setting::get('vaccine_reminders.template_2_days', $this->defaultTemplate(VaccinationReminder::TYPE_BEFORE_2_DAYS)),
            'template_due_today' => (string) Setting::get('vaccine_reminders.template_due_today', $this->defaultTemplate(VaccinationReminder::TYPE_DUE_TODAY)),
            'template_overdue' => (string) Setting::get('vaccine_reminders.template_overdue', $this->defaultTemplate(VaccinationReminder::TYPE_OVERDUE)),
            'template_birthday' => (string) Setting::get('vaccine_reminders.template_birthday', $this->defaultTemplate(VaccinationReminder::TYPE_BIRTHDAY)),
            'template_grooming' => (string) Setting::get('vaccine_reminders.template_grooming', $this->defaultTemplate(VaccinationReminder::TYPE_GROOMING_1_DAY)),
        ];
    }

    public function saveSettings(array $data): void
    {
        $boolKeys = [
            'auto_send_enabled',
            'enable_vaccinations',
            'remind_7_days_enabled',
            'remind_2_days_enabled',
            'remind_due_today_enabled',
            'remind_overdue_enabled',
            'enable_birthdays',
            'enable_grooming',
            'grooming_remind_1_day_enabled',
            'grooming_remind_today_enabled',
        ];

        foreach ($boolKeys as $key) {
            Setting::set("vaccine_reminders.{$key}", !empty($data[$key]) ? '1' : '0');
        }

        if (isset($data['overdue_interval_days'])) {
            Setting::set('vaccine_reminders.overdue_interval_days', (string) max(1, (int) $data['overdue_interval_days']));
        }
        if (isset($data['max_overdue_attempts'])) {
            Setting::set('vaccine_reminders.max_overdue_attempts', (string) max(1, (int) $data['max_overdue_attempts']));
        }
        if (isset($data['overdue_max_age_days'])) {
            Setting::set('vaccine_reminders.overdue_max_age_days', (string) max(7, (int) $data['overdue_max_age_days']));
        }
        if (!empty($data['daily_run_time'])) {
            Setting::set('vaccine_reminders.daily_run_time', (string) $data['daily_run_time']);
        }
        foreach (['template_7_days', 'template_2_days', 'template_due_today', 'template_overdue', 'template_birthday', 'template_grooming'] as $tplKey) {
            if (array_key_exists($tplKey, $data) && trim((string) $data[$tplKey]) !== '') {
                Setting::set("vaccine_reminders.{$tplKey}", (string) $data[$tplKey]);
            }
        }

        Cache::forget(self::CACHE_STATS_KEY);
    }

    public function defaultTemplate(string $type): string
    {
        return match ($type) {
            VaccinationReminder::TYPE_BEFORE_7_DAYS => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nEstamos passando para lembrar que a vacinação do seu pet {NOME_ANIMAL} está prevista para daqui a 7 dias.\n\n💉 Vacina: {NOME_VACINA}\n\n📅 Data prevista: {DATA_VACINACAO}\n\nÉ importante manter o acompanhamento da vacinação do seu companheiro em dia.\n\nEntre em contato conosco para agendar a aplicação!\n\nSerá um prazer receber vocês! ❤️",
            VaccinationReminder::TYPE_BEFORE_2_DAYS => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nFaltam apenas 2 dias para a vacinação do seu pet {NOME_ANIMAL}!\n\n💉 Vacina: {NOME_VACINA}\n\n📅 Data prevista: {DATA_VACINACAO}\n\nAinda não agendou? Entre em contato conosco para garantir o melhor horário e manter a proteção do seu companheiro em dia.\n\nAguardamos vocês! ❤️",
            VaccinationReminder::TYPE_DUE_TODAY => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nHoje está prevista a vacinação do seu pet {NOME_ANIMAL}.\n\n💉 Vacina: {NOME_VACINA}\n\n📅 Data prevista: {DATA_VACINACAO}\n\nEstamos à disposição para agendar a aplicação e manter a saúde do seu companheiro em dia.\n\nEntre em contato conosco!",
            VaccinationReminder::TYPE_BIRTHDAY, VaccinationReminder::TYPE_BIRTHDAY_MANUAL => "Parabéns, {NOME_ANIMAL}! 🎉🐾🎂\n\nOlá, {NOME_TUTOR}! Hoje é um dia muito especial: o aniversário do seu companheiro {NOME_ANIMAL} ({IDADE_ANIMAL})!\n\nToda a equipe da {CLINICA} deseja muita saúde, alegria, petiscos e muitos anos de vida ao lado da sua família.\n\nUm grande abraço com carinho! ❤️",
            VaccinationReminder::TYPE_GROOMING_1_DAY, VaccinationReminder::TYPE_GROOMING_TODAY, VaccinationReminder::TYPE_GROOMING_MANUAL => "Olá, {NOME_TUTOR}! Tudo bem? 🐾🛁\n\nPassando para confirmar o agendamento de Banho e Tosa do seu pet {NOME_ANIMAL}.\n\n✂️ Serviço: {SERVICO_BANHO_TOSA}\n📅 Data: {DATA_AGENDAMENTO}\n⏰ Horário: {HORARIO_AGENDAMENTO}\n\nPor favor, confirme sua presença ou nos avise caso precise reagendar.\n\nSerá um prazer deixar o(a) {NOME_ANIMAL} ainda mais cheiroso(a) e feliz! ❤️",
            default => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nIdentificamos que a vacinação do seu pet {NOME_ANIMAL} ainda consta como pendente em nosso sistema.\n\n💉 Vacina: {NOME_VACINA}\n\n📅 Data prevista: {DATA_VACINACAO}\n\nGostaríamos de lembrar que é importante manter o calendário de vacinação atualizado.\n\nEntre em contato conosco para verificar a situação e agendar o atendimento.\n\nAguardamos vocês! ❤️",
        };
    }

    /**
     * Indicadores otimizados do painel de vacinacoes no Dashboard (consultas indexadas <5ms).
     */
    public function getDashboardStats(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_STATS_KEY);
        }

        return Cache::remember(self::CACHE_STATS_KEY, 60, function () {
            $today = Carbon::today()->toDateString();
            $tomorrow = Carbon::tomorrow()->toDateString();
            $in7 = Carbon::today()->addDays(7)->toDateString();
            $in30 = Carbon::today()->addDays(30)->toDateString();

            $effExpr = $this->effectiveDueDateSql('v');

            $hasNotifCol = \Illuminate\Support\Facades\Schema::hasColumn('pets', 'notifications_disabled');

            $vacCountsQuery = DB::table('vaccinations as v')
                ->join('pets as p', 'p.id', '=', 'v.pet_id')
                ->where('p.is_active', true);

            if ($hasNotifCol) {
                $vacCountsQuery->where(function ($q) {
                    $q->where('p.notifications_disabled', false)->orWhereNull('p.notifications_disabled');
                });
            }

            $vacCounts = $vacCountsQuery
                ->where('v.followup_status', Vaccination::FOLLOWUP_PENDING)
                ->where(function ($q) {
                    $q->whereNull('v.status')->orWhere('v.status', '!=', Vaccination::STATUS_CANCELLED);
                })
                ->whereRaw("({$effExpr}) IS NOT NULL")
                ->selectRaw("
                    SUM(CASE WHEN ({$effExpr}) = ? THEN 1 ELSE 0 END) as due_today,
                    SUM(CASE WHEN ({$effExpr}) < ? THEN 1 ELSE 0 END) as overdue,
                    SUM(CASE WHEN ({$effExpr}) >= ? AND ({$effExpr}) <= ? THEN 1 ELSE 0 END) as next_7_days,
                    SUM(CASE WHEN ({$effExpr}) >= ? AND ({$effExpr}) <= ? THEN 1 ELSE 0 END) as next_30_days
                ", [$today, $today, $tomorrow, $in7, $tomorrow, $in30])
                ->first();

            $msgCounts = DB::table('vaccination_reminders')
                ->where(function ($q) {
                    $q->where('channel', 'whatsapp')->orWhereNull('channel');
                })
                ->selectRaw("
                    SUM(CASE WHEN status IN ('sent_to_api', 'sent', 'delivered', 'read') THEN 1 ELSE 0 END) as messages_sent,
                    SUM(CASE WHEN status = 'manual_notified' THEN 1 ELSE 0 END) as messages_manual,
                    SUM(CASE WHEN status IN ('prepared', 'pending') THEN 1 ELSE 0 END) as messages_pending,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as messages_failed,
                    SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as messages_delivered,
                    SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END) as messages_read,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as messages_cancelled
                ")
                ->first();

            // Aniversariantes (Pets ativos e com notificações habilitadas)
            $todayMd = Carbon::today()->format('m-d');
            $todayMonth = Carbon::today()->format('m');
            $mdExpr = $this->monthDaySql('birth_date');
            $mExpr = $this->monthSql('birth_date');

            $birthdaysTodayQuery = DB::table('pets')
                ->where('is_active', true)
                ->whereNotNull('birth_date')
                ->whereRaw("{$mdExpr} = ?", [$todayMd]);
            if ($hasNotifCol) {
                $birthdaysTodayQuery->where(fn ($q) => $q->where('notifications_disabled', false)->orWhereNull('notifications_disabled'));
            }
            $birthdaysToday = (int) $birthdaysTodayQuery->count();

            $birthdaysMonthQuery = DB::table('pets')
                ->where('is_active', true)
                ->whereNotNull('birth_date')
                ->whereRaw("{$mExpr} = ?", [$todayMonth]);
            if ($hasNotifCol) {
                $birthdaysMonthQuery->where(fn ($q) => $q->where('notifications_disabled', false)->orWhereNull('notifications_disabled'));
            }
            $birthdaysMonth = (int) $birthdaysMonthQuery->count();

            // Agendamentos de Banho e Tosa (type = 'grooming', nao cancelados)
            $groomingCounts = DB::table('appointments')
                ->where('type', 'grooming')
                ->whereNotIn('status', ['cancelled'])
                ->selectRaw("
                    SUM(CASE WHEN DATE(date) = ? THEN 1 ELSE 0 END) as grooming_today,
                    SUM(CASE WHEN DATE(date) >= ? AND DATE(date) <= ? THEN 1 ELSE 0 END) as grooming_next_7_days
                ", [$today, $tomorrow, $in7])
                ->first();

            return [
                'due_today' => (int) ($vacCounts->due_today ?? 0),
                'overdue' => (int) ($vacCounts->overdue ?? 0),
                'next_7_days' => (int) ($vacCounts->next_7_days ?? 0),
                'next_30_days' => (int) ($vacCounts->next_30_days ?? 0),
                'birthdays_today' => $birthdaysToday,
                'birthdays_month' => $birthdaysMonth,
                'grooming_today' => (int) ($groomingCounts->grooming_today ?? 0),
                'grooming_next_7_days' => (int) ($groomingCounts->grooming_next_7_days ?? 0),
                'messages_sent' => (int) ($msgCounts->messages_sent ?? 0),
                'messages_manual' => (int) ($msgCounts->messages_manual ?? 0),
                'messages_pending' => (int) ($msgCounts->messages_pending ?? 0),
                'messages_failed' => (int) ($msgCounts->messages_failed ?? 0),
                'messages_delivered' => (int) ($msgCounts->messages_delivered ?? 0),
                'messages_read' => (int) ($msgCounts->messages_read ?? 0),
                'messages_cancelled' => (int) ($msgCounts->messages_cancelled ?? 0),
                'last_run_at' => Setting::get('vaccine_reminders.last_run_at', null),
                'auto_send_enabled' => Setting::get('vaccine_reminders.auto_send_enabled', '0') === '1',
                'enable_vaccinations' => Setting::get('vaccine_reminders.enable_vaccinations', '1') === '1',
                'enable_birthdays' => Setting::get('vaccine_reminders.enable_birthdays', '1') === '1',
                'enable_grooming' => Setting::get('vaccine_reminders.enable_grooming', '1') === '1',
                'whatsapp_provider' => trim((string) notification_config('whatsapp_provider', '')) ?: 'myzap',
            ];
        });
    }

    protected function effectiveDueDateSql(string $alias = ''): string
    {
        $p = $alias !== '' ? "{$alias}." : '';
        if (\Illuminate\Support\Facades\Schema::hasColumn('vaccinations', 'scheduled_date')) {
            return "CASE WHEN {$p}status = 'scheduled' AND {$p}scheduled_date IS NOT NULL THEN DATE({$p}scheduled_date) ELSE DATE({$p}next_date) END";
        }
        return "DATE({$p}next_date)";
    }

    protected function monthDaySql(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "strftime('%m-%d', {$column})",
            'pgsql' => "to_char({$column}, 'MM-DD')",
            default => "DATE_FORMAT({$column}, '%m-%d')",
        };
    }

    protected function monthSql(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "strftime('%m', {$column})",
            'pgsql' => "to_char({$column}, 'MM')",
            default => "DATE_FORMAT({$column}, '%m')",
        };
    }

    /**
     * Lista de pets aniversariantes de hoje (usada no Dashboard).
     */
    public function getTodayBirthdays(int $limit = 15): Collection
    {
        $today = Carbon::today();
        $todayMd = $today->format('m-d');
        $mdExpr = $this->monthDaySql('birth_date');
        $yearStart = $today->copy()->startOfYear()->toDateString();
        $yearEnd = $today->copy()->endOfYear()->toDateString();

        return Pet::with([
                'tutors',
                'birthdayReminders' => fn ($q) => $q->with('sentByUser')
                    ->whereBetween('scheduled_date', [$yearStart, $yearEnd])
                    ->orderByDesc('id'),
            ])
            ->notifiable()
            ->whereNotNull('birth_date')
            ->whereRaw("{$mdExpr} = ?", [$todayMd])
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Consulta paginada de pets aniversariantes para a Central WhatsApp.
     */
    public function getBirthdays(string $bucket = 'today', ?string $search = null, int $perPage = 25): LengthAwarePaginator
    {
        $today = Carbon::today();
        $mdExpr = $this->monthDaySql('birth_date');
        $mExpr = $this->monthSql('birth_date');
        $yearStart = $today->copy()->startOfYear()->toDateString();
        $yearEnd = $today->copy()->endOfYear()->toDateString();

        $query = Pet::with([
                'tutors',
                'birthdayReminders' => fn ($q) => $q->with('sentByUser')
                    ->whereBetween('scheduled_date', [$yearStart, $yearEnd])
                    ->orderByDesc('id'),
            ])
            ->notifiable()
            ->whereNotNull('birth_date');

        if ($bucket === 'month') {
            $query->whereRaw("{$mExpr} = ?", [$today->format('m')])
                ->orderByRaw("{$mdExpr} asc");
        } elseif ($bucket === 'next_7_days') {
            $dates = [];
            for ($i = 0; $i <= 7; $i++) {
                $dates[] = $today->copy()->addDays($i)->format('m-d');
            }
            $placeholders = implode(',', array_fill(0, count($dates), '?'));
            $query->whereRaw("{$mdExpr} IN ({$placeholders})", $dates)
                ->orderByRaw("{$mdExpr} asc");
        } else {
            $query->whereRaw("{$mdExpr} = ?", [$today->format('m-d')])
                ->orderBy('name');
        }

        if ($search) {
            $term = trim($search);
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('breed', 'like', "%{$term}%")
                  ->orWhereHas('tutors', fn ($tq) => $tq->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"));
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * Lista de agendamentos de Banho e Tosa previstos para hoje (usada no Dashboard).
     */
    public function getTodayGroomingAppointments(int $limit = 15): Collection
    {
        $relations = ['pet.tutors', 'groomer', 'services.service', 'reminders' => fn ($q) => $q->with('sentByUser')->orderByDesc('id')->limit(10)];
        if (\Illuminate\Support\Facades\Schema::hasColumn('appointments', 'pet_shop_subscription_id')) {
            $relations[] = 'petShopSubscription.package';
        }

        return Appointment::with($relations)
            ->where('type', 'grooming')
            ->whereDate('date', Carbon::today())
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('time')
            ->limit($limit)
            ->get();
    }

    /**
     * Dados completos de alertas e notificacoes internas de Banho e Tosa / Pacotes para o Dashboard.
     */
    public function getDashboardGroomingAlerts(): array
    {
        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $in7Days = $today->copy()->addDays(7);
        $hasSubCol = \Illuminate\Support\Facades\Schema::hasColumn('appointments', 'pet_shop_subscription_id');

        $relations = ['pet.tutors', 'groomer', 'services.service', 'reminders' => fn ($q) => $q->with('sentByUser')->orderByDesc('id')->limit(10)];
        if ($hasSubCol) {
            $relations[] = 'petShopSubscription.package';
        }

        $todayItems = Appointment::with($relations)
            ->where('type', 'grooming')
            ->whereDate('date', $today->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('time')
            ->get();

        $tomorrowItems = Appointment::with($relations)
            ->where('type', 'grooming')
            ->whereDate('date', $tomorrow->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('time')
            ->get();

        $upcomingItems = Appointment::with($relations)
            ->where('type', 'grooming')
            ->whereBetween('date', [$tomorrow->toDateString(), $in7Days->toDateString()])
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('date')
            ->orderBy('time')
            ->limit(25)
            ->get();

        // Assinaturas ativas de pacotes de Banho e Tosa que ainda tem sessoes mas nenhum horario futuro agendado
        $unscheduledPackages = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('pet_shop_subscriptions')) {
            $activeSubs = \App\Models\PetShopSubscription::with(['pet.tutors', 'package', 'groomer'])
                ->where('status', 'active')
                ->where('remaining_uses', '>', 0)
                ->where(function ($q) use ($today) {
                    $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today->toDateString());
                })
                ->orderBy('end_date')
                ->get();

            if ($hasSubCol && $activeSubs->isNotEmpty()) {
                $scheduledSubIds = Appointment::whereIn('pet_shop_subscription_id', $activeSubs->pluck('id'))
                    ->whereDate('date', '>=', $today->toDateString())
                    ->whereNotIn('status', ['cancelled', 'completed', 'delivered'])
                    ->pluck('pet_shop_subscription_id')
                    ->unique()
                    ->all();

                $unscheduledPackages = $activeSubs
                    ->reject(fn ($sub) => in_array($sub->id, $scheduledSubIds, true))
                    ->values();
            } else {
                $unscheduledPackages = $activeSubs;
            }
        }

        $nowTime = Carbon::now()->format('H:i');
        $todayPending = $todayItems->whereIn('status', ['scheduled', 'confirmed'])->count();
        $todayInProgress = $todayItems->whereIn('status', ['checked_in', 'in_progress'])->count();
        $todayReady = $todayItems->where('status', 'completed')->count();
        $todayDelivered = $todayItems->where('status', 'delivered')->count();
        $todayLate = $todayItems->filter(function ($apt) use ($nowTime) {
            if (!in_array($apt->status, ['scheduled', 'confirmed'], true) || !$apt->time) {
                return false;
            }
            $t = $apt->time instanceof Carbon ? $apt->time->format('H:i') : substr((string) $apt->time, 0, 5);
            return $t < $nowTime;
        })->count();

        $todayNotNotified = $todayItems->filter(function ($apt) {
            if (in_array($apt->status, ['completed', 'delivered'], true)) {
                return false;
            }
            return !$apt->reminders->contains(fn ($r) => in_array($r->status, [
                'sent_to_api', 'sent', 'delivered', 'read', VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            ], true));
        })->count();

        return [
            'today' => $todayItems,
            'tomorrow' => $tomorrowItems,
            'upcoming' => $upcomingItems,
            'unscheduled_packages' => $unscheduledPackages,
            'counts' => [
                'today_total' => $todayItems->count(),
                'today_pending' => $todayPending,
                'today_in_progress' => $todayInProgress,
                'today_ready' => $todayReady,
                'today_delivered' => $todayDelivered,
                'today_late' => $todayLate,
                'today_active' => $todayPending + $todayInProgress + $todayReady,
                'today_not_notified' => $todayNotNotified,
                'tomorrow_total' => $tomorrowItems->count(),
                'upcoming_total' => $upcomingItems->count(),
                'unscheduled_packages' => $unscheduledPackages->count(),
            ],
        ];
    }

    /**
     * Consulta paginada de agendamentos de Banho e Tosa para a Central WhatsApp.
     */
    public function getGroomingAppointments(string $bucket = 'today', ?string $search = null, int $perPage = 25): LengthAwarePaginator
    {
        $today = Carbon::today()->toDateString();
        $tomorrow = Carbon::tomorrow()->toDateString();
        $in7 = Carbon::today()->addDays(7)->toDateString();

        $relations = ['pet.tutors', 'groomer', 'services.service', 'reminders' => fn ($q) => $q->with('sentByUser')->orderByDesc('id')->limit(10)];
        if (\Illuminate\Support\Facades\Schema::hasColumn('appointments', 'pet_shop_subscription_id')) {
            $relations[] = 'petShopSubscription.package';
        }

        $query = Appointment::with($relations)
            ->where('type', 'grooming')
            ->whereNotIn('status', ['cancelled']);

        switch ($bucket) {
            case 'tomorrow':
                $query->whereDate('date', $tomorrow)->orderBy('time');
                break;
            case 'next_7_days':
                $query->whereBetween('date', [$today, $in7])->orderBy('date')->orderBy('time');
                break;
            case 'all':
                $query->whereDate('date', '>=', $today)->orderBy('date')->orderBy('time');
                break;
            default:
                $query->whereDate('date', $today)->orderBy('time');
                break;
        }

        if ($search) {
            $term = trim($search);
            $query->where(function ($q) use ($term) {
                $q->where('reason', 'like', "%{$term}%")
                  ->orWhere('notes', 'like', "%{$term}%")
                  ->orWhereHas('pet', function ($pq) use ($term) {
                      $pq->where('name', 'like', "%{$term}%")
                         ->orWhereHas('tutors', fn ($tq) => $tq->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"));
                  });
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * Lista de vacinacoes previstas para hoje (usada no Dashboard).
     */
    public function getTodayVaccinations(int $limit = 15): Collection
    {
        return Vaccination::with([
                'pet.tutors',
                'vet',
                'reminders' => fn ($q) => $q->orderByDesc('id')->limit(3),
            ])
            ->openPending()
            ->whereEffectiveDueDate('=', Carbon::today()->toDateString())
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Consulta paginada por classificacao para a Central de Lembretes e cliques do Dashboard.
     */
    public function getVaccinationsByBucket(string $bucket, ?string $search = null, int $perPage = 25): LengthAwarePaginator
    {
        $today = Carbon::today()->toDateString();
        $tomorrow = Carbon::tomorrow()->toDateString();
        $in7 = Carbon::today()->addDays(7)->toDateString();
        $in30 = Carbon::today()->addDays(30)->toDateString();
        $effExpr = $this->effectiveDueDateSql();

        $query = Vaccination::with([
            'pet.tutors',
            'vet',
            'completedByVaccination',
            'reminders' => fn ($q) => $q->orderByDesc('id'),
        ]);

        switch ($bucket) {
            case 'due_today':
                $query->openPending()->whereEffectiveDueDate('=', $today)->orderBy('id');
                break;
            case 'overdue':
                $query->openPending()->whereEffectiveDueDate('<', $today)->orderByRaw("({$effExpr}) DESC");
                break;
            case 'next_7_days':
                $query->openPending()
                    ->whereEffectiveDueDate('>=', $tomorrow)
                    ->whereEffectiveDueDate('<=', $in7)
                    ->orderByRaw("({$effExpr}) ASC");
                break;
            case 'next_30_days':
                $query->openPending()
                    ->whereEffectiveDueDate('>=', $tomorrow)
                    ->whereEffectiveDueDate('<=', $in30)
                    ->orderByRaw("({$effExpr}) ASC");
                break;
            case 'completed':
                $query->where('followup_status', Vaccination::FOLLOWUP_COMPLETED)->orderBy('updated_at', 'desc');
                break;
            default:
                $query->openPending()->orderByRaw("({$effExpr}) ASC");
                break;
        }

        if ($search) {
            $term = trim($search);
            $query->where(function ($q) use ($term) {
                $q->where('vaccine', 'like', "%{$term}%")
                  ->orWhere('laboratory', 'like', "%{$term}%")
                  ->orWhereHas('pet', function ($pq) use ($term) {
                      $pq->where('name', 'like', "%{$term}%")
                         ->orWhereHas('tutors', fn ($tq) => $tq->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"));
                  });
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * Renderiza o modelo de mensagem validando que nenhum dado obrigatorio esteja ausente.
     *
     * @return array{ok:bool, message:?string, error:?string}
     */
    public function renderMessage(Vaccination $vaccination, Tutor $tutor, string $type, ?string $customTemplate = null): array
    {
        $tutorName = trim((string) ($tutor->getRawOriginal('name') ?: $tutor->name));
        $petName = trim((string) ($vaccination->pet->name ?? ''));
        $vaccineName = trim((string) ($vaccination->vaccine ?? ''));
        $nextDate = $vaccination->effective_due_date;
        $recordType = $vaccination->record_type ?? Vaccination::TYPE_VACCINE;
        $recordTypeLabel = $vaccination->record_type_label;

        if ($tutorName === '' || $tutorName === 'Tutor') {
            return ['ok' => false, 'message' => null, 'error' => 'Nome do tutor ausente ou inválido.'];
        }
        if ($petName === '') {
            return ['ok' => false, 'message' => null, 'error' => 'Nome do animal ausente.'];
        }
        if ($vaccineName === '') {
            return ['ok' => false, 'message' => null, 'error' => "Nome do item ({$recordTypeLabel}) ausente."];
        }
        if (!$nextDate) {
            return ['ok' => false, 'message' => null, 'error' => 'Data prevista da próxima aplicação não informada.'];
        }

        $settings = $this->getSettings();
        $template = $customTemplate;
        if ($template === null || trim($template) === '') {
            $template = match ($type) {
                VaccinationReminder::TYPE_BEFORE_7_DAYS => $settings['template_7_days'],
                VaccinationReminder::TYPE_BEFORE_2_DAYS => $settings['template_2_days'],
                VaccinationReminder::TYPE_DUE_TODAY => $settings['template_due_today'],
                VaccinationReminder::TYPE_OVERDUE => $settings['template_overdue'],
                default => $this->resolveTemplateForVaccination($vaccination, $settings),
            };
        }

        // Adapta a terminologia quando o registro for Vermífugo, Antiparasitário ou Medicamento (evita chamar de vacina)
        if ($recordType === Vaccination::TYPE_DEWORMER) {
            $template = str_replace(
                ['a vacinação', '💉 Vacina:', 'da vacinação', 'calendário de vacinação'],
                ['a vermifugação', '💊 Vermífugo:', 'da vermifugação', 'calendário de vermifugação'],
                $template
            );
        } elseif ($recordType === Vaccination::TYPE_ANTIPARASITIC) {
            $template = str_replace(
                ['a vacinação', '💉 Vacina:', 'da vacinação', 'calendário de vacinação'],
                ['a aplicação do antiparasitário', '🛡️ Antiparasitário:', 'do controle antiparasitário', 'calendário antiparasitário'],
                $template
            );
        } elseif ($recordType === Vaccination::TYPE_MEDICATION) {
            $template = str_replace(
                ['a vacinação', '💉 Vacina:', 'da vacinação', 'calendário de vacinação'],
                ['a aplicação do medicamento', '💊 Medicamento:', 'do tratamento', 'calendário de aplicações'],
                $template
            );
        }

        $clinicName = function_exists('branding') ? (branding('clinic_name') ?: 'Clínica Veterinária Amigo Bicho') : 'Clínica Veterinária Amigo Bicho';

        $vaccineDisplay = $vaccineName;
        if ($vaccination->sequence_number && $vaccination->sequence_total) {
            $doseStage = "{$vaccination->sequence_number}ª dose ({$vaccination->sequence_number}/{$vaccination->sequence_total})";
            if (!str_contains($vaccineDisplay, "{$vaccination->sequence_number}/{$vaccination->sequence_total}")) {
                $vaccineDisplay .= " — {$doseStage}";
            }
        }

        $replacements = [
            '{NOME_TUTOR}' => $tutorName,
            '{NOME_ANIMAL}' => $petName,
            '{NOME_VACINA}' => $vaccineDisplay,
            '{TIPO_REGISTRO}' => $recordTypeLabel,
            '{ETAPA_DOSE}' => ($vaccination->sequence_number && $vaccination->sequence_total)
                ? "{$vaccination->sequence_number}ª dose ({$vaccination->sequence_number}/{$vaccination->sequence_total})"
                : trim((string) ($vaccination->dose ?? '')),
            '{DATA_VACINACAO}' => $nextDate->format('d/m/Y'),
            '{LABORATORIO}' => trim((string) ($vaccination->laboratory ?? '')),
            '{DATA_APLICACAO}' => $vaccination->date ? $vaccination->date->format('d/m/Y') : '',
            '{CLINICA}' => $clinicName,
            '{NOME_CLINICA}' => $clinicName,
        ];

        if (str_contains($template, '{LINK_PEDIDO_ONLINE}')) {
            $token = \App\Models\OnlineAccessToken::generateForTutor(
                $tutor,
                $vaccination->pet,
                $vaccination->branch_id ?? null,
                'whatsapp_reminder'
            );
            $replacements['{LINK_PEDIDO_ONLINE}'] = route('online-store.show', ['token' => $token->token]);
        }

        $rendered = trim(str_replace(array_keys($replacements), array_values($replacements), $template));

        // Garante que nenhum placeholder obrigatorio sobrou sem substituicao
        if ($rendered === '' || preg_match('/\{(NOME_TUTOR|NOME_ANIMAL|NOME_VACINA|DATA_VACINACAO)\}/', $rendered)) {
            return ['ok' => false, 'message' => null, 'error' => 'Falha ao preencher variáveis obrigatórias da mensagem.'];
        }

        $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);
        if ($ctaService->isEnabled()) {
            $cta = $ctaService->resolveForTutor($tutor, $vaccination->pet, $vaccination->branch_id ?? null, 'whatsapp_reminder');
            $rendered = $ctaService->appendCtaBlock($rendered, $cta['url'], $cta['button_text']);
        }
        $rendered = app(\App\Services\Notification\WhatsApp\WhatsAppFooterService::class)
            ->appendFooter($rendered, $ctaService->isEnabled());

        return ['ok' => true, 'message' => $rendered, 'error' => null];
    }

    /**
     * Renderiza mensagem personalizada para Aniversariante do Dia (Pet).
     *
     * @return array{ok:bool, message:?string, error:?string}
     */
    public function renderBirthdayMessage(Pet $pet, Tutor $tutor, ?string $customTemplate = null): array
    {
        $tutorName = trim((string) ($tutor->getRawOriginal('name') ?: $tutor->name));
        $petName = trim((string) ($pet->name ?? ''));

        if ($tutorName === '' || $tutorName === 'Tutor') {
            return ['ok' => false, 'message' => null, 'error' => 'Nome do tutor ausente ou inválido.'];
        }
        if ($petName === '') {
            return ['ok' => false, 'message' => null, 'error' => 'Nome do animal ausente.'];
        }

        $settings = $this->getSettings();
        $template = ($customTemplate !== null && trim($customTemplate) !== '')
            ? $customTemplate
            : $settings['template_birthday'];

        $clinicName = function_exists('branding') ? (branding('clinic_name') ?: 'Clínica Veterinária Amigo Bicho') : 'Clínica Veterinária Amigo Bicho';
        $ageYears = $pet->birth_date ? (int) $pet->birth_date->diffInYears(Carbon::today()) : null;
        $ageLabel = match (true) {
            $ageYears === null => '',
            $ageYears <= 0 => 'menos de 1 ano',
            $ageYears === 1 => '1 aninho',
            default => "{$ageYears} anos",
        };

        $replacements = [
            '{NOME_TUTOR}' => $tutorName,
            '{NOME_ANIMAL}' => $petName,
            '{DATA_NASCIMENTO}' => $pet->birth_date ? $pet->birth_date->format('d/m/Y') : '',
            '{IDADE_ANIMAL}' => $ageLabel,
            '{CLINICA}' => $clinicName,
            '{NOME_CLINICA}' => $clinicName,
        ];

        if (str_contains($template, '{LINK_PEDIDO_ONLINE}')) {
            $token = \App\Models\OnlineAccessToken::generateForTutor(
                $tutor,
                $pet,
                null,
                'whatsapp_birthday'
            );
            $replacements['{LINK_PEDIDO_ONLINE}'] = route('online-store.show', ['token' => $token->token]);
        }

        $rendered = trim(str_replace(array_keys($replacements), array_values($replacements), $template));
        if ($rendered === '') {
            return ['ok' => false, 'message' => null, 'error' => 'Falha ao montar mensagem de aniversário.'];
        }

        $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);
        if ($ctaService->isEnabled()) {
            $cta = $ctaService->resolveForTutor($tutor, $pet, null, 'whatsapp_birthday');
            $rendered = $ctaService->appendCtaBlock($rendered, $cta['url'], $cta['button_text']);
        }
        $rendered = app(\App\Services\Notification\WhatsApp\WhatsAppFooterService::class)
            ->appendFooter($rendered, $ctaService->isEnabled());

        return ['ok' => true, 'message' => $rendered, 'error' => null];
    }

    /**
     * Renderiza mensagem personalizada para Agendamento de Banho e Tosa.
     *
     * @return array{ok:bool, message:?string, error:?string}
     */
    public function renderGroomingMessage(Appointment $appointment, Tutor $tutor, ?string $customTemplate = null): array
    {
        $tutorName = trim((string) ($tutor->getRawOriginal('name') ?: $tutor->name));
        $petName = trim((string) ($appointment->pet?->name ?? ''));

        if ($tutorName === '' || $tutorName === 'Tutor') {
            return ['ok' => false, 'message' => null, 'error' => 'Nome do tutor ausente ou inválido.'];
        }
        if ($petName === '') {
            return ['ok' => false, 'message' => null, 'error' => 'Nome do animal ausente.'];
        }
        if (!$appointment->date) {
            return ['ok' => false, 'message' => null, 'error' => 'Data do agendamento não informada.'];
        }

        $settings = $this->getSettings();
        $template = ($customTemplate !== null && trim($customTemplate) !== '')
            ? $customTemplate
            : $settings['template_grooming'];

        $clinicName = function_exists('branding') ? (branding('clinic_name') ?: 'Clínica Veterinária Amigo Bicho') : 'Clínica Veterinária Amigo Bicho';

        $serviceNames = $appointment->services
            ->map(fn ($as) => $as->service?->name)
            ->filter()
            ->unique()
            ->implode(', ');
        if ($serviceNames === '') {
            $serviceNames = trim((string) ($appointment->reason ?: 'Banho e Tosa'));
        }

        $timeFormatted = $appointment->time
            ? (is_string($appointment->time) ? substr($appointment->time, 0, 5) : $appointment->time->format('H:i'))
            : 'horário a confirmar';

        $professional = trim((string) ($appointment->groomer?->name ?? $appointment->vet?->name ?? 'Equipe de Estética'));

        $packageInfo = '';
        if (\Illuminate\Support\Facades\Schema::hasColumn('appointments', 'pet_shop_subscription_id') && $appointment->pet_shop_subscription_id) {
            $sub = $appointment->relationLoaded('petShopSubscription')
                ? $appointment->petShopSubscription
                : \App\Models\PetShopSubscription::with('package')->find($appointment->pet_shop_subscription_id);
            if ($sub && $sub->package) {
                $sessionPart = $appointment->package_session_number && $sub->total_uses
                    ? " (Sessão {$appointment->package_session_number}/{$sub->total_uses})"
                    : '';
                $packageInfo = $sub->package->name . $sessionPart;
            }
        }

        $serviceDisplay = $serviceNames;
        if ($packageInfo !== '' && !str_contains($template, '{PACOTE_BANHO_TOSA}') && !str_contains(mb_strtolower($serviceDisplay), mb_strtolower($packageInfo))) {
            $serviceDisplay .= " — Pacote: {$packageInfo}";
        }

        $replacements = [
            '{NOME_TUTOR}' => $tutorName,
            '{NOME_ANIMAL}' => $petName,
            '{DATA_AGENDAMENTO}' => $appointment->date->format('d/m/Y'),
            '{HORARIO_AGENDAMENTO}' => $timeFormatted,
            '{SERVICO_BANHO_TOSA}' => $serviceDisplay,
            '{PACOTE_BANHO_TOSA}' => $packageInfo,
            '{PROFISSIONAL}' => $professional,
            '{CLINICA}' => $clinicName,
            '{NOME_CLINICA}' => $clinicName,
        ];

        if (str_contains($template, '{LINK_PEDIDO_ONLINE}')) {
            $token = \App\Models\OnlineAccessToken::generateForTutor(
                $tutor,
                $appointment->pet,
                $appointment->branch_id ?? null,
                'whatsapp_grooming'
            );
            $replacements['{LINK_PEDIDO_ONLINE}'] = route('online-store.show', ['token' => $token->token]);
        }

        $rendered = trim(str_replace(array_keys($replacements), array_values($replacements), $template));
        if ($rendered === '') {
            return ['ok' => false, 'message' => null, 'error' => 'Falha ao montar mensagem de Banho e Tosa.'];
        }

        $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);
        if ($ctaService->isEnabled()) {
            $cta = $ctaService->resolveForTutor($tutor, $appointment->pet, $appointment->branch_id ?? null, 'whatsapp_grooming');
            $rendered = $ctaService->appendCtaBlock($rendered, $cta['url'], $cta['button_text']);
        }
        $rendered = app(\App\Services\Notification\WhatsApp\WhatsAppFooterService::class)
            ->appendFooter($rendered, $ctaService->isEnabled());

        return ['ok' => true, 'message' => $rendered, 'error' => null];
    }

    public function resolveReminderTypeForVaccination(Vaccination $vaccination, ?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $dueDate = $vaccination->effective_due_date;
        if (!$dueDate) {
            return VaccinationReminder::TYPE_MANUAL;
        }
        $next = $dueDate->copy()->startOfDay();
        if ($next->equalTo($today)) {
            return VaccinationReminder::TYPE_DUE_TODAY;
        }
        if ($next->lt($today)) {
            return VaccinationReminder::TYPE_OVERDUE;
        }
        if ($today->diffInDays($next, false) <= 2) {
            return VaccinationReminder::TYPE_BEFORE_2_DAYS;
        }
        return VaccinationReminder::TYPE_BEFORE_7_DAYS;
    }

    protected function resolveTemplateForVaccination(Vaccination $vaccination, array $settings): string
    {
        $type = $this->resolveReminderTypeForVaccination($vaccination);
        return match ($type) {
            VaccinationReminder::TYPE_BEFORE_7_DAYS => $settings['template_7_days'],
            VaccinationReminder::TYPE_BEFORE_2_DAYS => $settings['template_2_days'],
            VaccinationReminder::TYPE_DUE_TODAY => $settings['template_due_today'],
            default => $settings['template_overdue'],
        };
    }

    /**
     * FASE A DA ROTINA DIARIA: Identifica pendencias e prepara lembretes com idempotencia estrita.
     */
    public function prepareReminders(bool $dryRun = false, ?Carbon $referenceToday = null): array
    {
        $today = ($referenceToday ?? Carbon::today())->copy()->startOfDay();
        $settings = $this->getSettings();
        $target7Days = $today->copy()->addDays(7)->toDateString();
        $target2Days = $today->copy()->addDays(2)->toDateString();
        $targetTomorrow = $today->copy()->addDay()->toDateString();
        $todayStr = $today->toDateString();
        $overdueMinDate = $today->copy()->subDays($settings['overdue_max_age_days'])->toDateString();

        $summary = [
            'reference_date' => $todayStr,
            'dry_run' => $dryRun,
            'checked_7_days' => 0,
            'checked_2_days' => 0,
            'checked_due_today' => 0,
            'checked_overdue' => 0,
            'checked_birthdays' => 0,
            'checked_grooming_1_day' => 0,
            'checked_grooming_today' => 0,
            'prepared' => 0,
            'skipped_duplicate' => 0,
            'skipped_no_tutor' => 0,
            'skipped_invalid_phone' => 0,
            'skipped_no_opt_in' => 0,
            'skipped_invalid_data' => 0,
            'skipped_max_attempts' => 0,
            'skipped_interval_wait' => 0,
        ];

        $initialStatus = $settings['auto_send_enabled']
            ? VaccinationReminder::STATUS_PENDING
            : VaccinationReminder::STATUS_PREPARED;

        // ==================== MODULO 1: VACINACOES / PREVENTIVOS / MEDICAMENTOS EM SERIE ====================
        if ($settings['enable_vaccinations']) {
            // 1.1 Aplicações que vencem em exatamente 7 dias
            if ($settings['remind_7_days_enabled']) {
                $list7 = Vaccination::with(['pet.tutors'])
                    ->openPending()
                    ->whereEffectiveDueDate('=', $target7Days)
                    ->get();

                $summary['checked_7_days'] = $list7->count();
                foreach ($list7 as $vac) {
                    $this->queueReminderForVaccination($vac, VaccinationReminder::TYPE_BEFORE_7_DAYS, 1, $todayStr, $initialStatus, $dryRun, $summary);
                }
            }

            // 1.2 Aplicações que vencem em exatamente 2 dias
            if ($settings['remind_2_days_enabled']) {
                $list2 = Vaccination::with(['pet.tutors'])
                    ->openPending()
                    ->whereEffectiveDueDate('=', $target2Days)
                    ->get();

                $summary['checked_2_days'] = $list2->count();
                foreach ($list2 as $vac) {
                    $this->queueReminderForVaccination($vac, VaccinationReminder::TYPE_BEFORE_2_DAYS, 1, $todayStr, $initialStatus, $dryRun, $summary);
                }
            }

            // 1.3 Aplicações que vencem HOJE
            if ($settings['remind_due_today_enabled']) {
                $listToday = Vaccination::with(['pet.tutors'])
                    ->openPending()
                    ->whereEffectiveDueDate('=', $todayStr)
                    ->get();

                $summary['checked_due_today'] = $listToday->count();
                foreach ($listToday as $vac) {
                    $this->queueReminderForVaccination($vac, VaccinationReminder::TYPE_DUE_TODAY, 1, $todayStr, $initialStatus, $dryRun, $summary);
                }
            }

            // 1.4 Aplicações EM ATRASO (dentro da janela configurada e respeitando intervalo + limite de tentativas)
            if ($settings['remind_overdue_enabled']) {
                $listOverdue = Vaccination::with(['pet.tutors'])
                    ->openPending()
                    ->whereEffectiveDueDate('<', $todayStr)
                    ->whereEffectiveDueDate('>=', $overdueMinDate)
                    ->get();

                $summary['checked_overdue'] = $listOverdue->count();
                $intervalDays = $settings['overdue_interval_days'];
                $maxAttempts = $settings['max_overdue_attempts'];

                foreach ($listOverdue as $vac) {
                    $dueDate = $vac->effective_due_date;
                    if (!$dueDate) {
                        continue;
                    }
                    $refDate = $dueDate->toDateString();
                    $daysOverdue = (int) $dueDate->copy()->startOfDay()->diffInDays($today, false);

                    if ($daysOverdue < $intervalDays) {
                        $summary['skipped_interval_wait']++;
                        continue;
                    }

                    $tutors = $vac->pet?->tutors ?? collect();
                    if ($tutors->isEmpty()) {
                        $summary['skipped_no_tutor']++;
                        continue;
                    }

                    foreach ($tutors as $tutor) {
                        $priorOverdue = VaccinationReminder::where('vaccination_id', $vac->id)
                            ->where('tutor_id', $tutor->id)
                            ->where('reminder_type', VaccinationReminder::TYPE_OVERDUE)
                            ->whereDate('reference_date', $refDate)
                            ->where('status', '!=', VaccinationReminder::STATUS_CANCELLED)
                            ->orderByDesc('attempt_number')
                            ->get();

                        $attemptCount = $priorOverdue->count();
                        if ($attemptCount >= $maxAttempts) {
                            $summary['skipped_max_attempts']++;
                            continue;
                        }

                        if ($attemptCount > 0) {
                            $lastReminder = $priorOverdue->first();
                            $lastDate = ($lastReminder->sent_at ?? $lastReminder->scheduled_date ?? $lastReminder->created_at)->copy()->startOfDay();
                            if ($lastDate->diffInDays($today, false) < $intervalDays) {
                                $summary['skipped_interval_wait']++;
                                continue;
                            }
                        }

                        $nextAttempt = $attemptCount + 1;
                        $this->queueReminderForSingleTutor($vac, $tutor, VaccinationReminder::TYPE_OVERDUE, $nextAttempt, $todayStr, $initialStatus, $dryRun, $summary);
                    }
                }
            }
        }

        // ==================== MODULO 2: ANIVERSARIANTES DO DIA (PETS) ====================
        if ($settings['enable_birthdays']) {
            $todayMd = $today->format('m-d');
            $mdExpr = $this->monthDaySql('birth_date');

            $birthdayPets = Pet::with(['tutors'])
                ->notifiable()
                ->whereNotNull('birth_date')
                ->whereRaw("{$mdExpr} = ?", [$todayMd])
                ->get();

            $summary['checked_birthdays'] = $birthdayPets->count();
            foreach ($birthdayPets as $pet) {
                $this->queueBirthdayReminderForPet($pet, $todayStr, $initialStatus, $dryRun, $summary);
            }
        }

        // ==================== MODULO 3: AGENDAMENTOS DE BANHO E TOSA ====================
        if ($settings['enable_grooming']) {
            if ($settings['grooming_remind_1_day_enabled']) {
                $groomingTomorrow = Appointment::with(['pet.tutors', 'groomer', 'vet', 'services.service'])
                    ->where('type', 'grooming')
                    ->whereDate('date', $targetTomorrow)
                    ->whereNotIn('status', ['cancelled', 'completed', 'delivered'])
                    ->whereHas('pet', fn ($q) => $q->notifiable())
                    ->get();

                $summary['checked_grooming_1_day'] = $groomingTomorrow->count();
                foreach ($groomingTomorrow as $appt) {
                    $this->queueGroomingReminderForAppointment($appt, VaccinationReminder::TYPE_GROOMING_1_DAY, $todayStr, $initialStatus, $dryRun, $summary);
                }
            }

            if ($settings['grooming_remind_today_enabled']) {
                $groomingToday = Appointment::with(['pet.tutors', 'groomer', 'vet', 'services.service'])
                    ->where('type', 'grooming')
                    ->whereDate('date', $todayStr)
                    ->whereNotIn('status', ['cancelled', 'completed', 'delivered'])
                    ->whereHas('pet', fn ($q) => $q->notifiable())
                    ->get();

                $summary['checked_grooming_today'] = $groomingToday->count();
                foreach ($groomingToday as $appt) {
                    $this->queueGroomingReminderForAppointment($appt, VaccinationReminder::TYPE_GROOMING_TODAY, $todayStr, $initialStatus, $dryRun, $summary);
                }
            }
        }

        if (!$dryRun) {
            Setting::set('vaccine_reminders.last_run_at', now()->format('Y-m-d H:i:s'));
            Cache::forget(self::CACHE_STATS_KEY);
        }

        return $summary;
    }

    protected function queueBirthdayReminderForPet(
        Pet $pet,
        string $scheduledDate,
        string $initialStatus,
        bool $dryRun,
        array &$summary
    ): void {
        $tutors = $pet->tutors ?? collect();
        if ($tutors->isEmpty()) {
            $summary['skipped_no_tutor']++;
            return;
        }

        $year = substr($scheduledDate, 0, 4);

        foreach ($tutors as $tutor) {
            $phone = $tutor->normalizedWhatsAppPhone();
            if (!$phone) {
                $summary['skipped_invalid_phone']++;
                continue;
            }
            if (!$tutor->canReceiveAutoWhatsApp()) {
                $summary['skipped_no_opt_in']++;
                continue;
            }

            $idempotencyKey = "b:{$pet->id}|t:{$tutor->id}|year:{$year}";
            if (VaccinationReminder::where('idempotency_key', $idempotencyKey)->exists()) {
                $summary['skipped_duplicate']++;
                continue;
            }

            $rendered = $this->renderBirthdayMessage($pet, $tutor);
            if (!$rendered['ok']) {
                $summary['skipped_invalid_data']++;
                continue;
            }

            if ($dryRun) {
                $summary['prepared']++;
                continue;
            }

            try {
                VaccinationReminder::create([
                    'category' => VaccinationReminder::CATEGORY_BIRTHDAY,
                    'vaccination_id' => null,
                    'appointment_id' => null,
                    'pet_id' => $pet->id,
                    'tutor_id' => $tutor->id,
                    'reminder_type' => VaccinationReminder::TYPE_BIRTHDAY,
                    'reference_date' => $scheduledDate,
                    'attempt_number' => 1,
                    'idempotency_key' => $idempotencyKey,
                    'scheduled_date' => $scheduledDate,
                    'channel' => 'whatsapp',
                    'destination' => $phone,
                    'message_body' => $rendered['message'],
                    'status' => $initialStatus,
                    'branch_id' => $pet->created_at_branch_id,
                ]);
                $summary['prepared']++;
            } catch (QueryException $e) {
                $summary['skipped_duplicate']++;
            }
        }
    }

    protected function queueGroomingReminderForAppointment(
        Appointment $appointment,
        string $type,
        string $scheduledDate,
        string $initialStatus,
        bool $dryRun,
        array &$summary
    ): void {
        $tutors = $appointment->pet?->tutors ?? collect();
        if ($tutors->isEmpty()) {
            $summary['skipped_no_tutor']++;
            return;
        }

        $refDate = $appointment->date ? $appointment->date->toDateString() : $scheduledDate;

        foreach ($tutors as $tutor) {
            $phone = $tutor->normalizedWhatsAppPhone();
            if (!$phone) {
                $summary['skipped_invalid_phone']++;
                continue;
            }
            if (!$tutor->canReceiveAutoWhatsApp()) {
                $summary['skipped_no_opt_in']++;
                continue;
            }

            $idempotencyKey = "g:{$appointment->id}|t:{$tutor->id}|type:{$type}|ref:{$refDate}";
            if (VaccinationReminder::where('idempotency_key', $idempotencyKey)->exists()) {
                $summary['skipped_duplicate']++;
                continue;
            }

            $rendered = $this->renderGroomingMessage($appointment, $tutor);
            if (!$rendered['ok']) {
                $summary['skipped_invalid_data']++;
                continue;
            }

            if ($dryRun) {
                $summary['prepared']++;
                continue;
            }

            try {
                VaccinationReminder::create([
                    'category' => VaccinationReminder::CATEGORY_GROOMING,
                    'vaccination_id' => null,
                    'appointment_id' => $appointment->id,
                    'pet_id' => $appointment->pet_id,
                    'tutor_id' => $tutor->id,
                    'reminder_type' => $type,
                    'reference_date' => $refDate,
                    'attempt_number' => 1,
                    'idempotency_key' => $idempotencyKey,
                    'scheduled_date' => $scheduledDate,
                    'channel' => 'whatsapp',
                    'destination' => $phone,
                    'message_body' => $rendered['message'],
                    'status' => $initialStatus,
                    'branch_id' => $appointment->branch_id ?? $appointment->pet?->created_at_branch_id,
                ]);
                $summary['prepared']++;
            } catch (QueryException $e) {
                $summary['skipped_duplicate']++;
            }
        }
    }

    protected function queueReminderForVaccination(
        Vaccination $vac,
        string $type,
        int $attempt,
        string $scheduledDate,
        string $initialStatus,
        bool $dryRun,
        array &$summary
    ): void {
        $tutors = $vac->pet?->tutors ?? collect();
        if ($tutors->isEmpty()) {
            $summary['skipped_no_tutor']++;
            return;
        }

        foreach ($tutors as $tutor) {
            $this->queueReminderForSingleTutor($vac, $tutor, $type, $attempt, $scheduledDate, $initialStatus, $dryRun, $summary);
        }
    }

    protected function queueReminderForSingleTutor(
        Vaccination $vac,
        Tutor $tutor,
        string $type,
        int $attempt,
        string $scheduledDate,
        string $initialStatus,
        bool $dryRun,
        array &$summary
    ): void {
        $phone = $tutor->normalizedWhatsAppPhone();
        if (!$phone) {
            $summary['skipped_invalid_phone']++;
            return;
        }

        if (!$tutor->canReceiveAutoWhatsApp()) {
            $summary['skipped_no_opt_in']++;
            return;
        }

        $dueDate = $vac->effective_due_date;
        if (!$dueDate) {
            $summary['skipped_invalid_data']++;
            return;
        }
        $refDate = $dueDate->toDateString();
        $idempotencyKey = $this->buildIdempotencyKey($vac->id, $tutor->id, $type, $refDate, $attempt);

        if (VaccinationReminder::where('idempotency_key', $idempotencyKey)->exists()) {
            $summary['skipped_duplicate']++;
            return;
        }

        $rendered = $this->renderMessage($vac, $tutor, $type);
        if (!$rendered['ok']) {
            $summary['skipped_invalid_data']++;
            return;
        }

        if ($dryRun) {
            $summary['prepared']++;
            return;
        }

        try {
            VaccinationReminder::create([
                'category' => VaccinationReminder::CATEGORY_VACCINATION,
                'vaccination_id' => $vac->id,
                'appointment_id' => null,
                'pet_id' => $vac->pet_id,
                'tutor_id' => $tutor->id,
                'reminder_type' => $type,
                'reference_date' => $refDate,
                'attempt_number' => $attempt,
                'idempotency_key' => $idempotencyKey,
                'scheduled_date' => $scheduledDate,
                'channel' => 'whatsapp',
                'destination' => $phone,
                'message_body' => $rendered['message'],
                'status' => $initialStatus,
                'branch_id' => $vac->branch_id ?? $vac->pet?->created_at_branch_id,
            ]);
            $summary['prepared']++;
        } catch (QueryException $e) {
            // Restricao UNIQUE protege contra condicoes de corrida
            $summary['skipped_duplicate']++;
        }
    }

    public function buildIdempotencyKey(int $vaccinationId, int $tutorId, string $type, string $referenceDate, int $attempt = 1): string
    {
        $key = "v:{$vaccinationId}|t:{$tutorId}|type:{$type}|ref:{$referenceDate}";
        if ($type === VaccinationReminder::TYPE_OVERDUE) {
            $key .= "|att:{$attempt}";
        }
        return $key;
    }

    /**
     * FASE B DA ROTINA DIARIA: Envia em lote os lembretes pendentes atraves do NotificationService existente.
     */
    public function dispatchPendingReminders(int $limit = 100, bool $respectAutoSendSetting = true): array
    {
        $lock = Cache::lock('notificacoes:lembretes', 3600);
        if (\App\Services\Notification\WhatsApp\MyZapClient::aguardandoConexao() || ! $lock->get()) {
            return [
                'auto_send_disabled' => false,
                'processed' => 0,
                'sent_to_api' => 0,
                'failed' => 0,
                'cancelled' => 0,
            ];
        }

        try {
            @set_time_limit(0);
            return $this->enviarLembretesPendentes($limit, $respectAutoSendSetting);
        } finally {
            $lock->release();
        }
    }

    private function enviarLembretesPendentes(int $limit = 100, bool $respectAutoSendSetting = true): array
    {
        $settings = $this->getSettings();
        $result = [
            'auto_send_disabled' => false,
            'processed' => 0,
            'sent_to_api' => 0,
            'failed' => 0,
            'cancelled' => 0,
        ];

        if ($respectAutoSendSetting && !$settings['auto_send_enabled']) {
            $result['auto_send_disabled'] = true;
            return $result;
        }

        $reminders = VaccinationReminder::with(['vaccination.pet', 'appointment.pet', 'pet', 'tutor'])
            ->where('status', VaccinationReminder::STATUS_PENDING)
            ->whereDate('scheduled_date', '<=', Carbon::today())
            ->orderBy('scheduled_date')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($reminders as $reminder) {
            $result['processed']++;

            $category = $reminder->category ?: VaccinationReminder::CATEGORY_VACCINATION;
            $tutor = $reminder->tutor;
            $resolvedPet = $reminder->pet ?? $reminder->vaccination?->pet ?? $reminder->appointment?->pet;

            if (!$resolvedPet || !$resolvedPet->canReceiveNotifications()) {
                $reminder->update([
                    'status' => VaccinationReminder::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_reason' => 'Animal inativado ou com notificações desativadas antes do envio',
                ]);
                $result['cancelled']++;
                continue;
            }

            // Revalida integridade conforme a categoria do lembrete
            if ($category === VaccinationReminder::CATEGORY_VACCINATION) {
                $vac = $reminder->vaccination;
                if (!$vac || $vac->followup_status !== Vaccination::FOLLOWUP_PENDING) {
                    $reminder->update([
                        'status' => VaccinationReminder::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'cancelled_reason' => 'Vacinação já concluída ou cancelada antes do envio',
                    ]);
                    $result['cancelled']++;
                    continue;
                }

                $vacDueDate = $vac->effective_due_date;
                if ($reminder->reference_date && $vacDueDate && $vacDueDate->toDateString() !== $reminder->reference_date->toDateString()) {
                    $reminder->update([
                        'status' => VaccinationReminder::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'cancelled_reason' => 'Data prevista da aplicação foi alterada',
                    ]);
                    $result['cancelled']++;
                    continue;
                }
            } elseif ($category === VaccinationReminder::CATEGORY_BIRTHDAY) {
                if (!$reminder->pet || !$reminder->pet->is_active) {
                    $reminder->update([
                        'status' => VaccinationReminder::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'cancelled_reason' => 'Animal inativo ou removido antes do envio',
                    ]);
                    $result['cancelled']++;
                    continue;
                }
            } elseif ($category === VaccinationReminder::CATEGORY_GROOMING) {
                $appt = $reminder->appointment;
                if (!$appt || in_array($appt->status, ['cancelled', 'completed', 'delivered'], true)) {
                    $reminder->update([
                        'status' => VaccinationReminder::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'cancelled_reason' => 'Agendamento de Banho e Tosa já concluído ou cancelado',
                    ]);
                    $result['cancelled']++;
                    continue;
                }
            }

            if (!$tutor || !$tutor->canReceiveAutoWhatsApp()) {
                $reminder->update([
                    'status' => VaccinationReminder::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_reason' => 'Tutor sem autorização de WhatsApp ou telefone inválido',
                ]);
                $result['cancelled']++;
                continue;
            }

            $sent = $this->transmitReminder($reminder);
            if ($sent) {
                $result['sent_to_api']++;
            } else {
                $result['failed']++;
            }
        }

        Cache::forget(self::CACHE_STATS_KEY);
        return $result;
    }

    /**
     * Envio manual de Vacina iniciado pelo funcionario (com mensagem pre-visualizada e confirmada).
     */
    public function sendManualWhatsApp(
        Vaccination $vaccination,
        Tutor $tutor,
        string $messageBody,
        int $userId,
        ?string $reminderType = null
    ): VaccinationReminder {
        if ($tutor->whatsapp_opt_in !== true) {
            throw new \InvalidArgumentException('Envio bloqueado (LGPD): o tutor precisa estar sinalizado como "Autorizado pelo tutor" no cadastro antes de receber mensagens via WhatsApp.');
        }

        $phone = $tutor->normalizedWhatsAppPhone();
        if (!$phone) {
            throw new \InvalidArgumentException('O tutor não possui um número de telefone válido com DDD para WhatsApp.');
        }

        $cleanBody = trim($messageBody);
        if ($cleanBody === '') {
            throw new \InvalidArgumentException('A mensagem não pode estar vazia.');
        }

        $type = $reminderType ?: VaccinationReminder::TYPE_MANUAL;
        $refDate = $vaccination->effective_due_date ? $vaccination->effective_due_date->toDateString() : Carbon::today()->toDateString();

        $reminder = VaccinationReminder::create([
            'category' => VaccinationReminder::CATEGORY_VACCINATION,
            'vaccination_id' => $vaccination->id,
            'appointment_id' => null,
            'pet_id' => $vaccination->pet_id,
            'tutor_id' => $tutor->id,
            'reminder_type' => $type,
            'reference_date' => $refDate,
            'attempt_number' => 1,
            'idempotency_key' => 'manual:' . Str::uuid()->toString(),
            'scheduled_date' => Carbon::today()->toDateString(),
            'channel' => 'whatsapp',
            'destination' => $phone,
            'message_body' => $cleanBody,
            'status' => VaccinationReminder::STATUS_PENDING,
            'sent_by_user_id' => $userId,
            'branch_id' => $vaccination->branch_id ?? $vaccination->pet?->created_at_branch_id,
        ]);

        $this->transmitReminder($reminder);

        // Registra o horario do contato sem concluir a vacinacao!
        if ($reminder->status === VaccinationReminder::STATUS_SENT_TO_API) {
            $vaccination->update([
                'last_contact_at' => now(),
                'last_contact_notes' => 'WhatsApp enviado manualmente para ' . $tutor->name . ' (' . $phone . ')',
            ]);
        }

        return $reminder->fresh();
    }

    /**
     * Envio manual de Felicitação de Aniversário (Pet) via WhatsApp.
     */
    public function sendManualBirthdayWhatsApp(
        Pet $pet,
        Tutor $tutor,
        string $messageBody,
        int $userId
    ): VaccinationReminder {
        if ($tutor->whatsapp_opt_in !== true) {
            throw new \InvalidArgumentException('Envio bloqueado (LGPD): o tutor precisa estar sinalizado como "Autorizado pelo tutor" no cadastro antes de receber mensagens via WhatsApp.');
        }

        $phone = $tutor->normalizedWhatsAppPhone();
        if (!$phone) {
            throw new \InvalidArgumentException('O tutor não possui um número de telefone válido com DDD para WhatsApp.');
        }

        $cleanBody = trim($messageBody);
        if ($cleanBody === '') {
            throw new \InvalidArgumentException('A mensagem não pode estar vazia.');
        }

        $reminder = VaccinationReminder::create([
            'category' => VaccinationReminder::CATEGORY_BIRTHDAY,
            'vaccination_id' => null,
            'appointment_id' => null,
            'pet_id' => $pet->id,
            'tutor_id' => $tutor->id,
            'reminder_type' => VaccinationReminder::TYPE_BIRTHDAY_MANUAL,
            'reference_date' => Carbon::today()->toDateString(),
            'attempt_number' => 1,
            'idempotency_key' => 'manual-bday:' . Str::uuid()->toString(),
            'scheduled_date' => Carbon::today()->toDateString(),
            'channel' => 'whatsapp',
            'destination' => $phone,
            'message_body' => $cleanBody,
            'status' => VaccinationReminder::STATUS_PENDING,
            'sent_by_user_id' => $userId,
            'branch_id' => $pet->created_at_branch_id,
        ]);

        $this->transmitReminder($reminder);
        return $reminder->fresh();
    }

    /**
     * Envio manual de Lembrete de Banho e Tosa via WhatsApp.
     */
    public function sendManualGroomingWhatsApp(
        Appointment $appointment,
        Tutor $tutor,
        string $messageBody,
        int $userId
    ): VaccinationReminder {
        if ($tutor->whatsapp_opt_in !== true) {
            throw new \InvalidArgumentException('Envio bloqueado (LGPD): o tutor precisa estar sinalizado como "Autorizado pelo tutor" no cadastro antes de receber mensagens via WhatsApp.');
        }

        $phone = $tutor->normalizedWhatsAppPhone();
        if (!$phone) {
            throw new \InvalidArgumentException('O tutor não possui um número de telefone válido com DDD para WhatsApp.');
        }

        $cleanBody = trim($messageBody);
        if ($cleanBody === '') {
            throw new \InvalidArgumentException('A mensagem não pode estar vazia.');
        }

        $refDate = $appointment->date ? $appointment->date->toDateString() : Carbon::today()->toDateString();

        $reminder = VaccinationReminder::create([
            'category' => VaccinationReminder::CATEGORY_GROOMING,
            'vaccination_id' => null,
            'appointment_id' => $appointment->id,
            'pet_id' => $appointment->pet_id,
            'tutor_id' => $tutor->id,
            'reminder_type' => VaccinationReminder::TYPE_GROOMING_MANUAL,
            'reference_date' => $refDate,
            'attempt_number' => 1,
            'idempotency_key' => 'manual-groom:' . Str::uuid()->toString(),
            'scheduled_date' => Carbon::today()->toDateString(),
            'channel' => 'whatsapp',
            'destination' => $phone,
            'message_body' => $cleanBody,
            'status' => VaccinationReminder::STATUS_PENDING,
            'sent_by_user_id' => $userId,
            'branch_id' => $appointment->branch_id ?? $appointment->pet?->created_at_branch_id,
        ]);

        $this->transmitReminder($reminder);
        return $reminder->fresh();
    }

    /**
     * Reprocessa um lembrete que falhou ou estava preparado aguardando liberacao.
     */
    public function reprocessReminder(VaccinationReminder $reminder, ?int $userId = null): VaccinationReminder
    {
        $reminder->load(['vaccination.pet', 'appointment.pet', 'pet', 'tutor']);
        $category = $reminder->category ?: VaccinationReminder::CATEGORY_VACCINATION;

        if ($category === VaccinationReminder::CATEGORY_VACCINATION) {
            $vac = $reminder->vaccination;
            if (!$vac || $vac->followup_status !== Vaccination::FOLLOWUP_PENDING) {
                $reminder->update([
                    'status' => VaccinationReminder::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_reason' => 'Cancelado no reprocessamento: vacinação já concluída ou cancelada',
                ]);
                return $reminder->fresh();
            }
        } elseif ($category === VaccinationReminder::CATEGORY_GROOMING) {
            $appt = $reminder->appointment;
            if (!$appt || in_array($appt->status, ['cancelled', 'completed', 'delivered'], true)) {
                $reminder->update([
                    'status' => VaccinationReminder::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_reason' => 'Cancelado no reprocessamento: agendamento de Banho e Tosa já concluído ou cancelado',
                ]);
                return $reminder->fresh();
            }
        }

        if ($userId) {
            $reminder->sent_by_user_id = $userId;
        }
        $reminder->status = VaccinationReminder::STATUS_PENDING;
        $reminder->error_message = null;
        $reminder->save();

        $this->transmitReminder($reminder);
        return $reminder->fresh();
    }

    /**
     * Executa o envio real atraves do NotificationService existente e registra em NotificationLog.
     * Quando o provedor ativo for Meta WhatsApp Cloud API com Templates habilitados, envia via type="template".
     * Nunca assume status "delivered" apenas pela aceitacao da API — registra "sent_to_api".
     */
    protected function transmitReminder(VaccinationReminder $reminder): bool
    {
        $destination = (string) $reminder->destination;
        $message = (string) $reminder->message_body;
        $metaTemplateUsed = null;

        try {
            $reminder->loadMissing(['tutor', 'pet']);

            // Bloqueio global LGPD na camada final de transmissão
            if ($reminder->tutor && $reminder->tutor->whatsapp_opt_in !== true) {
                $reminder->update([
                    'status' => VaccinationReminder::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_reason' => 'Bloqueado (LGPD): tutor não autorizado para mensagens WhatsApp.',
                    'error_message' => 'Envio bloqueado (LGPD): tutor não autorizado no cadastro.',
                ]);

                return false;
            }

            $metaService = app(MetaWhatsAppTemplateService::class);
            $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);
            $cta = $ctaService->isEnabled()
                ? $ctaService->resolveForTutor($reminder->tutor, $reminder->pet, $reminder->branch_id ?? null, 'whatsapp_' . ($reminder->category ?: 'reminder'))
                : null;

            if ($metaService->isTemplatesModeEnabled()) {
                $settings = $this->getSettings();
                $slotKey = $this->resolveMetaSlotKeyForReminder($reminder, $metaService);
                $registry = $metaService->getRegistry($settings);
                $entry = $registry[$slotKey] ?? null;

                if ($entry && !empty($entry['meta_name'])) {
                    $replacements = $this->buildPlaceholderValuesForReminder($reminder);
                    $bodyParams = $metaService->buildBodyParameters(
                        $slotKey,
                        $replacements,
                        $settings[$slotKey] ?? null
                    );
                    $metaTemplateUsed = $entry['meta_name'];

                    $sendResult = $this->notificationService->sendWhatsAppTemplate(
                        $destination,
                        $entry['meta_name'],
                        $bodyParams,
                        $message,
                        $entry['language'] ?? null,
                        $cta['token'] ?? null,
                        $cta['url'] ?? null,
                        $cta['button_text'] ?? null,
                        $cta['footer_text'] ?? null
                    );
                } else {
                    $sendResult = $this->notificationService->sendWhatsAppWithStoreCta(
                        $destination,
                        $message,
                        $reminder->tutor,
                        $reminder->pet,
                        $reminder->branch_id ?? null,
                        'whatsapp_' . ($reminder->category ?: 'reminder')
                    );
                }
            } else {
                $sendResult = $this->notificationService->sendWhatsAppWithStoreCta(
                    $destination,
                    $message,
                    $reminder->tutor,
                    $reminder->pet,
                    $reminder->branch_id ?? null,
                    'whatsapp_' . ($reminder->category ?: 'reminder')
                );
            }
        } catch (\Throwable $e) {
            Log::error('Vaccination reminder WhatsApp exception', [
                'reminder_id' => $reminder->id,
                'meta_template' => $metaTemplateUsed,
                'error' => $e->getMessage(),
            ]);
            $sendResult = \App\Services\Notification\NotificationResult::failed('exception', $e->getMessage());
        }

        $logPrefix = match ($reminder->category) {
            VaccinationReminder::CATEGORY_BIRTHDAY => 'birthday_whatsapp_',
            VaccinationReminder::CATEGORY_GROOMING => 'grooming_reminder_',
            default => 'vaccine_reminder_',
        };
        $logType = $logPrefix . $reminder->reminder_type;
        $loggedMessage = $metaTemplateUsed
            ? "[Template Meta: {$metaTemplateUsed}]\n{$message}"
            : $message;

        if ($sendResult->success) {
            $reminder->update([
                'status' => VaccinationReminder::STATUS_SENT_TO_API,
                'sent_at' => now(),
                'provider' => $sendResult->provider,
                'provider_message_id' => $sendResult->messageId,
                'error_message' => null,
            ]);

            NotificationLog::create([
                'pet_id' => $reminder->pet_id,
                'tutor_id' => $reminder->tutor_id,
                'type' => $logType,
                'channel' => 'whatsapp',
                'destination' => $destination,
                'sent_at' => now(),
                'status' => VaccinationReminder::STATUS_SENT_TO_API,
                'message' => $loggedMessage,
                'error_message' => null,
                'branch_id' => $reminder->branch_id,
            ]);

            return true;
        }

        $errorMsg = $sendResult->error ?? 'Erro desconhecido no provedor de WhatsApp.';
        $reminder->update([
            'status' => VaccinationReminder::STATUS_FAILED,
            'provider' => $sendResult->provider,
            'error_message' => $errorMsg,
        ]);

        NotificationLog::create([
            'pet_id' => $reminder->pet_id,
            'tutor_id' => $reminder->tutor_id,
            'type' => $logType,
            'channel' => 'whatsapp',
            'destination' => $destination,
            'sent_at' => now(),
            'status' => VaccinationReminder::STATUS_FAILED,
            'message' => $loggedMessage,
            'error_message' => $errorMsg,
            'branch_id' => $reminder->branch_id,
        ]);

        return false;
    }

    protected function resolveMetaSlotKeyForReminder(
        VaccinationReminder $reminder,
        MetaWhatsAppTemplateService $metaService
    ): string {
        $type = (string) $reminder->reminder_type;
        if ($type === VaccinationReminder::TYPE_MANUAL && $reminder->vaccination) {
            $type = $this->resolveReminderTypeForVaccination($reminder->vaccination);
        }

        return $metaService->slotKeyForReminderType($type, $reminder->category);
    }

    /**
     * Monta o mapa de placeholders do lembrete para preenchimento posicional ({{1}}, {{2}}...) na Meta Cloud API.
     *
     * @return array<string, string>
     */
    protected function buildPlaceholderValuesForReminder(VaccinationReminder $reminder): array
    {
        $reminder->loadMissing([
            'vaccination.pet',
            'appointment.pet',
            'appointment.services.service',
            'appointment.groomer',
            'appointment.vet',
            'pet',
            'tutor',
        ]);

        $tutor = $reminder->tutor;
        $pet = $reminder->pet ?? $reminder->vaccination?->pet ?? $reminder->appointment?->pet;
        $clinicName = function_exists('branding')
            ? (branding('clinic_name') ?: 'Clínica Veterinária Amigo Bicho')
            : 'Clínica Veterinária Amigo Bicho';

        $tutorName = $tutor ? trim((string) ($tutor->getRawOriginal('name') ?: $tutor->name)) : 'Tutor';
        $petName = trim((string) ($pet?->name ?? 'Pet'));

        $replacements = [
            '{NOME_TUTOR}' => $tutorName ?: 'Tutor',
            '{NOME_ANIMAL}' => $petName ?: 'Pet',
            '{CLINICA}' => $clinicName,
            '{NOME_CLINICA}' => $clinicName,
        ];

        if ($reminder->tutor) {
            $replacements['{LINK_PEDIDO_ONLINE}'] = route('online-store.identify');
        }

        if ($reminder->vaccination) {
            $vac = $reminder->vaccination;
            $recordType = $vac->record_type ?? Vaccination::TYPE_VACCINE;
            $recordTypeLabel = $vac->record_type_label;
            $vaccineDisplay = trim((string) ($vac->vaccine ?? ''));

            if ($vac->sequence_number && $vac->sequence_total) {
                $doseStage = "{$vac->sequence_number}ª dose ({$vac->sequence_number}/{$vac->sequence_total})";
                if (!str_contains($vaccineDisplay, "{$vac->sequence_number}/{$vac->sequence_total}")) {
                    $vaccineDisplay .= " — {$doseStage}";
                }
            }

            if ($recordType !== Vaccination::TYPE_VACCINE && $vaccineDisplay !== '' && !str_starts_with(mb_strtolower($vaccineDisplay), mb_strtolower($recordTypeLabel))) {
                $vaccineDisplay = "{$recordTypeLabel}: {$vaccineDisplay}";
            }

            $dueDate = $vac->effective_due_date ?? $reminder->reference_date ?? $reminder->scheduled_date;

            $replacements['{NOME_VACINA}'] = $vaccineDisplay ?: $recordTypeLabel;
            $replacements['{TIPO_REGISTRO}'] = $recordTypeLabel;
            $replacements['{ETAPA_DOSE}'] = ($vac->sequence_number && $vac->sequence_total)
                ? "{$vac->sequence_number}ª dose ({$vac->sequence_number}/{$vac->sequence_total})"
                : trim((string) ($vac->dose ?? ''));
            $replacements['{DATA_VACINACAO}'] = $dueDate ? Carbon::parse($dueDate)->format('d/m/Y') : '';
            $replacements['{LABORATORIO}'] = trim((string) ($vac->laboratory ?? ''));
            $replacements['{DATA_APLICACAO}'] = $vac->date ? $vac->date->format('d/m/Y') : '';
        }

        if ($pet) {
            $ageYears = $pet->birth_date ? (int) $pet->birth_date->diffInYears(Carbon::today()) : null;
            $ageLabel = match (true) {
                $ageYears === null => '-',
                $ageYears <= 0 => 'menos de 1 ano',
                $ageYears === 1 => '1 aninho',
                default => "{$ageYears} anos",
            };
            $replacements['{DATA_NASCIMENTO}'] = $pet->birth_date ? $pet->birth_date->format('d/m/Y') : '';
            $replacements['{IDADE_ANIMAL}'] = $ageLabel;
        }

        if ($reminder->appointment) {
            $appt = $reminder->appointment;
            $serviceNames = $appt->services
                ->map(fn ($as) => $as->service?->name)
                ->filter()
                ->unique()
                ->implode(', ');
            if ($serviceNames === '') {
                $serviceNames = trim((string) ($appt->reason ?: 'Banho e Tosa'));
            }
            $timeFormatted = $appt->time
                ? (is_string($appt->time) ? substr($appt->time, 0, 5) : $appt->time->format('H:i'))
                : 'horário a confirmar';

            $replacements['{DATA_AGENDAMENTO}'] = $appt->date ? $appt->date->format('d/m/Y') : '';
            $replacements['{HORARIO_AGENDAMENTO}'] = $timeFormatted;
            $replacements['{SERVICO_BANHO_TOSA}'] = $serviceNames;
            $replacements['{PACOTE_BANHO_TOSA}'] = '';
            $replacements['{PROFISSIONAL}'] = trim((string) ($appt->groomer?->name ?? $appt->vet?->name ?? 'Equipe de Estética'));
        }

        return $replacements;
    }

    /**
     * Ao registrar uma nova vacina aplicada, conclui automaticamente a pendencia anterior correspondente
     * e cancela todos os lembretes futuros relacionados.
     */
    public function autoCompletePreviousForNewVaccination(Vaccination $newVaccination, ?int $explicitPendingId = null): int
    {
        $completedCount = 0;

        if ($explicitPendingId) {
            $explicit = Vaccination::where('id', $explicitPendingId)
                ->where('pet_id', $newVaccination->pet_id)
                ->where('followup_status', Vaccination::FOLLOWUP_PENDING)
                ->first();

            if ($explicit) {
                $explicit->update([
                    'followup_status' => Vaccination::FOLLOWUP_COMPLETED,
                    'completed_by_vaccination_id' => $newVaccination->id,
                ]);
                $completedCount++;
            }
        }

        $targetFamily = $this->resolveFamilyKey($newVaccination);
        $hasRecordTypeCol = \Illuminate\Support\Facades\Schema::hasColumn('vaccinations', 'record_type');

        $openCandidates = Vaccination::where('pet_id', $newVaccination->pet_id)
            ->where('id', '!=', $newVaccination->id)
            ->where('status', Vaccination::STATUS_APPLIED)
            ->where('followup_status', Vaccination::FOLLOWUP_PENDING)
            ->when($hasRecordTypeCol, fn ($q) => $q->where('record_type', $newVaccination->record_type ?? Vaccination::TYPE_VACCINE))
            ->where(function ($q) use ($newVaccination) {
                $q->whereNull('date')
                  ->orWhereDate('date', '<=', $newVaccination->date);
            })
            ->get();

        foreach ($openCandidates as $cand) {
            if ($this->resolveFamilyKey($cand) === $targetFamily) {
                $cand->update([
                    'followup_status' => Vaccination::FOLLOWUP_COMPLETED,
                    'completed_by_vaccination_id' => $newVaccination->id,
                ]);
                $completedCount++;
            }
        }

        Cache::forget(self::CACHE_STATS_KEY);
        return $completedCount;
    }

    /**
     * Marca manualmente uma pendencia como cancelada (ex.: protocolo encerrado), cancelando lembretes futuros.
     */
    public function cancelPendingVaccination(Vaccination $vaccination, string $reason = 'Pendência cancelada pela clínica'): void
    {
        $vaccination->update([
            'followup_status' => Vaccination::FOLLOWUP_CANCELLED,
            'last_contact_notes' => trim(($vaccination->last_contact_notes ? $vaccination->last_contact_notes . "\n" : '') . $reason),
        ]);
    }

    /**
     * Registra contato realizado com o tutor (telefone/balcao/presencial) como Notificação Manual auditável.
     */
    public function registerContact(Vaccination $vaccination, ?string $notes = null, ?int $userId = null, ?string $method = null): VaccinationReminder
    {
        return $this->markManualNotifiedForVaccination($vaccination, $userId, $notes, $method);
    }

    /**
     * Marca um registro preventivo (vacina/vermífugo/antiparasitário) como "Notificado Manualmente".
     * Preserva histórico de ocorrências anteriores e nunca registra como envio WhatsApp.
     */
    public function markManualNotifiedForVaccination(
        Vaccination $vaccination,
        ?int $userId = null,
        ?string $notes = null,
        ?string $method = null
    ): VaccinationReminder {
        $vaccination->loadMissing('pet.tutors');
        $tutor = $vaccination->pet?->tutors?->first();
        $now = now();
        $cleanMethod = trim((string) ($method ?: 'Presencial / Ligação'));
        $cleanNotes = trim((string) ($notes ?? ''));

        $attempt = VaccinationReminder::where('vaccination_id', $vaccination->id)
            ->where('channel', VaccinationReminder::CHANNEL_MANUAL)
            ->count() + 1;

        $messageBody = $cleanNotes !== ''
            ? "[{$cleanMethod}] {$cleanNotes}"
            : "Tutor notificado manualmente ({$cleanMethod}).";

        $reminder = VaccinationReminder::create([
            'category' => VaccinationReminder::CATEGORY_VACCINATION,
            'vaccination_id' => $vaccination->id,
            'pet_id' => $vaccination->pet_id,
            'tutor_id' => $tutor?->id,
            'reminder_type' => VaccinationReminder::TYPE_MANUAL_CONTACT,
            'reference_date' => ($vaccination->effective_due_date ?? today())->toDateString(),
            'attempt_number' => $attempt,
            'scheduled_date' => $now->toDateString(),
            'sent_at' => $now,
            'channel' => VaccinationReminder::CHANNEL_MANUAL,
            'destination' => $cleanMethod,
            'message_body' => $messageBody,
            'provider' => 'manual',
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            'sent_by_user_id' => $userId,
            'branch_id' => $vaccination->branch_id,
        ]);

        NotificationLog::create([
            'pet_id' => $vaccination->pet_id,
            'tutor_id' => $tutor?->id,
            'type' => 'manual_notification',
            'channel' => 'manual',
            'destination' => $cleanMethod,
            'sent_at' => $now,
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            'message' => $messageBody,
            'branch_id' => $vaccination->branch_id,
        ]);

        $vaccination->update([
            'last_contact_at' => $now,
            'last_contact_notes' => $cleanNotes !== '' ? $cleanNotes : ($vaccination->last_contact_notes ?: $cleanMethod),
        ]);

        return $reminder->load('sentByUser');
    }

    /**
     * Marca um agendamento (ex.: Banho & Tosa / consulta) como "Notificado Manualmente".
     */
    public function markManualNotifiedForAppointment(
        Appointment $appointment,
        ?int $userId = null,
        ?string $notes = null,
        ?string $method = null
    ): VaccinationReminder {
        $appointment->loadMissing('pet.tutors');
        $tutor = $appointment->pet?->tutors?->first();
        $now = now();
        $cleanMethod = trim((string) ($method ?: 'Presencial / Ligação'));
        $cleanNotes = trim((string) ($notes ?? ''));

        $attempt = VaccinationReminder::where('appointment_id', $appointment->id)
            ->where('channel', VaccinationReminder::CHANNEL_MANUAL)
            ->count() + 1;

        $messageBody = $cleanNotes !== ''
            ? "[{$cleanMethod}] {$cleanNotes}"
            : "Tutor notificado manualmente sobre horário/agendamento ({$cleanMethod}).";

        $reminder = VaccinationReminder::create([
            'category' => VaccinationReminder::CATEGORY_GROOMING,
            'appointment_id' => $appointment->id,
            'pet_id' => $appointment->pet_id,
            'tutor_id' => $tutor?->id,
            'reminder_type' => VaccinationReminder::TYPE_GROOMING_MANUAL,
            'reference_date' => $appointment->date?->toDateString() ?? $now->toDateString(),
            'attempt_number' => $attempt,
            'scheduled_date' => $now->toDateString(),
            'sent_at' => $now,
            'channel' => VaccinationReminder::CHANNEL_MANUAL,
            'destination' => $cleanMethod,
            'message_body' => $messageBody,
            'provider' => 'manual',
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            'sent_by_user_id' => $userId,
            'branch_id' => $appointment->branch_id,
        ]);

        NotificationLog::create([
            'pet_id' => $appointment->pet_id,
            'tutor_id' => $tutor?->id,
            'type' => 'manual_notification',
            'channel' => 'manual',
            'destination' => $cleanMethod,
            'sent_at' => $now,
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            'message' => $messageBody,
            'branch_id' => $appointment->branch_id,
        ]);

        return $reminder->load('sentByUser');
    }

    /**
     * Marca um aniversariante como "Notificado Manualmente".
     */
    public function markManualNotifiedForBirthday(
        Pet $pet,
        ?int $userId = null,
        ?string $notes = null,
        ?string $method = null
    ): VaccinationReminder {
        $pet->loadMissing('tutors');
        $tutor = $pet->tutors->first();
        $now = now();
        $cleanMethod = trim((string) ($method ?: 'Presencial / Ligação'));
        $cleanNotes = trim((string) ($notes ?? ''));

        $attempt = VaccinationReminder::where('pet_id', $pet->id)
            ->where('category', VaccinationReminder::CATEGORY_BIRTHDAY)
            ->where('channel', VaccinationReminder::CHANNEL_MANUAL)
            ->whereDate('scheduled_date', $now->toDateString())
            ->count() + 1;

        $messageBody = $cleanNotes !== ''
            ? "[{$cleanMethod}] {$cleanNotes}"
            : "Tutor parabenizado manualmente ({$cleanMethod}).";

        $reminder = VaccinationReminder::create([
            'category' => VaccinationReminder::CATEGORY_BIRTHDAY,
            'pet_id' => $pet->id,
            'tutor_id' => $tutor?->id,
            'reminder_type' => VaccinationReminder::TYPE_BIRTHDAY_MANUAL,
            'reference_date' => $now->toDateString(),
            'attempt_number' => $attempt,
            'scheduled_date' => $now->toDateString(),
            'sent_at' => $now,
            'channel' => VaccinationReminder::CHANNEL_MANUAL,
            'destination' => $cleanMethod,
            'message_body' => $messageBody,
            'provider' => 'manual',
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            'sent_by_user_id' => $userId,
            'branch_id' => $pet->created_at_branch_id,
        ]);

        NotificationLog::create([
            'pet_id' => $pet->id,
            'tutor_id' => $tutor?->id,
            'type' => 'manual_notification',
            'channel' => 'manual',
            'destination' => $cleanMethod,
            'sent_at' => $now,
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            'message' => $messageBody,
            'branch_id' => $pet->created_at_branch_id,
        ]);

        return $reminder->load('sentByUser');
    }

    /**
     * Desfaz uma marcação manual SEM apagar o histórico de auditoria.
     */
    public function undoManualNotification(VaccinationReminder $reminder, ?int $userId = null, ?string $reason = null): VaccinationReminder
    {
        $userName = $userId ? (\App\Models\User::find($userId)?->name ?? "Usuário #{$userId}") : 'Sistema';
        $cancelReason = trim((string) ($reason ?: "Marcação manual desfeita por {$userName} em " . now()->format('d/m/Y H:i')));

        $reminder->update([
            'status' => VaccinationReminder::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancelled_reason' => $cancelReason,
        ]);

        return $reminder->fresh();
    }

    protected function resolveFamilyKey(Vaccination $v): string
    {
        $cod = (string) ($v->sisvetw_cod_vac ?? '');
        if ($cod !== '' && isset($this->protocolFamilies[$cod])) {
            return $this->protocolFamilies[$cod];
        }

        $upper = mb_strtoupper(trim((string) $v->vaccine));
        if (str_contains($upper, 'V10') || str_contains($upper, 'V8')) {
            return 'V10';
        }
        if (str_contains($upper, 'GRIPE') || str_contains($upper, 'VANGUARD B')) {
            return 'GRIPE';
        }
        if (str_contains($upper, 'GIARDIA') || str_contains($upper, 'GIÁRDIA')) {
            return 'GIARDIA';
        }
        if (str_contains($upper, 'RAIVA') || str_contains($upper, 'ANTIRR')) {
            return 'RAIVA';
        }
        if (str_contains($upper, 'FELOCEL') && str_contains($upper, 'FELV')) {
            return 'FELOCELL_FELV';
        }
        if (str_contains($upper, 'FELOCEL') || str_contains($upper, 'QUADRUPLA')) {
            return 'FELOCEL_V4';
        }
        if (str_contains($upper, 'QUINTUPLA') || str_contains($upper, 'QUÍNTUPLA')) {
            return 'QUINTUPLA_FELINA';
        }
        if (str_contains($upper, 'VERMIF') || str_contains($upper, 'VERMÍF')) {
            return 'VERMIFUGO';
        }

        return $upper;
    }
}

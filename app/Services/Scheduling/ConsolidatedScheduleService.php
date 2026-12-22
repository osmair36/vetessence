<?php

namespace App\Services\Scheduling;

use App\Models\Appointment;
use App\Models\AppointmentWaitlist;
use App\Models\Branch;
use App\Models\ClinicResource;
use App\Models\ResourceBlock;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\User;
use App\Services\VetAvailabilityService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConsolidatedScheduleService
{
    public function __construct(
        private readonly VetAvailabilityService $availabilityService
    ) {}

    /**
     * Monta a visão consolidada simultânea de profissionais + recursos para uma data e filtros.
     */
    public function buildDayBoard(string $date, array $filters = []): array
    {
        $dateStr = substr(trim($date), 0, 10);
        $branchId = !empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $professionalId = !empty($filters['professional_id']) ? (int) $filters['professional_id'] : null;
        $resourceId = !empty($filters['resource_id']) ? (int) $filters['resource_id'] : null;
        $roleGroup = (string) ($filters['role_group'] ?? 'all'); // all | vets | groomers
        $specialty = trim((string) ($filters['specialty'] ?? ''));
        $type = trim((string) ($filters['type'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        // 1. Profissionais ativos (veterinários, especialistas, equipe de banho/tosa)
        $profQuery = User::with('role')
            ->where('is_active', true)
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->when($professionalId !== null, fn ($q) => $q->where('id', $professionalId))
            ->orderBy('name');

        if ($roleGroup === 'vets') {
            $profQuery->where(fn ($q) => $q->where('is_veterinarian', true)->orWhereHas('role', fn ($r) => $r->where('slug', 'veterinario')));
        } elseif ($roleGroup === 'groomers') {
            $profQuery->whereHas('role', fn ($r) => $r->whereIn('slug', ['tecnico', 'recepcionista', 'groomer', 'banhista']));
        } else {
            $profQuery->where(function ($q) {
                $q->where('is_veterinarian', true)
                    ->orWhereHas('role', fn ($r) => $r->whereIn('slug', ['veterinario', 'tecnico', 'recepcionista', 'groomer', 'banhista']));
            });
        }

        $professionals = $profQuery->get();
        if ($specialty !== '') {
            $professionals = $professionals->filter(function (User $u) use ($specialty) {
                $specs = is_array($u->specialties) ? $u->specialties : [];
                return collect($specs)->contains(fn ($s) => mb_strtolower((string) $s) === mb_strtolower($specialty));
            })->values();
        }

        // 2. Recursos compartilhados ativos
        $resources = ClinicResource::active()
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->when($resourceId !== null, fn ($q) => $q->where('id', $resourceId))
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        // 3. Agendamentos do dia
        $aptQuery = Appointment::withoutBranch()
            ->with(['pet.tutors', 'vet', 'groomer', 'resource', 'branch'])
            ->when($isSqlite, fn ($q) => $q->whereDate('date', $dateStr), fn ($q) => $q->where('date', $dateStr))
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($professionalId !== null, fn ($q) => $q->where(fn ($s) => $s->where('vet_id', $professionalId)->orWhere('groomer_id', $professionalId)))
            ->when($resourceId !== null, fn ($q) => $q->where('resource_id', $resourceId))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderBy('time');

        $appointments = $aptQuery->get();
        if ($search !== '') {
            $appointments = $appointments->filter(function (Appointment $a) use ($search) {
                $haystack = mb_strtolower(implode(' ', [
                    $a->pet->name ?? '',
                    $a->pet?->tutors?->first()?->name ?? '',
                    $a->vet->name ?? '',
                    $a->groomer->name ?? '',
                    $a->resource->name ?? '',
                    $a->reason ?? '',
                ]));
                return str_contains($haystack, $search);
            })->values();
        }

        // 4. Escalas e folgas do dia
        $shiftsByUser = StaffSchedule::whereDate('work_date', $dateStr)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('start_time')
            ->get()
            ->groupBy('user_id');

        $timeOffsByUser = StaffTimeOff::where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->get()
            ->keyBy('user_id');

        // 5. Bloqueios de recursos no dia
        $dayStart = Carbon::parse("{$dateStr} 00:00:00");
        $dayEnd = Carbon::parse("{$dateStr} 23:59:59");
        $blocksByResource = ResourceBlock::where('start_at', '<=', $dayEnd)
            ->where('end_at', '>=', $dayStart)
            ->orderBy('start_at')
            ->get()
            ->groupBy('clinic_resource_id');

        $profLanes = $professionals->map(function (User $u) use ($appointments, $shiftsByUser, $timeOffsByUser) {
            $userApts = $appointments->filter(fn (Appointment $a) => (int) $a->vet_id === $u->id || (int) $a->groomer_id === $u->id)->values();
            $shifts = $shiftsByUser->get($u->id, collect());
            $timeOff = $timeOffsByUser->get($u->id);

            $shiftMinutes = $shifts->sum(function ($s) {
                $st = Carbon::parse($s->start_time);
                $en = Carbon::parse($s->end_time);
                return max(0, $st->diffInMinutes($en, false));
            });
            if ($shiftMinutes === 0 && !$timeOff) {
                $shiftMinutes = 480; // 8h expediente padrão
            }

            $bookedMinutes = $userApts
                ->whereNotIn('status', ['cancelled', 'no_show'])
                ->sum(fn (Appointment $a) => (int) ($a->duration ?? 30));

            $occupancyPct = $shiftMinutes > 0 ? min(100, round(($bookedMinutes / $shiftMinutes) * 100, 1)) : 0.0;

            return [
                'user' => $u,
                'shifts' => $shifts,
                'time_off' => $timeOff,
                'appointments' => $userApts,
                'shift_minutes' => $shiftMinutes,
                'booked_minutes' => $bookedMinutes,
                'idle_minutes' => max(0, $shiftMinutes - $bookedMinutes),
                'occupancy_pct' => $occupancyPct,
            ];
        })->values();

        $resourceLanes = $resources->map(function (ClinicResource $r) use ($appointments, $blocksByResource) {
            $resApts = $appointments->filter(fn (Appointment $a) => (int) $a->resource_id === $r->id)->values();
            $blocks = $blocksByResource->get($r->id, collect());
            $bookedMinutes = $resApts
                ->whereNotIn('status', ['cancelled', 'no_show'])
                ->sum(fn (Appointment $a) => (int) ($a->duration ?? 30));
            $capacityMinutes = 600 * max(1, (int) $r->capacity); // 10h janela operacional

            return [
                'resource' => $r,
                'blocks' => $blocks,
                'appointments' => $resApts,
                'booked_minutes' => $bookedMinutes,
                'occupancy_pct' => min(100, round(($bookedMinutes / $capacityMinutes) * 100, 1)),
            ];
        })->values();

        $metrics = $this->computeOperationalMetrics($dateStr, $appointments, $profLanes, $branchId);

        return [
            'date' => $dateStr,
            'professional_lanes' => $profLanes,
            'resource_lanes' => $resourceLanes,
            'appointments' => $appointments,
            'metrics' => $metrics,
        ];
    }

    /**
     * Calcula métricas operacionais reais do dia e capacidade por unidade.
     */
    public function computeOperationalMetrics(string $dateStr, Collection $appointments, Collection $profLanes, ?int $branchId = null): array
    {
        $now = now();
        $activeApts = $appointments->whereNotIn('status', ['cancelled', 'no_show']);
        $totalShiftMin = (int) $profLanes->sum('shift_minutes');
        $totalBookedMin = (int) $profLanes->sum('booked_minutes');

        $delayed = $appointments->filter(function (Appointment $a) use ($now) {
            if (!in_array($a->status, ['scheduled', 'confirmed', 'checked_in', 'waiting'], true)) {
                return false;
            }
            $at = $a->scheduled_at;
            return $at !== null && $at->lt($now);
        })->count();

        $waitlistCount = AppointmentWaitlist::whereIn('status', [AppointmentWaitlist::STATUS_WAITING, AppointmentWaitlist::STATUS_NOTIFIED])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->count();

        $branches = Branch::where('is_active', true)
            ->when($branchId !== null, fn ($q) => $q->where('id', $branchId))
            ->orderBy('name')
            ->get();

        $branchCapacity = $branches->map(function (Branch $b) use ($appointments) {
            $bApts = $appointments->where('branch_id', $b->id);
            $bActive = $bApts->whereNotIn('status', ['cancelled', 'no_show'])->count();
            $bResources = ClinicResource::active()->where('branch_id', $b->id)->count();
            return [
                'branch_id' => $b->id,
                'branch_name' => $b->name,
                'total_appointments' => $bApts->count(),
                'active_appointments' => $bActive,
                'resources_count' => $bResources,
            ];
        })->values()->all();

        return [
            'total' => $appointments->count(),
            'active' => $activeApts->count(),
            'in_progress' => $appointments->where('status', 'in_progress')->count(),
            'waiting' => $appointments->whereIn('status', ['checked_in', 'waiting'])->count(),
            'completed' => $appointments->where('status', 'completed')->count(),
            'cancelled' => $appointments->where('status', 'cancelled')->count(),
            'no_show' => $appointments->where('status', 'no_show')->count(),
            'fit_ins' => $appointments->where('is_fit_in', true)->count(),
            'delayed' => $delayed,
            'waitlist_active' => $waitlistCount,
            'occupancy_pct' => $totalShiftMin > 0 ? min(100, round(($totalBookedMin / $totalShiftMin) * 100, 1)) : 0.0,
            'idle_minutes' => max(0, $totalShiftMin - $totalBookedMin),
            'booked_minutes' => $totalBookedMin,
            'shift_minutes' => $totalShiftMin,
            'branch_capacity' => $branchCapacity,
        ];
    }

    /**
     * Sugere horários livres / profissionais alternativos para encaixe ou lista de espera.
     */
    public function findAlternativeSlots(string $date, ?int $branchId = null, int $duration = 30, ?int $preferredVetId = null): array
    {
        $vets = User::where('is_active', true)
            ->where(fn ($q) => $q->where('is_veterinarian', true)->orWhereHas('role', fn ($r) => $r->where('slug', 'veterinario')))
            ->when($preferredVetId !== null, fn ($q) => $q->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$preferredVetId]))
            ->orderBy('name')
            ->limit(8)
            ->get();

        $suggestions = [];
        foreach ($vets as $vet) {
            $slots = $this->availabilityService->getSlotsForVet($vet->id, $date, $duration, $branchId, false, 0);
            if (!empty($slots)) {
                $suggestions[] = [
                    'vet_id' => $vet->id,
                    'vet_name' => $vet->name,
                    'is_preferred' => $preferredVetId !== null && $vet->id === $preferredVetId,
                    'slots' => array_slice($slots, 0, 6),
                ];
            }
        }

        return $suggestions;
    }

    public function listAllSpecialties(): array
    {
        return User::where('is_active', true)
            ->whereNotNull('specialties')
            ->pluck('specialties')
            ->flatten()
            ->filter(fn ($s) => is_string($s) && trim($s) !== '')
            ->map(fn ($s) => trim($s))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}

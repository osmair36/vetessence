<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Hospitalization;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Tutor;
use App\Models\VaccinationReminder;
use App\Models\ParasiteControl;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function index(
        VaccinationNotificationCenterService $vaccineCenter,
        \App\Services\ProductExpiryAlertService $expiryService
    ) {
        $vaccineStats = $vaccineCenter->getDashboardStats();
        $todayVaccinations = $vaccineCenter->getTodayVaccinations(15);
        $todayBirthdays = $vaccineCenter->getTodayBirthdays(10);
        $todayGroomings = $vaccineCenter->getTodayGroomingAppointments(10);
        $groomingAlerts = $vaccineCenter->getDashboardGroomingAlerts();
        $expiryService->syncAllAlerts();
        $expirySummary = $expiryService->getDashboardSummary();
        // Stats
        $stats = [
            'todayAppointments' => Appointment::where('date', today())
                ->whereIn('status', ['scheduled', 'confirmed', 'in_progress'])
                ->count(),
            'totalPets' => Pet::where('is_active', true)->count(),
            'monthRevenue' => Invoice::whereMonth('paid_at', now()->month)
                ->whereYear('paid_at', now()->year)
                ->where('status', 'paid')
                ->sum('total'),
            'lowStock' => Product::whereColumn('stock', '<=', 'min_stock')
                ->where('is_active', true)
                ->count(),
            'todayRevenue' => Invoice::whereDate('paid_at', today())
                ->where('status', 'paid')
                ->sum('total'),
            'todayProcedures' => MedicalRecord::whereDate('created_at', today())->count(),
            'activeHospitalizations' => Hospitalization::where('status', 'admitted')->count(),
            'overdueParasiteControls' => \Illuminate\Support\Facades\Schema::hasColumn('vaccinations', 'record_type')
                ? \App\Models\Vaccination::whereIn('record_type', [\App\Models\Vaccination::TYPE_DEWORMER, \App\Models\Vaccination::TYPE_ANTIPARASITIC])
                    ->overduePreventive()
                    ->count()
                : ParasiteControl::overdue()->count(),
            'onlineOrdersPending' => \Illuminate\Support\Facades\Schema::hasTable('online_orders')
                ? \App\Models\OnlineOrder::whereIn('status', [
                    \App\Models\OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW,
                    \App\Models\OnlineOrder::STATUS_AWAITING_PAYMENT,
                    \App\Models\OnlineOrder::STATUS_PAID,
                    \App\Models\OnlineOrder::STATUS_PAID_LATE,
                    \App\Models\OnlineOrder::STATUS_IN_SERVICE,
                    \App\Models\OnlineOrder::STATUS_PREPARING,
                    \App\Models\OnlineOrder::STATUS_READY_FOR_PICKUP,
                    \App\Models\OnlineOrder::STATUS_OUT_FOR_DELIVERY,
                ])->count()
                : 0,
            'onlineOrdersDeliveryReview' => \Illuminate\Support\Facades\Schema::hasTable('online_orders')
                ? \App\Models\OnlineOrder::where('status', \App\Models\OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW)->count()
                : 0,
        ];

        return view('dashboard', compact(
            'stats',
            'vaccineStats',
            'todayVaccinations',
            'todayBirthdays',
            'todayGroomings',
            'groomingAlerts',
            'expirySummary'
        ));
    }

    /**
     * Busca rápida global no cabeçalho do Dashboard (pets, tutores, telefone ou CPF).
     */
    public function quickSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['pets' => [], 'tutors' => []]);
        }

        $q = mb_substr($q, 0, 100);
        $like = '%' . $q . '%';
        $digits = preg_replace('/\D+/', '', $q) ?: '';
        $digitsLike = $digits !== '' ? '%' . $digits . '%' : null;

        $normalizedColSql = fn (string $col): string => "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$col}, ''), '.', ''), '-', ''), '(', ''), ')', ''), ' ', ''), '+', '')";

        $pets = [];
        if (Gate::allows('pets')) {
            $petModels = Pet::with('tutors')
                ->where(function ($query) use ($like, $digitsLike, $normalizedColSql) {
                    $query->where('name', 'like', $like)
                        ->orWhere('breed', 'like', $like)
                        ->orWhereHas('tutors', function ($tq) use ($like, $digitsLike, $normalizedColSql) {
                            $tq->where('name', 'like', $like)
                                ->orWhere('phone', 'like', $like)
                                ->orWhere('cpf', 'like', $like);
                            if ($digitsLike && strlen($digitsLike) >= 5) {
                                $tq->orWhereRaw($normalizedColSql('phone') . ' LIKE ?', [$digitsLike])
                                    ->orWhereRaw($normalizedColSql('cpf') . ' LIKE ?', [$digitsLike]);
                            }
                        });
                })
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->limit(6)
                ->get();

            $speciesLabels = config('species', []);
            foreach ($petModels as $pet) {
                $tutor = $pet->tutors->first();
                $sp = $speciesLabels[$pet->species] ?? ucfirst((string) ($pet->species ?? 'Pet'));
                $subtitleParts = array_filter([
                    $sp . ($pet->breed ? ' · ' . $pet->breed : ''),
                    $tutor?->name ? 'Tutor: ' . $tutor->name : null,
                    $tutor?->phone ?: null,
                ]);
                $pets[] = [
                    'id' => $pet->id,
                    'name' => $pet->name,
                    'subtitle' => implode(' · ', $subtitleParts),
                    'badge' => $pet->is_active ? null : 'Inativo',
                    'url' => route('pets.show', $pet),
                ];
            }
        }

        $tutors = [];
        if (Gate::allows('tutores')) {
            $tutorModels = Tutor::withCount('pets')
                ->where(function ($query) use ($like, $digitsLike, $normalizedColSql) {
                    $query->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('cpf', 'like', $like)
                        ->orWhere('email', 'like', $like);
                    if ($digitsLike && strlen($digitsLike) >= 5) {
                        $query->orWhereRaw($normalizedColSql('phone') . ' LIKE ?', [$digitsLike])
                            ->orWhereRaw($normalizedColSql('cpf') . ' LIKE ?', [$digitsLike]);
                    }
                })
                ->orderBy('name')
                ->limit(6)
                ->get();

            foreach ($tutorModels as $tutor) {
                $subtitleParts = array_filter([
                    $tutor->phone ?: null,
                    $tutor->cpf ? 'CPF: ' . $tutor->cpf : null,
                    $tutor->city ?: null,
                ]);
                $tutors[] = [
                    'id' => $tutor->id,
                    'name' => $tutor->name,
                    'subtitle' => implode(' · ', $subtitleParts) ?: 'Sem telefone cadastrado',
                    'badge' => $tutor->pets_count . ' ' . ($tutor->pets_count === 1 ? 'pet' : 'pets'),
                    'url' => route('tutors.show', $tutor),
                ];
            }
        }

        return response()->json([
            'pets' => $pets,
            'tutors' => $tutors,
        ]);
    }
}

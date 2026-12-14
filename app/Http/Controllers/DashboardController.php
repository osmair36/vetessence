<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Hospitalization;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Product;
use App\Models\VaccinationReminder;
use App\Models\ParasiteControl;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Support\Facades\DB;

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
}

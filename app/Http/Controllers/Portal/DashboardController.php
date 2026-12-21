<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\OnlineOrder;
use App\Models\PetExamResult;
use App\Models\PortalCartItem;
use App\Models\TutorNotification;
use App\Models\Vaccination;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $tutor = Auth::guard('tutor')->user();

        $pets = $tutor->pets()
            ->with('latestWeightRecord')
            ->orderBy('pets.name')
            ->get();

        $activePets = $pets->filter(fn ($p) => ($p->is_active ?? true) !== false)->values();
        $petIds = $pets->pluck('id');
        $petsCount = $activePets->count();

        $today = today();
        $todayStr = $today->toDateString();

        $upcomingAppointments = 0;
        $upcomingAppointmentsList = collect();
        if ($petIds->isNotEmpty()) {
            $upcomingAppointmentsQuery = Appointment::with(['pet', 'vet', 'branch'])
                ->whereIn('pet_id', $petIds)
                ->whereNotIn('status', ['cancelled', 'no_show', 'completed'])
                ->where('date', '>=', $todayStr)
                ->orderBy('date')
                ->orderBy('time');

            $upcomingAppointments = (clone $upcomingAppointmentsQuery)->count();
            if ($upcomingAppointments > 0) {
                $upcomingAppointmentsList = $upcomingAppointmentsQuery->limit(5)->get();
            }
        }

        $pendingSummary = $tutor->invoices()
            ->whereIn('status', ['pending', 'overdue'])
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total), 0) as total_sum')
            ->first();
        $pendingInvoices = (int) ($pendingSummary?->cnt ?? 0);
        $pendingInvoicesTotal = (float) ($pendingSummary?->total_sum ?? 0);

        // Vacinas: atrasadas + próximas em 30 dias (filtradas no SQL para não carregar histórico inteiro)
        $overdueVaccinations = collect();
        $upcomingVaccinations = collect();
        if ($petIds->isNotEmpty()) {
            $cutoffExclusiveStr = $today->copy()->addDays(31)->toDateString();
            $vaccinationsWithDue = Vaccination::with('pet')
                ->whereIn('pet_id', $petIds)
                ->whereNotNull('next_date')
                ->where('next_date', '<', $cutoffExclusiveStr)
                ->orderBy('next_date')
                ->get();

            $overdueVaccinations = $vaccinationsWithDue
                ->filter(fn ($v) => $v->next_date && $v->next_date->lt($today))
                ->values();
            $upcomingVaccinations = $vaccinationsWithDue
                ->filter(fn ($v) => $v->next_date && $v->next_date->gte($today))
                ->values();
        }

        $overdueVaccinationsCount = $overdueVaccinations->count();
        $upcomingVaccinationsCount = $upcomingVaccinations->count();
        $attentionVaccinations = $overdueVaccinations->merge($upcomingVaccinations)->take(5);

        // Exames liberados recentes
        $recentSharedExams = collect();
        $sharedExamsCount = 0;
        if ($petIds->isNotEmpty() && SchemaCache::hasTable('pet_exam_results')) {
            $examQuery = PetExamResult::withoutBranch()
                ->with(['pet'])
                ->withCount('attachments')
                ->whereIn('pet_id', $petIds)
                ->where('shared_with_tutor', true)
                ->orderByDesc('result_date')
                ->orderByDesc('exam_date')
                ->orderByDesc('id');

            $sharedExamsCount = (clone $examQuery)->count();
            if ($sharedExamsCount > 0) {
                $recentSharedExams = $examQuery->limit(4)->get();
            }
        }

        // Pedidos online ativos e recentes
        $recentOrders = collect();
        $activeOrdersCount = 0;
        if (SchemaCache::hasTable('online_orders')) {
            $activeStatuses = [
                OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW,
                OnlineOrder::STATUS_AWAITING_PAYMENT,
                OnlineOrder::STATUS_PAID,
                OnlineOrder::STATUS_IN_SERVICE,
                OnlineOrder::STATUS_PREPARING,
                OnlineOrder::STATUS_READY_FOR_PICKUP,
                OnlineOrder::STATUS_OUT_FOR_DELIVERY,
            ];

            $activeOrdersCount = OnlineOrder::where('tutor_id', $tutor->id)
                ->whereIn('status', $activeStatuses)
                ->count();

            $recentOrders = OnlineOrder::withCount('items')
                ->where('tutor_id', $tutor->id)
                ->latest('id')
                ->limit(4)
                ->get();
        }

        // Notificações recentes
        $recentNotifications = collect();
        $unreadNotificationsCount = 0;
        if (SchemaCache::hasTable('tutor_notifications')) {
            $unreadNotificationsCount = TutorNotification::where('tutor_id', $tutor->id)
                ->whereNull('read_at')
                ->count();

            $recentNotifications = TutorNotification::where('tutor_id', $tutor->id)
                ->latest('id')
                ->limit(4)
                ->get();
        }

        // Itens no carrinho
        $cartItemsCount = SchemaCache::hasTable('portal_cart_items')
            ? (int) PortalCartItem::where('tutor_id', $tutor->id)->sum('quantity')
            : 0;

        return view('portal.dashboard.index', compact(
            'tutor',
            'activePets',
            'petsCount',
            'upcomingAppointments',
            'upcomingAppointmentsList',
            'pendingInvoices',
            'pendingInvoicesTotal',
            'overdueVaccinationsCount',
            'upcomingVaccinations',
            'upcomingVaccinationsCount',
            'attentionVaccinations',
            'recentSharedExams',
            'sharedExamsCount',
            'recentOrders',
            'activeOrdersCount',
            'recentNotifications',
            'unreadNotificationsCount',
            'cartItemsCount'
        ));
    }
}

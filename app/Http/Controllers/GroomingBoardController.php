<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\User;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;

class GroomingBoardController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:atendimentos');
    }

    public function index(Request $request)
    {
        $date = $request->date ?? today()->toDateString();

        $statuses = [
            'scheduled'  => ['label' => 'Agendado',    'color' => 'blue'],
            'checked_in' => ['label' => 'Chegou',      'color' => 'indigo'],
            'in_progress'=> ['label' => 'Em Atend.',   'color' => 'yellow'],
            'completed'  => ['label' => 'Pronto',      'color' => 'green'],
            'delivered'  => ['label' => 'Entregue',    'color' => 'teal'],
            'cancelled'  => ['label' => 'Cancelado',   'color' => 'red'],
        ];

        $relations = ['pet.tutors', 'groomer', 'vet', 'reminders' => fn ($q) => $q->with('sentByUser')->orderByDesc('id')->limit(10)];
        if (\Illuminate\Support\Facades\Schema::hasColumn('appointments', 'pet_shop_subscription_id')) {
            $relations[] = 'petShopSubscription.package';
        }

        $appointments = Appointment::with($relations)
            ->where('type', 'grooming')
            ->whereDate('date', $date)
            ->orderBy('time')
            ->get()
            ->groupBy('status');

        $groomers = User::where('is_active', true)
            ->whereHas('role', fn($q) => $q->whereIn('slug', ['veterinario', 'tecnico', 'recepcionista', 'super-admin']))
            ->orderBy('name')
            ->get();

        return view('grooming-board.index', compact('appointments', 'statuses', 'date', 'groomers'));
    }

    public function updateStatus(Request $request, Appointment $appointment)
    {
        $request->validate([
            'status' => 'required|in:scheduled,checked_in,in_progress,completed,delivered,cancelled',
        ]);

        $newStatus = $request->status;
        $appointment->update(['status' => $newStatus]);

        // Consumo automático e idempotente de sessão de pacote ao concluir/entregar
        if (
            in_array($newStatus, ['completed', 'delivered'], true)
            && \Illuminate\Support\Facades\Schema::hasColumn('appointments', 'pet_shop_subscription_id')
            && $appointment->pet_shop_subscription_id
        ) {
            $alreadyConsumed = \App\Models\PetShopConsumption::where('appointment_id', $appointment->id)->exists();
            if (!$alreadyConsumed) {
                $subscription = \App\Models\PetShopSubscription::with('package')->find($appointment->pet_shop_subscription_id);
                if ($subscription && $subscription->status === 'active' && $subscription->remaining_uses > 0) {
                    $normServices = $subscription->package?->normalized_services ?? [];
                    $serviceId = $appointment->services()->value('service_id')
                        ?? ($normServices[0]['service_id'] ?? null);

                    if ($serviceId) {
                        $savingsPerUse = $subscription->total_uses > 0
                            ? max(0, ((float) ($subscription->package->original_price ?? 0) - (float) ($subscription->package->total_price ?? 0)) / $subscription->total_uses)
                            : 0;

                        \Illuminate\Support\Facades\DB::transaction(function () use ($subscription, $appointment, $serviceId, $savingsPerUse) {
                            \App\Models\PetShopConsumption::create([
                                'subscription_id' => $subscription->id,
                                'appointment_id' => $appointment->id,
                                'service_id' => $serviceId,
                                'service_date' => $appointment->date?->format('Y-m-d') ?? today()->toDateString(),
                                'used_by' => auth()->id(),
                                'savings_amount' => round($savingsPerUse, 2),
                            ]);
                            $subscription->decrement('remaining_uses');
                            if ($savingsPerUse > 0) {
                                $subscription->increment('total_savings', round($savingsPerUse, 2));
                            }
                            if ($subscription->fresh()->remaining_uses <= 0) {
                                $subscription->update(['status' => 'completed']);
                            }
                        });
                    }
                }
            }
        }

        \Illuminate\Support\Facades\Cache::forget(\App\Services\Vaccination\VaccinationNotificationCenterService::CACHE_STATS_KEY);
        \Illuminate\Support\Facades\Cache::forget('navbar_grooming_badge_' . now()->format('Y-m-d'));

        return response()->json(['success' => true]);
    }

    public function printDay(Request $request)
    {
        $date = $request->date ?? today()->toDateString();

        $appointmentsList = Appointment::with(['pet.tutors', 'groomer', 'vet', 'services.service'])
            ->where('type', 'grooming')
            ->whereDate('date', $date)
            ->orderBy('time')
            ->get();

        $appointments = $appointmentsList->groupBy('status');

        return view('grooming-board.print-sheet', [
            'date' => $date,
            'appointments' => $appointments,
            'appointmentsList' => $appointmentsList,
            'pdfUrl' => route('grooming-board.pdf', ['date' => $date]),
        ]);
    }

    public function pdfDay(Request $request)
    {
        $date = $request->date ?? today()->toDateString();

        $appointmentsList = Appointment::with(['pet.tutors', 'groomer', 'vet', 'services.service'])
            ->where('type', 'grooming')
            ->whereDate('date', $date)
            ->orderBy('time')
            ->get();

        $appointments = $appointmentsList->groupBy('status');
        $filename = 'agenda-banho-tosa-' . $date . '.pdf';

        return DocumentPdfService::download('grooming-board.print-sheet', [
            'date' => $date,
            'appointments' => $appointments,
            'appointmentsList' => $appointmentsList,
        ], $filename, 'landscape');
    }

    public function printOrder(Appointment $appointment)
    {
        $appointment->load(['pet.tutors', 'groomer', 'vet', 'services.service']);

        return view('grooming.order-print', [
            'appointment' => $appointment,
            'pdfUrl' => route('grooming.order.pdf', $appointment),
        ]);
    }

    public function pdfOrder(Appointment $appointment)
    {
        $appointment->load(['pet.tutors', 'groomer', 'vet', 'services.service']);
        $filename = 'ordem-servico-banho-tosa-' . $appointment->id . '.pdf';

        return DocumentPdfService::download('grooming.order-print', [
            'appointment' => $appointment,
        ], $filename);
    }
}

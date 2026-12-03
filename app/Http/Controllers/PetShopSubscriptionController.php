<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Models\Pet;
use App\Models\PetShopPackage;
use App\Models\PetShopSubscription;
use App\Models\Service;
use App\Models\User;
use App\Services\DocumentPdfService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PetShopSubscriptionController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:pet-shop-subscriptions.view')->only(['index', 'show']);
        $this->middleware('can:pet-shop-subscriptions.create')->only(['store']);
        $this->middleware('can:pet-shop-subscriptions.edit')->only(['cancel', 'scheduleSessions']);
    }

    public function index()
    {
        $subscriptions = PetShopSubscription::with(['pet.tutors', 'package', 'branch'])
            ->orderBy('created_at', 'desc')->get();
        return view('pet-shop-subscriptions.index', compact('subscriptions'));
    }

    public function create()
    {
        $packages = PetShopPackage::active()->orderBy('name')->get();
        $pets = Pet::with('tutors')->orderBy('name')->get();
        return view('pet-shop-subscriptions.create', compact('packages', 'pets'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'package_id' => 'required|exists:pet_shop_packages,id',
            'branch_id' => 'required|exists:branches,id',
            'start_date' => 'required|date',
            'recurrence_rule' => 'nullable|in:weekly,biweekly,monthly',
            'auto_renew' => 'boolean',
        ]);

        $package = PetShopPackage::findOrFail($data['package_id']);

        $data['remaining_uses'] = $package->max_uses;
        $data['total_uses'] = $package->max_uses;
        $data['total_savings'] = 0;
        $data['status'] = 'active';
        $data['auto_renew'] = $request->boolean('auto_renew', false);
        $data['recurrence_rule'] = $data['recurrence_rule'] ?? ($package->default_frequency ?? null);

        if ($package->validity_days) {
            $data['end_date'] = Carbon::parse($data['start_date'])->addDays($package->validity_days);
        }

        $subscription = PetShopSubscription::create($data);

        return redirect()->route('pet-shop-subscriptions.show', $subscription)
            ->with('success', 'Assinatura criada! Você já pode agendar os horários de Banho e Tosa abaixo.');
    }

    public function show(PetShopSubscription $petShopSubscription)
    {
        $relations = ['pet.tutors', 'package', 'branch', 'consumptions.service', 'consumptions.user'];
        if (Schema::hasColumn('appointments', 'pet_shop_subscription_id')) {
            $relations[] = 'appointments.groomer';
        }
        $petShopSubscription->load($relations);

        $groomers = User::where('is_active', true)->orderBy('name')->get();
        $scheduledAppointments = Schema::hasColumn('appointments', 'pet_shop_subscription_id')
            ? $petShopSubscription->appointments
            : collect();

        return view('pet-shop-subscriptions.show', compact('petShopSubscription', 'groomers', 'scheduledAppointments'));
    }

    /**
     * Agenda 1 ou várias sessões de Banho & Tosa do pacote diretamente na Agenda existente (`appointments`).
     */
    public function scheduleSessions(Request $request, PetShopSubscription $petShopSubscription)
    {
        if ($petShopSubscription->status !== 'active' || $petShopSubscription->remaining_uses <= 0) {
            return back()->with('error', 'Esta assinatura não está ativa ou não possui sessões restantes.');
        }

        $validated = $request->validate([
            'start_date' => 'required|date|after_or_equal:today',
            'time' => 'required|date_format:H:i',
            'sessions_count' => 'required|integer|min:1|max:' . max(1, (int) $petShopSubscription->remaining_uses),
            'frequency' => 'required|in:single,weekly,biweekly,monthly,custom_days',
            'custom_days' => 'nullable|integer|min:1|max:180',
            'groomer_id' => 'nullable|exists:users,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $hasSubCol = Schema::hasColumn('appointments', 'pet_shop_subscription_id');
        $alreadyScheduledCount = $hasSubCol
            ? Appointment::where('pet_shop_subscription_id', $petShopSubscription->id)
                ->whereNotIn('status', ['cancelled'])
                ->count()
            : $petShopSubscription->consumptions()->count();

        $maxToSchedule = max(0, (int) $petShopSubscription->total_uses - $alreadyScheduledCount);
        $requestedCount = min((int) $validated['sessions_count'], max(1, $maxToSchedule));

        if ($maxToSchedule <= 0) {
            return back()->with('warning', 'Todas as sessões deste pacote já estão agendadas ou consumidas.');
        }

        $fallbackVetId = User::where('is_active', true)->value('id') ?? auth()->id();
        $packageServices = $petShopSubscription->package?->normalized_services ?? [];
        $cursor = Carbon::parse($validated['start_date'])->startOfDay();
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (
            $petShopSubscription,
            $validated,
            $requestedCount,
            $alreadyScheduledCount,
            $hasSubCol,
            $fallbackVetId,
            $packageServices,
            &$cursor,
            &$created,
            &$skipped
        ) {
            for ($i = 0; $i < $requestedCount; $i++) {
                if ($i > 0) {
                    $cursor = match ($validated['frequency']) {
                        'biweekly' => $cursor->copy()->addWeeks(2),
                        'monthly' => $cursor->copy()->addMonthNoOverflow(),
                        'custom_days' => $cursor->copy()->addDays(max(1, (int) ($validated['custom_days'] ?? 7))),
                        default => $cursor->copy()->addWeek(),
                    };
                }

                $dateStr = $cursor->format('Y-m-d');

                // Deduplicação: não criar dois banhos no mesmo dia e horário para o mesmo pet
                $exists = Appointment::where('pet_id', $petShopSubscription->pet_id)
                    ->where('type', 'grooming')
                    ->whereDate('date', $dateStr)
                    ->where('time', $validated['time'])
                    ->where('status', '!=', 'cancelled')
                    ->exists();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                $sessionNum = $alreadyScheduledCount + $created + 1;
                $payload = [
                    'pet_id' => $petShopSubscription->pet_id,
                    'vet_id' => $fallbackVetId,
                    'groomer_id' => $validated['groomer_id'] ?? null,
                    'branch_id' => $petShopSubscription->branch_id,
                    'date' => $dateStr,
                    'time' => $validated['time'],
                    'type' => 'grooming',
                    'status' => 'scheduled',
                    'reason' => ($petShopSubscription->package?->name ?? 'Pacote Banho & Tosa') . " — Sessão {$sessionNum}/{$petShopSubscription->total_uses}",
                    'notes' => $validated['notes'] ?? null,
                    'created_by' => auth()->id(),
                    'is_recurring' => false,
                ];

                if ($hasSubCol) {
                    $payload['pet_shop_subscription_id'] = $petShopSubscription->id;
                    $payload['package_session_number'] = $sessionNum;
                }

                $apt = Appointment::create($payload);

                foreach ($packageServices as $svcEntry) {
                    $svc = Service::find($svcEntry['service_id']);
                    if ($svc) {
                        AppointmentService::create([
                            'appointment_id' => $apt->id,
                            'service_id' => $svc->id,
                            'price' => 0, // já incluso no pacote
                            'quantity' => 1,
                        ]);
                    }
                }

                $created++;
            }

            if (Schema::hasColumn('pet_shop_subscriptions', 'preferred_time')) {
                $petShopSubscription->update([
                    'preferred_weekday' => Carbon::parse($validated['start_date'])->dayOfWeek,
                    'preferred_time' => $validated['time'],
                    'groomer_id' => $validated['groomer_id'] ?? $petShopSubscription->groomer_id,
                ]);
            }
        });

        \Illuminate\Support\Facades\Cache::forget(\App\Services\Vaccination\VaccinationNotificationCenterService::CACHE_STATS_KEY);
        \Illuminate\Support\Facades\Cache::forget('navbar_grooming_badge_' . now()->format('Y-m-d'));

        $msg = "{$created} horário(s) de Banho e Tosa agendado(s) na Agenda! Os lembretes automáticos da Central WhatsApp já cobrem estes agendamentos.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} horário(s) já existente(s) foram ignorados para evitar duplicidade.)";
        }

        return redirect()->route('pet-shop-subscriptions.show', $petShopSubscription)->with('success', $msg);
    }

    public function cancel(PetShopSubscription $petShopSubscription)
    {
        $petShopSubscription->update(['status' => 'cancelled']);

        return redirect()->route('pet-shop-subscriptions.index')
            ->with('success', 'Assinatura cancelada.');
    }

    public function print(PetShopSubscription $petShopSubscription)
    {
        $petShopSubscription->load(['pet.tutors', 'package', 'branch', 'consumptions.service', 'consumptions.user']);

        return view('pet-shop-subscriptions.print', [
            'petShopSubscription' => $petShopSubscription,
            'pdfUrl' => route('pet-shop-subscriptions.pdf', $petShopSubscription),
        ]);
    }

    public function pdf(PetShopSubscription $petShopSubscription)
    {
        $petShopSubscription->load(['pet.tutors', 'package', 'branch', 'consumptions.service', 'consumptions.user']);

        $filename = 'pacote-' . ($petShopSubscription->pet->name ?? 'pet') . '-' . $petShopSubscription->id . '.pdf';

        return DocumentPdfService::download('pet-shop-subscriptions.print', [
            'petShopSubscription' => $petShopSubscription,
        ], $filename);
    }
}

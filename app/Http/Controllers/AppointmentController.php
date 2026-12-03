<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Models\Branch;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Events\AppointmentCompleted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AppointmentController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:atendimentos');
    }

    public function index(Request $request)
    {
        $query = Appointment::with(['pet', 'vet']);

        if ($request->date) {
            $query->whereDate('date', $request->date);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->vet_id) {
            $query->where('vet_id', $request->vet_id);
        }

        if ($request->branch_id) {
            $query->where('branch_id', $request->branch_id);
        } else {
            $query->withoutGlobalScope(\App\Scopes\BranchScope::class);
        }

        $appointments = $query->orderBy('date', 'desc')->orderBy('time', 'desc')->paginate(20);

        $veterinarians = $this->getVeterinarians();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();

        return view('appointments.index', compact('appointments', 'veterinarians', 'branches'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $groomers = $this->getGroomers();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $selectedType = $request->query('type');
        $selectedPetId = $request->query('pet_id');
        $selectedPet = $selectedPetId ? Pet::with('tutors')->find($selectedPetId) : null;
        $returnTo = $request->query('return_to');
        $activeSubscriptions = \App\Models\PetShopSubscription::with('package')
            ->where('status', 'active')
            ->where('remaining_uses', '>', 0)
            ->get()
            ->groupBy('pet_id');

        return view('appointments.create', compact(
            'pets',
            'veterinarians',
            'groomers',
            'services',
            'branches',
            'selectedType',
            'selectedPetId',
            'selectedPet',
            'returnTo',
            'activeSubscriptions'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'nullable|exists:users,id',
            'groomer_id' => 'nullable|exists:users,id',
            'pet_shop_subscription_id' => 'nullable|exists:pet_shop_subscriptions,id',
            'date' => 'required|date|after_or_equal:today',
            'time' => 'required',
            'type' => 'required|in:consulta,retorno,emergencia,cirurgia,vacina,exame,grooming',
            'reason' => 'nullable|string',
            'services' => 'nullable|array',
            'services.*' => 'exists:services,id',
            'is_recurring' => 'nullable|boolean',
            'recurrence_rule' => 'nullable|string|max:100',
            'recurrence_end_date' => 'nullable|date|after:date',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        // Anti-duplicação para Banho e Tosa no mesmo dia e horário para o mesmo animal
        if ($validated['type'] === 'grooming') {
            $duplicate = Appointment::where('pet_id', $validated['pet_id'])
                ->where('type', 'grooming')
                ->whereDate('date', $validated['date'])
                ->where('time', $validated['time'])
                ->where('status', '!=', 'cancelled')
                ->exists();
            if ($duplicate) {
                return back()->with('error', 'Este animal já possui um agendamento de Banho e Tosa neste mesmo dia e horário.')->withInput();
            }
        }

        DB::beginTransaction();
        try {
            $vetId = $validated['vet_id'] ?? null;
            if ($vetId === null && $validated['type'] === 'grooming') {
                $vetId = $validated['groomer_id'] ?? auth()->id();
            }

            $payload = [
                'pet_id' => $validated['pet_id'],
                'vet_id' => $vetId,
                'groomer_id' => $validated['groomer_id'] ?? null,
                'branch_id' => $validated['branch_id'] ?? auth()->user()?->branch_id,
                'date' => $validated['date'],
                'time' => $validated['time'],
                'type' => $validated['type'],
                'reason' => $validated['reason'] ?? null,
                'status' => 'scheduled',
                'created_by' => auth()->id(),
                'is_recurring' => $validated['is_recurring'] ?? false,
                'recurrence_rule' => $validated['recurrence_rule'] ?? null,
                'recurrence_end_date' => $validated['recurrence_end_date'] ?? null,
            ];

            if (\Illuminate\Support\Facades\Schema::hasColumn('appointments', 'pet_shop_subscription_id') && !empty($validated['pet_shop_subscription_id'])) {
                $sub = \App\Models\PetShopSubscription::find($validated['pet_shop_subscription_id']);
                if ($sub && (int) $sub->pet_id === (int) $validated['pet_id'] && $sub->status === 'active') {
                    $usedOrScheduled = Appointment::where('pet_shop_subscription_id', $sub->id)
                        ->where('status', '!=', 'cancelled')
                        ->count();
                    $payload['pet_shop_subscription_id'] = $sub->id;
                    $payload['package_session_number'] = $usedOrScheduled + 1;
                }
            }

            $appointment = Appointment::create($payload);

            if (!empty($validated['services'])) {
                foreach ($validated['services'] as $serviceId) {
                    $service = Service::find($serviceId);
                    AppointmentService::create([
                        'appointment_id' => $appointment->id,
                        'service_id' => $serviceId,
                        'price' => !empty($payload['pet_shop_subscription_id']) ? 0 : $service->price,
                        'quantity' => 1,
                    ]);
                }
            }

            DB::commit();

            if ($validated['type'] === 'grooming' && $request->input('return_to') === 'grooming') {
                return redirect()->route('grooming-board.index', ['date' => $validated['date']])
                    ->with('success', 'Banho e Tosa agendado com sucesso!');
            }

            $targetUrl = safe_return_to($request->input('return_to'), route('appointments.index'), $appointment->pet_id);
            return redirect()->to($targetUrl)->with('success', 'Agendamento registrado com sucesso!');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Erro ao registrar agendamento.')->withInput();
        }
    }

    public function show(Appointment $appointment)
    {
        $appointment->load(['pet.tutors', 'vet', 'services.service']);
        return view('appointments.show', compact('appointment'));
    }

    public function edit(Appointment $appointment)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $groomers = $this->getGroomers();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $appointment->load('services');

        return view('appointments.edit', compact('appointment', 'pets', 'veterinarians', 'groomers', 'services'));
    }

    public function update(Request $request, Appointment $appointment)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'nullable|exists:users,id',
            'groomer_id' => 'nullable|exists:users,id',
            'date' => 'required|date',
            'time' => 'required',
            'type' => 'required|in:consulta,retorno,emergencia,cirurgia,vacina,exame,grooming',
            'status' => 'required|in:scheduled,confirmed,in_progress,completed,cancelled,no_show',
            'reason' => 'nullable|string',
        ]);

        $wasCompleted = $request->status === 'completed' && $appointment->status !== 'completed';
        $appointment->update($validated);

        if ($wasCompleted) {
            event(new AppointmentCompleted($appointment));
        }

        return redirect()->route('appointments.index')->with('success', 'Consulta atualizada com sucesso!');
    }


    public function destroy(Appointment $appointment)
    {
        if (in_array($appointment->status, ['in_progress', 'completed'])) {
            return back()->with('error', 'Não é possível excluir consulta em andamento ou concluída.');
        }

        $appointment->delete();

        return redirect()->route('appointments.index')->with('success', 'Consulta excluída com sucesso!');
    }

    public function flowData()
    {
        $appointments = Appointment::with(['pet.tutors', 'vet'])
            ->whereDate('date', today())
            ->orderBy('time')
            ->get()
            ->groupBy('status');

        return response()->json($appointments);
    }

    public function flowBoard()
    {
        $statuses = ['scheduled', 'checked_in', 'waiting', 'in_progress', 'completed', 'cancelled', 'no_show'];
        $appointments = Appointment::with(['pet', 'vet'])
            ->whereDate('date', today())
            ->orderBy('time')
            ->get()
            ->groupBy('status');

        return view('appointments.flow-board', compact('appointments', 'statuses'));
    }

    public function updateStatus(Request $request, Appointment $appointment)
    {
        $request->validate([
            'status' => 'required|in:scheduled,checked_in,waiting,in_progress,completed,cancelled,no_show',
        ]);

        $wasCompleted = $request->status === 'completed' && $appointment->status !== 'completed';
        $appointment->update(['status' => $request->status]);

        if ($wasCompleted) {
            event(new AppointmentCompleted($appointment));
        }

        return response()->json(['success' => true]);
    }

    public function reschedule(Request $request, Appointment $appointment)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'time' => 'required',
        ]);

        $appointment->update($validated);

        return response()->json(['success' => true]);
    }

    protected function getVeterinarians()
    {
        return User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();
    }

    protected function getGroomers()
    {
        return User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->whereIn('slug', ['veterinario', 'tecnico', 'recepcionista', 'super-admin'])))
            ->orderBy('name')
            ->get();
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicResource;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use App\Services\Scheduling\AppointmentBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentBookingService $bookingService
    ) {
        $this->middleware('can:atendimentos');
    }

    public function index(Request $request)
    {
        $query = Appointment::with([
            'pet.tutors',
            'vet',
            'groomer',
            'resource',
            'branch',
            'reminders' => fn ($q) => $q->with('sentByUser')->orderByDesc('id')->limit(10),
        ]);

        if ($request->date) {
            $query->whereDate('date', $request->date);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->vet_id) {
            $vid = (int) $request->vet_id;
            $query->where(fn ($q) => $q->where('vet_id', $vid)->orWhere('groomer_id', $vid));
        }

        if ($request->resource_id) {
            $query->where('resource_id', (int) $request->resource_id);
        }

        if ($request->type) {
            $query->where('type', $request->type);
        }

        if ($request->branch_id) {
            $query->where('branch_id', $request->branch_id);
        } else {
            $query->withoutGlobalScope(\App\Scopes\BranchScope::class);
        }

        $appointments = $query->orderBy('date', 'desc')->orderBy('time', 'desc')->paginate(20)->withQueryString();

        $veterinarians = $this->getVeterinarians();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $resources = ClinicResource::active()->orderBy('name')->get();
        $viewMode = $request->query('view') === 'table' ? 'table' : 'calendar';

        return view('appointments.index', compact('appointments', 'veterinarians', 'branches', 'resources', 'viewMode'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $groomers = $this->getGroomers();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $resources = ClinicResource::active()->orderBy('name')->get();
        $selectedType = $request->query('type');
        $selectedPetId = $request->query('pet_id');
        $selectedDate = $request->query('date');
        $selectedTime = $request->query('time');
        $selectedVetId = $request->query('vet_id');
        $selectedResourceId = $request->query('resource_id');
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
            'resources',
            'selectedType',
            'selectedPetId',
            'selectedDate',
            'selectedTime',
            'selectedVetId',
            'selectedResourceId',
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
            'resource_id' => 'nullable|exists:clinic_resources,id',
            'pet_shop_subscription_id' => 'nullable|exists:pet_shop_subscriptions,id',
            'date' => 'required|date|after_or_equal:today',
            'time' => 'required',
            'duration' => 'nullable|integer|min:15|max:480',
            'type' => 'required|in:consulta,retorno,emergencia,cirurgia,vacina,exame,grooming',
            'reason' => 'nullable|string',
            'services' => 'nullable|array',
            'services.*' => 'exists:services,id',
            'is_recurring' => 'nullable|boolean',
            'recurrence_rule' => 'nullable|string|max:100',
            'recurrence_end_date' => 'nullable|date|after:date',
            'branch_id' => 'nullable|exists:branches,id',
            'is_fit_in' => 'nullable|boolean',
            'fit_in_reason' => 'nullable|string|max:255',
        ]);

        if (!empty($validated['is_fit_in']) && !Gate::allows('schedule.fit-in')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sem permissão para realizar encaixe.'], 403);
            }
            return back()->with('error', 'Sem permissão para realizar encaixe na agenda.')->withInput();
        }

        try {
            $appointment = $this->bookingService->book($validated, auth()->user());
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }
            $firstErr = collect($e->errors())->flatten()->first() ?: 'Conflito de horário/recurso ao agendar.';
            return back()->withErrors($e->errors())->with('error', $firstErr)->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'appointment' => $appointment], 201);
        }

        if ($validated['type'] === 'grooming' && $request->input('return_to') === 'grooming') {
            return redirect()->route('grooming-board.index', ['date' => $validated['date']])
                ->with('success', 'Banho e Tosa agendado com sucesso!');
        }

        $targetUrl = safe_return_to($request->input('return_to'), route('appointments.index'), $appointment->pet_id);
        return redirect()->to($targetUrl)->with('success', 'Agendamento registrado com sucesso!');
    }

    public function show(Appointment $appointment)
    {
        $appointment->load([
            'pet.tutors',
            'vet',
            'groomer',
            'resource',
            'services.service',
            'reminders' => fn ($q) => $q->with('sentByUser')->orderByDesc('id'),
        ]);
        return view('appointments.show', compact('appointment'));
    }

    public function edit(Appointment $appointment)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $groomers = $this->getGroomers();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $resources = ClinicResource::active()->orderBy('name')->get();
        $appointment->load('services');

        return view('appointments.edit', compact('appointment', 'pets', 'veterinarians', 'groomers', 'services', 'resources'));
    }

    public function update(Request $request, Appointment $appointment)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'nullable|exists:users,id',
            'groomer_id' => 'nullable|exists:users,id',
            'resource_id' => 'nullable|exists:clinic_resources,id',
            'date' => 'required|date',
            'time' => 'required',
            'duration' => 'nullable|integer|min:15|max:480',
            'type' => 'required|in:consulta,retorno,emergencia,cirurgia,vacina,exame,grooming',
            'status' => 'required|in:scheduled,confirmed,checked_in,waiting,in_progress,completed,cancelled,no_show',
            'reason' => 'nullable|string',
        ]);

        try {
            $this->bookingService->reschedule($appointment, $validated);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }
            $firstErr = collect($e->errors())->flatten()->first() ?: 'Conflito ao atualizar agendamento.';
            return back()->withErrors($e->errors())->with('error', $firstErr)->withInput();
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
        $appointments = Appointment::with(['pet.tutors', 'vet', 'resource'])
            ->whereDate('date', today())
            ->orderBy('time')
            ->get()
            ->groupBy('status');

        return response()->json($appointments);
    }

    public function flowBoard(Request $request)
    {
        $date = $request->query('date', today()->toDateString());
        $statuses = ['scheduled', 'confirmed', 'checked_in', 'waiting', 'in_progress', 'completed', 'cancelled', 'no_show'];
        $appointments = Appointment::with(['pet.tutors', 'vet', 'groomer', 'resource'])
            ->whereDate('date', $date)
            ->orderBy('time')
            ->get()
            ->groupBy('status');

        return view('appointments.flow-board', compact('appointments', 'statuses', 'date'));
    }

    public function updateStatus(Request $request, Appointment $appointment)
    {
        $validated = $request->validate([
            'status' => 'required|in:scheduled,confirmed,checked_in,waiting,in_progress,completed,cancelled,no_show',
            'reason' => 'nullable|string|max:255',
        ]);

        $updated = $this->bookingService->updateStatus($appointment, $validated['status'], $validated['reason'] ?? null);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'appointment' => $updated]);
        }

        return back()->with('success', "Status atualizado para {$updated->status_label}.");
    }

    public function reschedule(Request $request, Appointment $appointment)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'time' => 'required',
            'duration' => 'nullable|integer|min:15|max:480',
            'vet_id' => 'nullable|exists:users,id',
            'resource_id' => 'nullable|exists:clinic_resources,id',
        ]);

        $updated = $this->bookingService->reschedule($appointment, $validated);

        return response()->json(['success' => true, 'appointment' => $updated]);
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

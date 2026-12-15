<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\User;
use App\Services\Portal\PortalAppointmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AppointmentController extends Controller
{
    public function __construct(
        protected PortalAppointmentService $appointments
    ) {}

    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $pets = $tutor->pets()->orderBy('pets.name')->get();
        $petIds = $pets->pluck('id');
        $selectedPetId = $request->filled('pet_id') ? (int) $request->input('pet_id') : null;

        if ($selectedPetId !== null) {
            $petIds = $petIds->filter(fn ($id) => (int) $id === $selectedPetId)->values();
        }

        $upcoming = Appointment::withoutGlobalScopes()
            ->with(['pet', 'vet', 'branch'])
            ->whereIn('pet_id', $petIds)
            ->where('date', '>=', today())
            ->whereNotIn('status', ['cancelled', 'completed', 'no_show'])
            ->orderBy('date')
            ->orderBy('time')
            ->get();

        $past = Appointment::withoutGlobalScopes()
            ->with(['pet', 'vet', 'branch'])
            ->whereIn('pet_id', $petIds)
            ->where(function ($q) {
                $q->where('date', '<', today())
                    ->orWhereIn('status', ['cancelled', 'completed', 'no_show']);
            })
            ->orderByDesc('date')
            ->orderByDesc('time')
            ->take(30)
            ->get();

        return view('portal.appointments.index', compact('upcoming', 'past', 'pets', 'selectedPetId'));
    }

    public function show($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $appointment = Appointment::withoutGlobalScopes()
            ->with(['pet', 'vet', 'branch'])
            ->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $appointment), 404);

        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $minCancelHours = $this->appointments->minCancelHours();
        $maxAdvanceDate = today()->addDays($this->appointments->maxAdvanceDays())->toDateString();

        return view('portal.appointments.show', compact(
            'appointment',
            'branches',
            'minCancelHours',
            'maxAdvanceDate'
        ));
    }

    public function create()
    {
        $tutor = Auth::guard('tutor')->user();
        $pets = $tutor->pets()->where('pets.is_active', true)->orderBy('pets.name')->get();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();

        $vets = User::where('is_active', true)
            ->where(fn ($q) => $q->whereHas('role', fn ($rq) => $rq->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();

        $allowedTypes = (array) config('portal.appointments.allowed_types', ['consulta' => 'Consulta Veterinária']);
        $maxAdvanceDate = today()->addDays($this->appointments->maxAdvanceDays())->toDateString();
        $minLeadMinutes = $this->appointments->minLeadMinutes();

        return view('portal.appointments.create', compact(
            'pets',
            'vets',
            'branches',
            'allowedTypes',
            'maxAdvanceDate',
            'minLeadMinutes'
        ));
    }

    public function store(Request $request)
    {
        $allowedTypes = implode(',', array_keys((array) config('portal.appointments.allowed_types', ['consulta' => 'Consulta'])));

        $validated = $request->validate([
            'pet_id' => ['required', 'integer', 'exists:pets,id'],
            'vet_id' => ['required', 'integer', 'exists:users,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'type' => ['nullable', 'string', 'in:' . $allowedTypes],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'pet_id.required' => 'Selecione o pet para o agendamento.',
            'vet_id.required' => 'Selecione o profissional veterinário.',
            'branch_id.required' => 'Selecione a unidade de atendimento.',
            'date.date_format' => 'Informe uma data válida no formato AAAA-MM-DD.',
            'time.date_format' => 'Selecione um horário válido.',
        ]);

        $tutor = Auth::guard('tutor')->user();
        $appointment = $this->appointments->book($tutor, $validated, $request->ip());

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'appointment_id' => $appointment->id,
                'redirect' => route('portal.appointments.show', $appointment->id),
                'message' => 'Agendamento realizado com sucesso!',
            ], 201);
        }

        return redirect()
            ->route('portal.appointments.show', $appointment->id)
            ->with('status', 'Agendamento realizado com sucesso!');
    }

    public function confirm(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $appointment = Appointment::withoutGlobalScopes()->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('confirm', $appointment), 404);

        $this->appointments->confirm($tutor, $appointment, $request->ip());

        return redirect()
            ->route('portal.appointments.show', $appointment->id)
            ->with('status', 'Presença confirmada com sucesso! Aguardamos vocês.');
    }

    public function reschedule(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $appointment = Appointment::withoutGlobalScopes()->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('reschedule', $appointment), 404);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'vet_id' => ['nullable', 'integer', 'exists:users,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
        ], [
            'date.required' => 'Informe a nova data.',
            'date.date_format' => 'Informe uma data válida.',
            'time.required' => 'Selecione o novo horário.',
        ]);

        $this->appointments->reschedule($tutor, $appointment, $validated, $request->ip());

        return redirect()
            ->route('portal.appointments.show', $appointment->id)
            ->with('status', 'Agendamento reagendado com sucesso!');
    }

    public function cancel(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $appointment = Appointment::withoutGlobalScopes()->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('cancel', $appointment), 404);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'reason.required' => 'Informe o motivo do cancelamento.',
            'reason.min' => 'Informe um motivo breve com pelo menos 3 caracteres.',
        ]);

        $this->appointments->cancel($tutor, $appointment, $validated['reason'], $request->ip());

        return redirect()
            ->route('portal.appointments.show', $appointment->id)
            ->with('status', 'Agendamento cancelado com sucesso.');
    }
}

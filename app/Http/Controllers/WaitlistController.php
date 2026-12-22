<?php

namespace App\Http\Controllers;

use App\Models\AppointmentWaitlist;
use App\Models\Branch;
use App\Models\ClinicResource;
use App\Models\Pet;
use App\Models\Tutor;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\Scheduling\ConsolidatedScheduleService;
use App\Services\Scheduling\WaitlistService;
use Illuminate\Http\Request;

class WaitlistController extends Controller
{
    public function __construct(
        private readonly WaitlistService $waitlistService,
        private readonly ConsolidatedScheduleService $scheduleService
    ) {
        $this->middleware('can:waitlist.view')->only(['index']);
        $this->middleware('can:waitlist.manage')->only(['store', 'notify', 'convert', 'cancel']);
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user);
        $statusFilter = $request->query('status', 'active');

        $query = AppointmentWaitlist::with(['branch:id,name', 'tutor:id,name,phone,whatsapp_opt_in', 'pet:id,name,species', 'preferredVet:id,name', 'preferredResource:id,name', 'convertedAppointment:id,date,time,status'])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)));

        if ($statusFilter === 'active') {
            $query->whereIn('status', [AppointmentWaitlist::STATUS_WAITING, AppointmentWaitlist::STATUS_NOTIFIED]);
        } elseif ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        $entries = $query
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 ELSE 4 END")
            ->orderBy('desired_date')
            ->orderBy('created_at')
            ->paginate(25)
            ->withQueryString();

        $pets = Pet::with('tutors:id,name')->where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name', 'species']);
        $tutors = Tutor::orderBy('name')->limit(300)->get(['id', 'name', 'phone']);
        $vets = User::where('is_active', true)
            ->where(fn ($q) => $q->where('is_veterinarian', true)->orWhereHas('role', fn ($r) => $r->where('slug', 'veterinario')))
            ->orderBy('name')
            ->get(['id', 'name']);
        $resources = ClinicResource::active()
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('name')
            ->get(['id', 'name']);
        $branches = Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $suggestedSlots = $this->scheduleService->findAlternativeSlots(today()->toDateString(), $branchId);

        return view('scheduling.waitlist', compact(
            'entries',
            'statusFilter',
            'pets',
            'tutors',
            'vets',
            'resources',
            'branches',
            'suggestedSlots'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'tutor_id' => 'nullable|exists:tutors,id',
            'branch_id' => 'nullable|exists:branches,id',
            'preferred_vet_id' => 'nullable|exists:users,id',
            'preferred_resource_id' => 'nullable|exists:clinic_resources,id',
            'appointment_type' => 'required|in:consulta,retorno,emergencia,cirurgia,vacina,exame,grooming',
            'desired_date' => 'nullable|date',
            'desired_period' => 'required|in:any,morning,afternoon,evening',
            'priority' => 'required|in:urgent,high,normal,low',
            'reason' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        $scope = $this->resolveBranchScope(auth()->user());
        if ($scope !== null) {
            $validated['branch_id'] = $scope;
        }

        $entry = $this->waitlistService->addEntry($validated, auth()->user());

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'entry' => $entry], 201);
        }

        return redirect()->route('waitlist.index')->with('success', 'Paciente adicionado à lista de espera.');
    }

    public function notify(Request $request, AppointmentWaitlist $waitlist)
    {
        $this->assertBranchAccess($waitlist);
        $validated = $request->validate([
            'message' => 'nullable|string|max:400',
        ]);

        $result = $this->waitlistService->notifyAvailability($waitlist, auth()->user(), $validated['message'] ?? null);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'channel' => $result['channel'], 'entry' => $result['entry']]);
        }

        return back()->with('success', "Disponibilidade registrada e notificada ({$result['channel']}).");
    }

    public function convert(Request $request, AppointmentWaitlist $waitlist)
    {
        $this->assertBranchAccess($waitlist);

        $validated = $request->validate([
            'date' => 'required|date',
            'time' => 'required',
            'duration' => 'nullable|integer|min:15|max:480',
            'vet_id' => 'nullable|exists:users,id',
            'resource_id' => 'nullable|exists:clinic_resources,id',
            'type' => 'nullable|in:consulta,retorno,emergencia,cirurgia,vacina,exame,grooming',
        ]);

        $appointment = $this->waitlistService->convertToAppointment($waitlist, $validated, auth()->user());

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'appointment' => $appointment, 'waitlist_status' => $waitlist->fresh()->status], 201);
        }

        return redirect()->route('waitlist.index')
            ->with('success', "Agendamento #{$appointment->id} efetivado e item removido da fila de espera.");
    }

    public function cancel(Request $request, AppointmentWaitlist $waitlist)
    {
        $this->assertBranchAccess($waitlist);
        $updated = $this->waitlistService->cancelEntry($waitlist);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $updated->status]);
        }

        return back()->with('success', 'Item removido/cancelado da lista de espera.');
    }

    private function resolveBranchScope($user): ?int
    {
        if ($user && !$user->isSuperAdmin() && !$user->hasRole('admin') && $user->branch_id) {
            return (int) $user->branch_id;
        }
        $ctx = BranchContext::get();

        return $ctx !== null ? (int) $ctx : null;
    }

    private function assertBranchAccess(AppointmentWaitlist $entry): void
    {
        $scope = $this->resolveBranchScope(auth()->user());
        if ($scope !== null && $entry->branch_id !== null && (int) $entry->branch_id !== $scope) {
            abort(403, 'Item da lista de espera pertence a outra unidade.');
        }
    }
}

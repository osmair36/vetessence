<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ClinicResource;
use App\Models\Pet;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\Scheduling\ConsolidatedScheduleService;
use Illuminate\Http\Request;

class ConsolidatedScheduleController extends Controller
{
    public function __construct(
        private readonly ConsolidatedScheduleService $scheduleService
    ) {
        $this->middleware('can:schedule.consolidated.view');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $date = (string) $request->query('date', today()->toDateString());
        $branchId = $this->resolveBranchFilter($request, $user);

        $filters = [
            'branch_id' => $branchId,
            'professional_id' => $request->query('professional_id'),
            'resource_id' => $request->query('resource_id'),
            'role_group' => $request->query('role_group', 'all'),
            'specialty' => $request->query('specialty', ''),
            'type' => $request->query('type', ''),
            'status' => $request->query('status', ''),
            'search' => $request->query('search', ''),
        ];

        $board = $this->scheduleService->buildDayBoard($date, $filters);

        $branches = Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $professionals = User::where('is_active', true)
            ->where(fn ($q) => $q->where('is_veterinarian', true)->orWhereHas('role', fn ($r) => $r->whereIn('slug', ['veterinario', 'tecnico', 'recepcionista'])))
            ->orderBy('name')
            ->get(['id', 'name', 'specialties']);
        $resources = ClinicResource::active()
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('name')
            ->get(['id', 'name', 'type']);
        $specialties = $this->scheduleService->listAllSpecialties();
        $pets = Pet::where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name', 'species']);

        if ($request->expectsJson()) {
            return response()->json([
                'date' => $board['date'],
                'metrics' => $board['metrics'],
                'professionals_count' => $board['professional_lanes']->count(),
                'resources_count' => $board['resource_lanes']->count(),
                'appointments_count' => $board['appointments']->count(),
            ]);
        }

        return view('scheduling.consolidated', compact(
            'board',
            'filters',
            'date',
            'branches',
            'professionals',
            'resources',
            'specialties',
            'pets'
        ));
    }

    private function resolveBranchFilter(Request $request, $user): ?int
    {
        if ($user && !$user->isSuperAdmin() && !$user->hasRole('admin') && $user->branch_id) {
            return (int) $user->branch_id;
        }
        if ($request->filled('branch_id')) {
            return (int) $request->query('branch_id');
        }
        $ctx = BranchContext::get();

        return $ctx !== null ? (int) $ctx : null;
    }
}

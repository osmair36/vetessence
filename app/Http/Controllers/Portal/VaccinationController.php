<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\Portal\PortalHealthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VaccinationController extends Controller
{
    public function __construct(
        protected PortalHealthService $health
    ) {}

    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $pets = $tutor->pets()->orderBy('pets.name')->get();

        $selectedPetId = $request->filled('pet_id') ? (int) $request->input('pet_id') : null;
        $selectedTab = (string) $request->input('filtro', 'todas');

        $summary = $this->health->vaccinationSummary($tutor, $selectedPetId);

        $vaccinations = match ($selectedTab) {
            'atrasadas' => $summary['overdue'],
            'proximas' => $summary['upcoming'],
            'em_dia' => $summary['up_to_date'],
            default => $summary['all'],
        };

        $counts = $summary['counts'];

        return view('portal.vaccinations.index', compact(
            'vaccinations',
            'pets',
            'selectedPetId',
            'selectedTab',
            'counts'
        ));
    }
}

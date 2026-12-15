<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Pet;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class PetController extends Controller
{
    public function index()
    {
        $pets = Auth::guard('tutor')->user()->pets;
        return view('portal.pets.index', compact('pets'));
    }

    public function show($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);

        $upcomingAppointments = $pet->appointments()->where('date', '>=', today())->orderBy('date')->orderBy('time')->get();
        $pastAppointments = $pet->appointments()->where('date', '<', today())->orderBy('date', 'desc')->orderBy('time', 'desc')->take(10)->get();
        $vaccinations = $pet->vaccinations()->orderBy('date', 'desc')->take(10)->get();
        return view('portal.pets.show', compact('pet', 'upcomingAppointments', 'pastAppointments', 'vaccinations'));
    }
}

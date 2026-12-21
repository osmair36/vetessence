<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\VetAvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VetAvailabilityController extends Controller
{
    public function __construct(
        protected VetAvailabilityService $availabilityService
    ) {}

    public function availableVets(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'vets' => [],
                'message' => 'Informe uma data válida a partir de hoje.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $date = (string) $request->input('date');
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $minLead = max(0, (int) config('portal.appointments.min_lead_minutes', 60));

        $vets = $this->availabilityService->getAvailableVets($date, $branchId, 30, $minLead);

        return response()->json([
            'vets' => $vets->map(function ($vet) {
                return [
                    'id' => $vet->id,
                    'name' => $vet->name,
                    'crmv' => $vet->crmv,
                ];
            }),
        ]);
    }

    public function vetSlots(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'vet_id' => ['required', 'integer', 'exists:users,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'exclude_appointment_id' => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'slots' => [],
                'message' => 'Selecione um veterinário e uma data válida.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $minLead = max(0, (int) config('portal.appointments.min_lead_minutes', 60));
        $duration = max(15, (int) config('portal.appointments.default_duration_minutes', 30));
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $excludeId = $request->filled('exclude_appointment_id') ? (int) $request->input('exclude_appointment_id') : null;

        $slots = $this->availabilityService->getSlotsForVet(
            (int) $request->input('vet_id'),
            (string) $request->input('date'),
            $duration,
            $branchId,
            true,
            $minLead,
            $excludeId
        );

        return response()->json(['slots' => $slots]);
    }

    public function vetDates(Request $request)
    {
        $validator = Validator::make($request->all(), ['vet_id' => ['required', 'integer', 'exists:users,id']]);
        if ($validator->fails()) {
            return response()->json(['dates' => []], 422);
        }

        $vet = User::find((int) $request->input('vet_id'));
        if (!$vet || !$vet->is_active || !($vet->is_veterinarian || $vet->role?->slug === 'veterinario')) {
            return response()->json(['dates' => []]);
        }

        $start = today();
        $end = today()->addDays(max(7, (int) config('portal.appointments.max_advance_days', 60)));
        $minLead = max(0, (int) config('portal.appointments.min_lead_minutes', 60));

        $datesWithSlots = $this->availabilityService->getAvailableDatesForVet(
            $vet->id,
            $start->toDateString(),
            $end->toDateString(),
            30,
            $minLead
        );

        return response()->json(['dates' => $datesWithSlots]);
    }
}

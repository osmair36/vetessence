<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\AppointmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Appointment::with(['pet', 'vet']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }

        if ($request->date) {
            $query->whereDate('date', $request->date);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        $appointments = $query->orderBy('date', 'desc')->orderBy('time', 'desc')->paginate(20);

        return response()->json($appointments);
    }

    public function show($id)
    {
        $appointment = Appointment::with(['pet.tutors', 'vet', 'services.service'])->findOrFail($id);

        return response()->json([
            'id' => $appointment->id,
            'pet' => [
                'id' => $appointment->pet->id,
                'name' => $appointment->pet->name,
                'species' => $appointment->pet->species,
            ],
            'vet' => [
                'id' => $appointment->vet->id,
                'name' => $appointment->vet->name,
            ],
            'date' => $appointment->date,
            'time' => $appointment->time,
            'type' => $appointment->type,
            'status' => $appointment->status,
            'reason' => $appointment->reason,
            'services' => $appointment->services->map(function ($s) {
                return [
                    'name' => $s->service->name,
                    'price' => $s->price,
                ];
            }),
            'total' => $appointment->total,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'required|exists:users,id',
            'resource_id' => 'nullable|exists:clinic_resources,id',
            'branch_id' => 'nullable|exists:branches,id',
            'date' => 'required|date|after_or_equal:today',
            'time' => 'required',
            'duration' => 'nullable|integer|min:15|max:480',
            'type' => 'required|in:consulta,retorno,emergencia,cirurgia,vacina,exame,grooming',
            'reason' => 'nullable|string',
            'services' => 'nullable|array',
            'is_recurring' => 'nullable|boolean',
            'recurrence_rule' => 'nullable|string|max:100',
            'recurrence_end_date' => 'nullable|date|after:date',
        ]);

        $appointment = app(\App\Services\Scheduling\AppointmentBookingService::class)->book(
            array_merge($validated, ['created_by' => $request->user()?->id]),
            $request->user()
        );

        return response()->json($appointment, 201);
    }

    public function calendar(Request $request)
    {
        $request->validate([
            'start' => 'required|date',
            'end' => 'required|date',
        ]);

        $startStr = substr(trim((string) $request->start), 0, 10);
        $endStr = substr(trim((string) $request->end), 0, 10);

        $query = Appointment::with(['pet.tutors', 'vet', 'groomer', 'resource', 'services.service'])
            ->whereDate('date', '>=', $startStr)
            ->whereDate('date', '<=', $endStr);

        if ($request->branch_id) {
            $query->where('branch_id', $request->branch_id);
        } else {
            $query->withoutGlobalScope(\App\Scopes\BranchScope::class);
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

        if ($request->status) {
            $query->where('status', $request->status);
        }

        $appointments = $query->orderBy('date')->orderBy('time')->get();

        $statusColors = [
            'scheduled' => '#007bff',
            'confirmed' => '#28a745',
            'checked_in' => '#17a2b8',
            'waiting' => '#17a2b8',
            'in_progress' => '#ffc107',
            'completed' => '#6c757d',
            'cancelled' => '#dc3545',
            'no_show' => '#343a40',
        ];

        $typeLabels = [
            'consulta' => 'Consulta',
            'retorno' => 'Retorno',
            'emergencia' => 'Emergência',
            'cirurgia' => 'Cirurgia',
            'vacina' => 'Vacina',
            'exame' => 'Exame',
            'grooming' => 'Banho & Tosa',
        ];

        $events = $appointments->map(function ($a) use ($statusColors, $typeLabels) {
            $start = "{$a->date->format('Y-m-d')}T{$a->time->format('H:i:s')}";
            $end = \Carbon\Carbon::parse($start)->addMinutes($a->duration ?? 30)->format('Y-m-d\TH:i:s');

            return [
                'id' => $a->id,
                'title' => ($a->pet->name ?? '?') . ' - ' . ($typeLabels[$a->type] ?? $a->type) . ($a->resource ? " [{$a->resource->name}]" : ''),
                'start' => $start,
                'end' => $end,
                'backgroundColor' => $statusColors[$a->status] ?? '#6c757d',
                'borderColor' => $statusColors[$a->status] ?? '#6c757d',
                'textColor' => in_array($a->status, ['in_progress']) ? '#000' : '#fff',
                'extendedProps' => [
                    'pet_name' => $a->pet->name ?? '',
                    'tutor_name' => $a->pet->tutors->first()->name ?? '',
                    'vet_name' => $a->vet->name ?? $a->groomer->name ?? '',
                    'resource_name' => $a->resource->name ?? $a->room ?? '',
                    'type' => $typeLabels[$a->type] ?? $a->type,
                    'status' => $a->status,
                    'is_fit_in' => (bool) $a->is_fit_in,
                    'reason' => $a->reason,
                    'time' => $a->time->format('H:i'),
                ],
            ];
        });

        return response()->json($events);
    }

    public function update(Request $request, $id)
    {
        $appointment = Appointment::findOrFail($id);

        $validated = $request->validate([
            'date' => 'sometimes|required|date',
            'time' => 'sometimes|required',
            'duration' => 'sometimes|integer|min:15|max:480',
            'status' => 'sometimes|required|in:scheduled,confirmed,checked_in,waiting,in_progress,completed,cancelled,no_show',
            'vet_id' => 'sometimes|required|exists:users,id',
            'resource_id' => 'nullable|exists:clinic_resources,id',
            'reason' => 'nullable|string',
        ]);

        $updated = app(\App\Services\Scheduling\AppointmentBookingService::class)->reschedule($appointment, $validated);

        return response()->json($updated);
    }

    public function myAppointments(Request $request)
    {
        $tutor = $request->user()->tutor;
        $tutorId = $tutor ? $tutor->id : null;

        if (!$tutorId) {
            return response()->json(['message' => 'Usuário não é tutor.'], 403);
        }

        $appointments = Appointment::whereHas('pet.tutors', function ($q) use ($tutorId) {
                $q->where('tutors.id', $tutorId);
            })
            ->with(['pet', 'vet'])
            ->orderBy('date', 'desc')
            ->paginate(20);

        return response()->json($appointments);
    }
}

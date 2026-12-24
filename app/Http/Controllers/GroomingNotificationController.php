<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class GroomingNotificationController extends Controller
{
    private function authorizeGroomingAlerts(): void
    {
        if (!Gate::any(['atendimentos', 'lembrete-vacinas', 'pet-shop-subscriptions.view'])) {
            abort(403);
        }
    }

    public function index(): JsonResponse
    {
        $this->authorizeGroomingAlerts();

        return response()->json($this->buildPayload());
    }

    public function markAsRead(Request $request): JsonResponse
    {
        $this->authorizeGroomingAlerts();

        if (!Schema::hasColumn('appointments', 'grooming_alert_read_at')) {
            return response()->json(['success' => true, 'unread_count' => 0, 'items' => []]);
        }

        $validated = $request->validate([
            'appointment_id' => 'nullable|integer|exists:appointments,id',
        ]);

        $query = Appointment::unreadGroomingAlerts();

        if (!empty($validated['appointment_id'])) {
            $query->where('id', (int) $validated['appointment_id']);
        }

        $updated = $query->update([
            'grooming_alert_read_at' => now(),
            'grooming_alert_read_by' => auth()->id(),
        ]);

        Cache::forget('navbar_grooming_badge_' . now()->format('Y-m-d'));

        return response()->json(array_merge(
            ['success' => true, 'marked_count' => $updated],
            $this->buildPayload()
        ));
    }

    protected function buildPayload(): array
    {
        if (!Schema::hasColumn('appointments', 'grooming_alert_read_at')) {
            return [
                'unread_count' => 0,
                'today_count' => 0,
                'tomorrow_count' => 0,
                'items' => [],
            ];
        }

        $unreadQuery = Appointment::unreadGroomingAlerts();
        $unreadCount = (clone $unreadQuery)->count();

        $appointments = (clone $unreadQuery)
            ->with(['pet.tutors', 'pet.breedRelation', 'services.service'])
            ->limit(12)
            ->get();

        $items = $appointments->map(function (Appointment $apt) {
            $pet = $apt->pet;
            $tutor = $pet?->tutors?->first();
            $breed = $pet?->breedRelation?->name ?: ($pet?->breed ?: 'SRD');
            $timeFmt = $apt->time instanceof \Carbon\CarbonInterface
                ? $apt->time->format('H:i')
                : substr((string) ($apt->time ?? '--:--'), 0, 5);
            $dateFmt = $apt->date ? $apt->date->format('d/m/Y') : '-';
            $isToday = $apt->date && $apt->date->isToday();
            $isTomorrow = $apt->date && $apt->date->isTomorrow();
            $dayTag = $isToday ? 'Hoje' : ($isTomorrow ? 'Amanhã' : $dateFmt);
            $serviceName = $apt->services->map(fn ($s) => $s->service?->name)->filter()->implode(', ')
                ?: ($apt->reason ?: 'Banho e Tosa');

            return [
                'id' => $apt->id,
                'pet_name' => $pet?->name ?? 'Pet',
                'breed' => $breed,
                'tutor_name' => $tutor?->name ?? 'Sem tutor',
                'service' => $serviceName,
                'day_label' => $dayTag,
                'date' => $dateFmt,
                'time' => $timeFmt,
                'url' => route('appointments.show', $apt),
            ];
        })->values()->all();

        $todayStr = now()->toDateString();
        $tomorrowStr = now()->addDay()->toDateString();

        return [
            'unread_count' => $unreadCount,
            'today_count' => Appointment::where('type', 'grooming')
                ->whereDate('date', $todayStr)
                ->whereNotIn('status', ['cancelled', 'delivered'])
                ->count(),
            'tomorrow_count' => Appointment::where('type', 'grooming')
                ->whereDate('date', $tomorrowStr)
                ->whereNotIn('status', ['cancelled'])
                ->count(),
            'items' => $items,
        ];
    }
}

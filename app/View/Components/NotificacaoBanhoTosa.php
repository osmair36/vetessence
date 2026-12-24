<?php

namespace App\View\Components;

use App\Models\Appointment;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Component;

class NotificacaoBanhoTosa extends Component
{
    public int $unreadCount = 0;
    public int $todayCount = 0;
    public int $tomorrowCount = 0;

    /** @var array<int, array<string, mixed>> */
    public array $items = [];

    public function __construct()
    {
        try {
            $todayStr = now()->toDateString();
            $tomorrowStr = now()->addDay()->toDateString();

            $this->todayCount = Appointment::where('type', 'grooming')
                ->whereDate('date', $todayStr)
                ->whereNotIn('status', ['cancelled', 'delivered'])
                ->count();

            $this->tomorrowCount = Appointment::where('type', 'grooming')
                ->whereDate('date', $tomorrowStr)
                ->whereNotIn('status', ['cancelled'])
                ->count();

            if (!Schema::hasColumn('appointments', 'grooming_alert_read_at')) {
                return;
            }

            $unreadQuery = Appointment::unreadGroomingAlerts();
            $this->unreadCount = (clone $unreadQuery)->count();

            $appointments = (clone $unreadQuery)
                ->with(['pet.tutors', 'pet.breedRelation', 'services.service'])
                ->limit(12)
                ->get();

            $this->items = $appointments->map(function (Appointment $apt) {
                $pet = $apt->pet;
                $tutor = $pet?->tutors?->first();
                $breed = $pet?->breedRelation?->name ?: ($pet?->breed ?: 'SRD');
                $timeFmt = $apt->time instanceof \Carbon\CarbonInterface
                    ? $apt->time->format('H:i')
                    : substr((string) ($apt->time ?? '--:--'), 0, 5);
                $dateFmt = $apt->date ? $apt->date->format('d/m/Y') : '-';
                $dayTag = ($apt->date && $apt->date->isToday())
                    ? 'Hoje'
                    : (($apt->date && $apt->date->isTomorrow()) ? 'Amanhã' : $dateFmt);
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
        } catch (\Throwable $e) {
            $this->unreadCount = 0;
            $this->todayCount = 0;
            $this->tomorrowCount = 0;
            $this->items = [];
        }
    }

    public function render(): View|Closure|string
    {
        return view('components.notificacao-banho-tosa');
    }
}

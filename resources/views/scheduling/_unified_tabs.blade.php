@php
    $activeTab = $activeTab ?? 'grooming';
    $selectedDate = $selectedDate ?? request('date', today()->toDateString());
    $canAtendimentos = \Illuminate\Support\Facades\Gate::allows('atendimentos');
    $canConsolidated = \Illuminate\Support\Facades\Gate::allows('schedule.consolidated.view');
    $canWaitlist = \Illuminate\Support\Facades\Gate::allows('waitlist.view');
    $canResources = \Illuminate\Support\Facades\Gate::allows('resources.view');

    $unifiedSummary = ['grooming' => 0, 'clinical' => 0, 'waitlist' => 0];
    try {
        $dayRows = \App\Models\Appointment::whereDate('date', $selectedDate)
            ->whereNotIn('status', ['cancelled'])
            ->get(['type']);
        $unifiedSummary['grooming'] = $dayRows->where('type', 'grooming')->count();
        $unifiedSummary['clinical'] = $dayRows->where('type', '!=', 'grooming')->count();
        if (\Illuminate\Support\Facades\Schema::hasTable('appointment_waitlists')) {
            $unifiedSummary['waitlist'] = \App\Models\AppointmentWaitlist::whereIn('status', ['waiting', 'notified'])->count();
        }
    } catch (\Throwable $e) {
        // Fallback silencioso caso tabela ainda não esteja disponível
    }
@endphp

<div class="card card-outline card-success mb-3 shadow-sm" id="unified-agenda-hub">
    <div class="card-body py-2 px-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap:.5rem;">
            <div>
                <h4 class="mb-0 font-weight-bold text-dark" style="font-size:1.15rem;">
                    <i class="fas fa-calendar-check text-success mr-1"></i> Central de Agenda — Banho &amp; Tosa e Consultas
                </h4>
                <small class="text-muted">
                    Gestão unificada de agendamentos com prioridade para Banho &amp; Tosa, consultas veterinárias e visão consolidada da equipe e recursos.
                </small>
            </div>
            <div class="d-flex flex-wrap align-items-center" style="gap:.4rem;">
                @if($canAtendimentos)
                    <a href="{{ route('appointments.create', ['type' => 'grooming', 'date' => $selectedDate]) }}" class="btn btn-success btn-sm font-weight-bold">
                        <i class="fas fa-cut mr-1"></i> + Agendar Banho &amp; Tosa
                    </a>
                    <a href="{{ route('appointments.create', ['type' => 'consulta', 'date' => $selectedDate]) }}" class="btn btn-primary btn-sm">
                        <i class="fas fa-stethoscope mr-1"></i> + Nova Consulta
                    </a>
                    <a href="{{ route('appointments.flow-board', ['date' => $selectedDate]) }}" class="btn btn-outline-info btn-sm">
                        <i class="fas fa-stream mr-1"></i> Painel de Fluxo
                    </a>
                @endif
                @if($canWaitlist)
                    <a href="{{ route('waitlist.index') }}" class="btn btn-warning text-dark btn-sm font-weight-bold">
                        <i class="fas fa-hourglass-half mr-1"></i> Lista de Espera
                        @if($unifiedSummary['waitlist'] > 0)
                            <span class="badge badge-dark ml-1">{{ $unifiedSummary['waitlist'] }}</span>
                        @endif
                    </a>
                @endif
                @if($canResources)
                    <a href="{{ route('clinic-resources.index') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-door-open mr-1"></i> Salas e Recursos
                    </a>
                @endif
            </div>
        </div>

        <ul class="nav nav-pills" role="tablist" aria-label="Visões da Agenda Unificada" style="gap:.35rem;">
            @if($canAtendimentos)
                <li class="nav-item">
                    <a href="{{ route('grooming-board.index', ['date' => $selectedDate]) }}"
                       class="nav-link py-1 px-3 {{ $activeTab === 'grooming' ? 'active bg-success text-white font-weight-bold' : 'bg-light text-dark border' }}"
                       @if($activeTab === 'grooming') aria-current="page" @endif>
                        <i class="fas fa-bath mr-1"></i> Banho &amp; Tosa
                        <span class="badge {{ $activeTab === 'grooming' ? 'badge-light text-success' : 'badge-success' }} ml-1">{{ $unifiedSummary['grooming'] }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('appointments.index', ['date' => $selectedDate]) }}"
                       class="nav-link py-1 px-3 {{ $activeTab === 'appointments' ? 'active bg-primary text-white font-weight-bold' : 'bg-light text-dark border' }}"
                       @if($activeTab === 'appointments') aria-current="page" @endif>
                        <i class="fas fa-calendar-alt mr-1"></i> Consultas &amp; Agendamentos
                        <span class="badge {{ $activeTab === 'appointments' ? 'badge-light text-primary' : 'badge-primary' }} ml-1">{{ $unifiedSummary['clinical'] }}</span>
                    </a>
                </li>
            @endif
            @if($canConsolidated)
                <li class="nav-item">
                    <a href="{{ route('schedule.consolidated', ['date' => $selectedDate]) }}"
                       class="nav-link py-1 px-3 {{ $activeTab === 'consolidated' ? 'active bg-dark text-white font-weight-bold' : 'bg-light text-dark border' }}"
                       @if($activeTab === 'consolidated') aria-current="page" @endif>
                        <i class="fas fa-columns mr-1"></i> Agenda Consolidada (Equipe &amp; Recursos)
                        <span class="badge {{ $activeTab === 'consolidated' ? 'badge-light text-dark' : 'badge-secondary' }} ml-1">{{ $unifiedSummary['grooming'] + $unifiedSummary['clinical'] }}</span>
                    </a>
                </li>
            @endif
        </ul>
    </div>
</div>

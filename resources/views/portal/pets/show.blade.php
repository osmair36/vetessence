@extends('portal.layouts.app', ['title' => $pet->name])

@section('content')
@php($primary = branding('primary_color', '#455e36'))

<div class="mb-5 flex items-center justify-between flex-wrap gap-3">
    <a href="{{ route('portal.pets.index') }}" class="text-sm font-medium hover:underline inline-flex items-center gap-1.5 min-h-[44px]" style="color: {{ $primary }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Meus Pets
    </a>

    <div class="flex items-center gap-2.5 flex-wrap">
        <a href="{{ route('portal.pets.health', $pet->id) }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl border border-gray-200 bg-white text-gray-700 text-sm font-semibold hover:bg-gray-50 transition">
            <i class="fas fa-heartbeat" style="color: {{ $primary }}" aria-hidden="true"></i> Histórico de Saúde
        </a>
        <a href="{{ route('portal.documents.index', ['pet_id' => $pet->id]) }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl border border-gray-200 bg-white text-gray-700 text-sm font-semibold hover:bg-gray-50 transition">
            <i class="fas fa-folder-open" style="color: {{ $primary }}" aria-hidden="true"></i> Documentos
        </a>
        @if($canEdit)
            <a href="{{ route('portal.pets.edit', $pet->id) }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl text-white text-sm font-semibold shadow-sm hover:opacity-95 transition"
               style="background: {{ $primary }}">
                <i class="fas fa-edit" aria-hidden="true"></i> Editar dados
            </a>
        @endif

        @if($canDeactivate && $pet->is_active)
            <form method="POST" action="{{ route('portal.pets.deactivate', $pet->id) }}" class="m-0"
                  onsubmit="return confirm('Deseja marcar {{ addslashes($pet->name) }} como inativo? Todo o histórico clínico será preservado.');">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-medium hover:bg-red-100 transition">
                    <i class="fas fa-ban" aria-hidden="true"></i> Desativar
                </button>
            </form>
        @elseif($canDeactivate && !$pet->is_active)
            <form method="POST" action="{{ route('portal.pets.reactivate', $pet->id) }}" class="m-0">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 min-h-[44px] rounded-xl border border-green-200 bg-green-50 text-green-700 text-sm font-medium hover:bg-green-100 transition">
                    <i class="fas fa-undo" aria-hidden="true"></i> Reativar pet
                </button>
            </form>
        @endif
    </div>
</div>

@if($pet->isPendingPortalReview())
    <div class="mb-5 rounded-xl bg-amber-50 border border-amber-200 px-5 py-3.5 text-sm text-amber-800 flex items-center gap-2.5">
        <i class="fas fa-clock text-amber-600" aria-hidden="true"></i>
        <span>Cadastro realizado pelo Portal do Tutor e aguardando validação cadastral pela equipe da clínica.</span>
    </div>
@endif

@if(!$pet->is_active)
    <div class="mb-5 rounded-xl bg-gray-100 border border-gray-300 px-5 py-3.5 text-sm text-gray-700 flex items-center gap-2.5">
        <i class="fas fa-info-circle text-gray-500" aria-hidden="true"></i>
        <span>Este pet está marcado como <strong>Inativo</strong>. O histórico clínico permanece preservado para consulta.</span>
    </div>
@endif

<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8 mb-6">
    <div class="flex flex-col sm:flex-row sm:items-center gap-5 mb-6">
        @if($pet->photo_url)
            <img src="{{ $pet->photo_url }}" alt="{{ $pet->name }}" width="96" height="96"
                 class="w-24 h-24 rounded-full object-cover border-2 border-gray-100 shrink-0">
        @else
            <div class="w-24 h-24 rounded-full flex items-center justify-center shrink-0" style="background: color-mix(in srgb, {{ $primary }} 12%, white); color: {{ $primary }};">
                <i class="fas fa-paw text-4xl" aria-hidden="true"></i>
            </div>
        @endif
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-800">{{ $pet->name }}</h1>
                @if($pet->is_neutered)
                    <span class="px-2.5 py-0.5 text-xs font-medium rounded-full bg-blue-50 text-blue-700 border border-blue-100">Castrado(a)</span>
                @endif
            </div>
            <p class="text-base text-[#5C6760] mt-1">{{ $pet->species_label }} &middot; {{ $pet->breed ?: 'SRD' }}</p>
        </div>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-5 text-sm pt-5 border-t border-gray-100">
        <div>
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide">Sexo</span>
            <p class="font-semibold text-gray-800 text-base mt-0.5">{{ $pet->gender_label }}</p>
        </div>
        <div>
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide">Nascimento / Idade</span>
            <p class="font-semibold text-gray-800 text-base mt-0.5">
                {{ $pet->age ?? '-' }}
                @if($pet->birth_date)
                    <span class="block text-xs font-normal text-[#5C6760]">{{ $pet->birth_date->format('d/m/Y') }}</span>
                @endif
            </p>
        </div>
        <div>
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide">Peso mais recente</span>
            <p class="font-semibold text-gray-800 text-base mt-0.5">
                {{ $pet->latest_weight !== null ? number_format($pet->latest_weight, 3, ',', '.') . ' kg' : '-' }}
            </p>
        </div>
        <div>
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide">Cor / Pelagem</span>
            <p class="font-semibold text-gray-800 text-base mt-0.5">
                {{ $pet->color ?: '-' }}@if($pet->coat) ({{ $pet->coat }})@endif
            </p>
        </div>
        <div>
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide">Porte</span>
            <p class="font-semibold text-gray-800 text-base mt-0.5">{{ $pet->size_label }}</p>
        </div>
        <div>
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide">Microchip</span>
            <p class="font-semibold text-gray-800 text-base mt-0.5">{{ $pet->microchip_number ?: 'Não informado' }}</p>
        </div>
        <div class="col-span-2">
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide">Situação Cadastral</span>
            <p class="font-semibold text-gray-800 text-base mt-0.5">
                @if(!$pet->is_active)
                    Inativo
                @elseif($pet->isPendingPortalReview())
                    Aguardando validação da clínica
                @else
                    Cadastro validado e ativo
                @endif
            </p>
        </div>
    </div>

    @if($pet->portal_notes)
        <div class="mt-5 pt-4 border-t border-gray-100">
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide mb-1">Observações do Tutor</span>
            <p class="text-sm text-gray-700 whitespace-pre-line">{{ $pet->portal_notes }}</p>
        </div>
    @endif

    @if($pet->tutors->isNotEmpty())
        <div class="mt-5 pt-4 border-t border-gray-100">
            <span class="text-[#5C6760] block text-xs uppercase tracking-wide mb-2">Responsáveis Vinculados</span>
            <div class="flex flex-wrap gap-2">
                @foreach($pet->tutors as $linkedTutor)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-gray-50 border border-gray-200 text-xs text-gray-700">
                        <i class="fas fa-user text-[#5C6760]" aria-hidden="true"></i>
                        <strong>{{ $linkedTutor->name }}</strong>
                        <span class="text-[#5C6760]">({{ ($linkedTutor->pivot->is_primary ?? false) ? 'Tutor principal' : ($linkedTutor->pivot->relationship ?: 'Responsável secundário') }})</span>
                    </span>
                @endforeach
            </div>
        </div>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <h2 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
            <i class="fas fa-calendar-check" style="color: {{ $primary }}"></i>
            <span>Consultas</span>
        </h2>
        @if($upcomingAppointments->isNotEmpty())
            <h3 class="text-xs font-semibold uppercase tracking-wide text-green-700 mb-2">Próximas</h3>
            <div class="space-y-2.5 mb-5">
                @foreach($upcomingAppointments as $appt)
                    <a href="{{ route('portal.appointments.show', $appt->id) }}" class="block p-3.5 bg-green-50 rounded-xl hover:bg-green-100 transition">
                        <p class="font-semibold text-gray-800 text-sm">{{ \Carbon\Carbon::parse($appt->date)->format('d/m/Y') }} às {{ \Carbon\Carbon::parse($appt->time)->format('H:i') }}</p>
                        <p class="text-xs text-gray-600 mt-0.5">{{ strip_tags($appt->reason) ?: 'Consulta' }}</p>
                    </a>
                @endforeach
            </div>
        @endif
        @if($pastAppointments->isNotEmpty())
            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">Histórico</h3>
            <div class="space-y-2.5">
                @foreach($pastAppointments as $appt)
                    <a href="{{ route('portal.appointments.show', $appt->id) }}" class="block p-3.5 bg-gray-50 rounded-xl hover:bg-gray-100 transition">
                        <p class="font-semibold text-gray-800 text-sm">{{ \Carbon\Carbon::parse($appt->date)->format('d/m/Y') }} às {{ \Carbon\Carbon::parse($appt->time)->format('H:i') }}</p>
                        <p class="text-xs text-gray-600 mt-0.5">{{ strip_tags($appt->reason) ?: 'Consulta' }}</p>
                    </a>
                @endforeach
            </div>
        @endif
        @if($upcomingAppointments->isEmpty() && $pastAppointments->isEmpty())
            <p class="text-sm text-gray-500">Nenhuma consulta registrada.</p>
        @endif
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <h2 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
            <i class="fas fa-syringe" style="color: {{ $primary }}"></i>
            <span>Vacinas e Preventivos</span>
        </h2>
        @if($vaccinations->isNotEmpty())
            <div class="space-y-2.5">
                @foreach($vaccinations as $vac)
                    <div class="p-3.5 bg-gray-50 rounded-xl">
                        <p class="font-semibold text-gray-800 text-sm">{{ $vac->vaccine ?? 'Vacina' }}</p>
                        @if($vac->laboratory)
                            <p class="text-xs text-gray-600">Laboratório: {{ $vac->laboratory }}</p>
                        @endif
                        <p class="text-xs text-gray-500 mt-0.5">Aplicada em {{ $vac->date ? $vac->date->format('d/m/Y') : '-' }}</p>
                        @if($vac->next_date)
                            <p class="text-xs font-medium text-blue-600 mt-1">Próxima dose: {{ $vac->next_date->format('d/m/Y') }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-sm text-gray-500">Nenhuma vacina registrada.</p>
        @endif
    </div>
</div>
@endsection

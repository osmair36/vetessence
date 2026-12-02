@extends('layouts.adminlte', ['title' => 'Receita ' . ($prescription->prescription_number ?? ('#' . $prescription->id))])

@section('content')
@php
    $pet = $prescription->resolved_pet;
    $tutor = $prescription->resolved_tutor;
    $vet = $prescription->resolved_vet;
    $items = $prescription->relationLoaded('items') ? $prescription->items : collect();
    $backUrl = safe_return_to($returnTo ?? request('return_to'), route('prescriptions.index'), $pet?->id);
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-prescription mr-1"></i>
            {{ $prescription->prescription_number ?? ('Receita #' . $prescription->id) }}
            <span class="badge badge-{{ $prescription->is_controlled ? 'warning' : 'info' }} ml-2">{{ $prescription->type_label }}</span>
        </h3>
        <div class="card-tools">
            <a href="{{ route('prescriptions.print', $prescription) }}" target="_blank" class="btn btn-outline-primary btn-sm mr-1">
                <i class="fas fa-print"></i> Imprimir
            </a>
            <a href="{{ route('prescriptions.pdf', $prescription) }}" class="btn btn-outline-danger btn-sm mr-1">
                <i class="fas fa-file-pdf"></i> Baixar PDF
            </a>
            <a href="{{ route('prescriptions.edit', $prescription) }}" class="btn btn-primary btn-sm mr-1">
                <i class="fas fa-edit"></i> Editar
            </a>
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <div class="card-body">
        <div class="row mb-3">
            <div class="col-md-4">
                <strong>Animal:</strong>
                <p class="mb-0">@if($pet)<a href="{{ route('pets.show', $pet) }}">{{ $pet->name }}</a> ({{ ucfirst((string) ($pet->species ?? '-')) }} / {{ $pet->breed ?: 'SRD' }}) @else - @endif</p>
            </div>
            <div class="col-md-4">
                <strong>Tutor:</strong>
                <p class="mb-0">{{ $tutor?->name ?? '-' }} @if($tutor?->phone)<br><small class="text-muted">{{ $tutor->phone }}</small>@endif</p>
            </div>
            <div class="col-md-4">
                <strong>Veterinário / Data:</strong>
                <p class="mb-0">{{ $vet?->name ?? '-' }} @if($vet?->crmv)(CRMV {{ $vet->crmv }})@endif<br><small class="text-muted">{{ ($prescription->prescription_date ?? $prescription->created_at)?->format('d/m/Y') }}</small></p>
            </div>
        </div>

        <hr>
        <h5 class="mb-3">Medicamentos Prescritos</h5>
        @if($items->count() > 0)
            @foreach($items as $idx => $item)
            <div class="border rounded p-3 mb-2 bg-light">
                <div class="d-flex justify-content-between">
                    <strong>{{ $idx + 1 }}. {{ $item->display_header }}</strong>
                    @if($item->quantity)<span class="badge badge-secondary">{{ $item->quantity }}</span>@endif
                </div>
                @if($item->route)<div class="small text-muted">Via: {{ $item->route }}</div>@endif
                <div class="mt-1">{{ $item->buildPosologyText() }}</div>
                @if($item->instructions)<div class="small text-muted mt-1"><em>Obs: {{ $item->instructions }}</em></div>@endif
            </div>
            @endforeach
        @else
            <div class="border rounded p-3 mb-2 bg-light">
                <strong>1. {{ $prescription->medication }}</strong>
                <div class="mt-1">Dosagem: {{ $prescription->dosage }} {{ $prescription->unit }} • Frequência: {{ $prescription->frequency }} • Duração: {{ $prescription->duration }}</div>
                @if($prescription->instructions)<div class="small text-muted mt-1">{!! $prescription->instructions !!}</div>@endif
            </div>
        @endif

        @if($prescription->general_instructions)
            <div class="mt-3 p-3 border rounded">
                <strong>Orientações Gerais:</strong>
                <div class="mt-1">{!! $prescription->general_instructions !!}</div>
            </div>
        @endif
    </div>
</div>
@endsection

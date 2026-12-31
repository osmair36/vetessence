@extends('layouts.adminlte', ['title' => 'Receituário / Prescrições'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-prescription mr-1"></i> Receituário / Prescrições</h3>
        <div class="card-tools">
            <a href="{{ route('prescriptions.create') }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Nova Receita
            </a>
        </div>
    </div>
    <div class="card-body">
        @if($prescriptions->count() > 0)
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Nº / Data</th>
                    <th>Animal / Tutor</th>
                    <th>Tipo</th>
                    <th>Medicamentos</th>
                    <th>Veterinário</th>
                    <th style="width: 190px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($prescriptions as $prescription)
                @php
                    $pet = $prescription->resolved_pet;
                    $tutor = $prescription->resolved_tutor;
                    $vet = $prescription->resolved_vet;
                    $itemsCount = $prescription->relationLoaded('items') ? $prescription->items->count() : 0;
                    $dateObj = $prescription->prescription_date ?? $prescription->created_at;
                @endphp
                <tr>
                    <td data-order="{{ $dateObj ? $dateObj->format('Y-m-d') : '' }}">
                        <strong>{{ $prescription->prescription_number ?? ('#' . $prescription->id) }}</strong><br>
                        <small class="text-muted">{{ $dateObj ? $dateObj->format('d/m/Y') : '-' }}</small>
                    </td>
                    <td>
                        @if($pet)
                            <a href="{{ route('pets.show', $pet) }}"><strong>{{ $pet->name }}</strong></a>
                        @else - @endif
                        @if($tutor)
                            <br><small class="text-muted">{{ $tutor->name }}</small>
                        @endif
                    </td>
                    <td>
                        <span class="badge badge-{{ $prescription->is_controlled ? 'warning' : 'light border' }}">
                            {{ $prescription->type_label }}
                        </span>
                    </td>
                    <td>
                        @if($itemsCount > 0)
                            <strong>{{ $prescription->items->first()->medication_name }}</strong>
                            @if($itemsCount > 1)
                                <span class="badge badge-info ml-1">+{{ $itemsCount - 1 }}</span>
                            @endif
                        @else
                            {{ $prescription->medication }}
                        @endif
                    </td>
                    <td>{{ $vet?->name ?? '-' }}</td>
                    <td>
                        <a href="{{ route('prescriptions.print', $prescription) }}" target="_blank" class="btn btn-action btn-secondary" title="Imprimir"><i class="fas fa-print"></i></a>
                        <a href="{{ route('prescriptions.pdf', $prescription) }}" class="btn btn-action btn-danger" title="PDF"><i class="fas fa-file-pdf"></i></a>
                        <a href="{{ route('prescriptions.show', $prescription) }}" class="btn btn-action btn-info" title="Visualizar"><i class="fas fa-eye"></i></a>
                        <a href="{{ route('prescriptions.edit', $prescription) }}" class="btn btn-action btn-primary" title="Editar"><i class="fas fa-edit"></i></a>
                        <form action="{{ route('prescriptions.destroy', $prescription) }}" method="POST" class="d-inline" onsubmit="return confirm('Excluir esta receita/prescrição?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-action btn-danger" title="Excluir"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <p class="text-center text-muted mb-0 py-4">Nenhuma receita registrada.</p>
        @endif
    </div>
</div>
@endsection

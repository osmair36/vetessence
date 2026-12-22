@extends('layouts.adminlte', ['title' => 'Pets'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Pets ({{ $pets->total() }})</h3>
        <div class="card-tools">
            <button onclick="openCreateModal()" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Novo
            </button>
        </div>
    </div>
    <div class="card-body">
        @if(($pendingPortalCount ?? 0) > 0)
            <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap mb-3">
                <div>
                    <i class="fas fa-mobile-alt mr-1"></i>
                    <strong>{{ $pendingPortalCount }}</strong> pet(s) cadastrado(s) pelo tutor no Portal aguardando validação da clínica.
                </div>
                <a href="{{ route('pets.index', ['portal_review_status' => 'pending_review']) }}" class="btn btn-sm btn-outline-dark mt-1 mt-sm-0">
                    <i class="fas fa-filter mr-1"></i> Filtrar pendentes
                </a>
            </div>
        @endif

        <form method="GET" action="{{ route('pets.index') }}" class="mb-3">
            <div class="row">
                <div class="col-md-4 mb-2">
                    <input type="text" name="search" class="form-control" placeholder="Buscar por nome ou raça..." value="{{ request('search') }}">
                </div>
                <div class="col-md-3 mb-2">
                    <select name="species" class="form-control" aria-label="Filtrar por espécie">
                        <option value="">Todas as Espécies</option>
                        @foreach(config('species') as $key => $label)
                            <option value="{{ $key }}" {{ request('species') == $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <select name="status" class="form-control" aria-label="Filtrar por situação da ficha">
                        <option value="">Todas as Fichas</option>
                        <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Ativas</option>
                        <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inativas / Baixa</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2 d-flex">
                    <button type="submit" class="btn btn-primary mr-1"><i class="fas fa-search"></i> Filtrar</button>
                    @if(request('search') || request('species') || request('status'))
                        <a href="{{ route('pets.index') }}" class="btn btn-outline-secondary"><i class="fas fa-times"></i> Limpar</a>
                    @endif
                </div>
            </div>
        </form>

        @if($pets->count() > 0)
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Pet</th>
                    <th>Espécie</th>
                    <th>Raça</th>
                    <th>Tutor</th>
                    <th>Idade</th>
                    <th style="width: 150px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pets as $pet)
                <tr>
                    <td>
                        <div class="d-flex align-items-center">
                            @if($pet->photo_url)
                                <img src="{{ $pet->photo_url }}" alt="{{ $pet->name }}" class="rounded-circle" style="width: 40px; height: 40px; object-fit: cover;">
                            @else
                                <div class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 40px; height: 40px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white); color: var(--brand-primary, #455e36);">
                                    <i class="fas fa-paw"></i>
                                </div>
                            @endif
                            <div class="ml-2">
                                <div class="font-weight-bold d-flex align-items-center flex-wrap">
                                    {{ $pet->name }}
                                    @if(!$pet->is_active)
                                        <span class="badge badge-dark ml-1" title="Ficha com baixa / inativa — notificações desativadas">
                                            <i class="fas fa-ban mr-1"></i>{{ $pet->inactivation_reason === 'falecimento' ? 'Óbito / Baixa' : 'Inativo / Baixa' }}
                                        </span>
                                    @elseif($pet->notifications_disabled)
                                        <span class="badge badge-secondary ml-1" title="Avisos futuros desativados para este animal">
                                            <i class="fas fa-bell-slash mr-1"></i>Sem avisos
                                        </span>
                                    @endif
                                    @if($pet->is_aggressive)
                                        <span class="badge badge-danger ml-1" title="Animal Bravo / Cuidado no Manejo"><i class="fas fa-exclamation-triangle mr-1"></i>Bravo</span>
                                    @endif
                                    @if($pet->isPendingPortalReview())
                                        <span class="badge badge-warning ml-1" title="Cadastrado pelo tutor no Portal — aguardando validação da clínica">
                                            <i class="fas fa-mobile-alt mr-1"></i>Portal — Validar
                                        </span>
                                    @endif
                                </div>
                                <small class="text-muted">
                                    {{ $pet->gender === 'male' ? 'Macho' : 'Fêmea' }}
                                    @if($pet->is_neutered) <span class="badge badge-light border ml-1">Castrado</span> @endif
                                </small>
                            </div>
                        </div>
                    </td>
                    <td>
                        @php
                            $speciesLabels = config('species');
                        @endphp
                        {{ $speciesLabels[$pet->species] ?? $pet->species }}
                    </td>
                    <td>{{ $pet->breedRelation?->name ?? $pet->breed ?? 'SRD' }}</td>
                    <td>
                        @php $firstTutor = $pet->tutors->first(); @endphp
                        {{ $firstTutor ? $firstTutor->name : '-' }}
                    </td>
                    <td>{{ $pet->age ?? '-' }}</td>
                    <td>
                        <a href="{{ route('pets.show', $pet) }}" class="btn btn-action btn-info" title="Visualizar">
                            <i class="fas fa-eye"></i>
                        </a>
                        @if($pet->isPendingPortalReview())
                            <form action="{{ route('pets.approve-portal', $pet) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-action btn-success" title="Validar cadastro feito pelo Portal">
                                    <i class="fas fa-check"></i>
                                </button>
                            </form>
                        @endif
                        <button onclick="openEditModal({{ $pet->id }})" class="btn btn-action btn-primary" title="Editar">
                            <i class="fas fa-edit"></i>
                        </button>
                        <form action="{{ route('pets.destroy', $pet) }}" method="POST" class="d-inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" data-confirm="Tem certeza?" class="btn btn-action btn-danger" title="Excluir">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <p class="text-center text-muted">Nenhum registro encontrado.</p>
        @endif
    </div>
    @if($pets->hasPages())
    <div class="card-footer clearfix">
        {{ $pets->withQueryString()->links() }}
    </div>
    @endif
</div>

<!-- Pet Modal -->
<div class="modal fade" id="petModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="petModalTitle">Novo Pet</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @livewire('pet-form', key('pet-form'))
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('livewire:initialized', function() {
        Livewire.on('close-modal', function() { $('#petModal').modal('hide'); });
        Livewire.on('pet-saved', function() { location.reload(); });
    });
    function openCreateModal() {
        Livewire.dispatch('resetForm');
        document.getElementById('petModalTitle').textContent = 'Novo Pet';
        $('#petModal').modal('show');
    }
    function openEditModal(id) {
        Livewire.dispatch('editPet', { id: id });
        document.getElementById('petModalTitle').textContent = 'Editar Pet';
        $('#petModal').modal('show');
    }
</script>
@endpush

@extends('layouts.adminlte', ['title' => 'Salas, Consultórios e Recursos Compartilhados'])

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:.5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-door-open text-primary mr-1"></i> Salas, Consultórios e Equipamentos Compartilhados
            </h4>
            <small class="text-muted">Cadastre recursos por unidade e gerencie bloqueios de manutenção/limpeza integrados à trava real da agenda.</small>
        </div>
        <div class="d-flex flex-wrap" style="gap:.4rem;">
            @can('schedule.consolidated.view')
                <a href="{{ route('schedule.consolidated') }}" class="btn btn-outline-success btn-sm">
                    <i class="fas fa-columns mr-1"></i> Agenda Consolidada
                </a>
            @endcan
        </div>
    </div>

    @can('resources.manage')
    <div class="card card-outline card-primary mb-3">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-plus-circle mr-1"></i> Cadastrar Novo Recurso</h3>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('clinic-resources.store') }}" class="form-row align-items-end">
                @csrf
                <div class="form-group col-md-3">
                    <label class="font-weight-bold">Nome *</label>
                    <input type="text" name="name" class="form-control" placeholder="Ex.: Consultório 01 / Centro Cirúrgico" required>
                </div>
                <div class="form-group col-md-2">
                    <label class="font-weight-bold">Código</label>
                    <input type="text" name="code" class="form-control" placeholder="Ex.: CONS-01">
                </div>
                <div class="form-group col-md-2">
                    <label class="font-weight-bold">Tipo *</label>
                    <select name="type" class="form-control" required>
                        @foreach($types as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-1">
                    <label class="font-weight-bold">Cap. *</label>
                    <input type="number" name="capacity" class="form-control" value="1" min="1" max="50" required>
                </div>
                <div class="form-group col-md-2">
                    <label class="font-weight-bold">Unidade</label>
                    <select name="branch_id" class="form-control">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" {{ auth()->user()->branch_id == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fas fa-save mr-1"></i> Cadastrar
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <div class="row">
        @forelse($resources as $res)
            <div class="col-lg-6 mb-3">
                <div class="card h-100 {{ $res->is_active ? '' : 'border-secondary' }}">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $res->name }}</strong>
                            @if($res->code)
                                <code class="ml-1">{{ $res->code }}</code>
                            @endif
                            <span class="badge {{ $res->is_active ? 'badge-success' : 'badge-secondary' }} ml-1">
                                {{ $res->is_active ? 'Ativo' : 'Inativo' }}
                            </span>
                            <div class="small text-muted">{{ $res->typeLabel() }} · Capacidade: {{ $res->capacity }} · {{ $res->branch->name ?? 'Global' }}</div>
                        </div>
                        @can('resources.manage')
                            <form method="POST" action="{{ route('clinic-resources.toggle', $res) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-xs {{ $res->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}">
                                    {{ $res->is_active ? 'Inativar' : 'Ativar' }}
                                </button>
                            </form>
                        @endcan
                    </div>
                    <div class="card-body">
                        <div class="small font-weight-bold text-uppercase text-muted mb-2">Bloqueios Futuros / Manutenção</div>
                        @forelse($res->blocks as $blk)
                            <div class="alert alert-light border py-1 px-2 mb-2 d-flex justify-content-between align-items-center small">
                                <div>
                                    <strong>{{ $blk->start_at->format('d/m H:i') }} → {{ $blk->end_at->format('d/m H:i') }}</strong>
                                    — {{ $blk->reason }}
                                </div>
                                @can('resources.manage')
                                    <form method="POST" action="{{ route('clinic-resources.blocks.destroy', $blk) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-outline-danger" title="Remover bloqueio"><i class="fas fa-trash"></i></button>
                                    </form>
                                @endcan
                            </div>
                        @empty
                            <p class="small text-muted mb-2">Nenhum bloqueio futuro registrado.</p>
                        @endforelse

                        @can('resources.manage')
                            <form method="POST" action="{{ route('clinic-resources.blocks.store', $res) }}" class="border-top pt-2 mt-2">
                                @csrf
                                <div class="form-row">
                                    <div class="form-group col-md-4 mb-1">
                                        <input type="datetime-local" name="start_at" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="form-group col-md-4 mb-1">
                                        <input type="datetime-local" name="end_at" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="form-group col-md-4 mb-1">
                                        <div class="input-group input-group-sm">
                                            <input type="text" name="reason" class="form-control" placeholder="Motivo bloqueio" required>
                                            <div class="input-group-append">
                                                <button type="submit" class="btn btn-danger" title="Bloquear"><i class="fas fa-ban"></i></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        @endcan
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="alert alert-light border text-center text-muted">Nenhum recurso cadastrado ainda.</div>
            </div>
        @endforelse
    </div>
</div>
@endsection

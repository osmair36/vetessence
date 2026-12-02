@extends('layouts.adminlte', ['title' => 'Modelos de Termos'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-file-signature mr-1"></i> Modelos de Termos de Consentimento</h3>
        <div class="card-tools">
            <a href="{{ route('consent-templates.create') }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Novo Modelo
            </a>
        </div>
    </div>
    <div class="card-body">
        @if($templates->count() > 0)
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Categoria</th>
                    <th>Descrição</th>
                    <th>Ativo</th>
                    <th>Usado em</th>
                    <th style="width: 140px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($templates as $template)
                <tr>
                    <td>
                        <a href="{{ route('consent-templates.show', $template) }}"><strong>{{ $template->name }}</strong></a>
                    </td>
                    <td><span class="badge badge-light border">{{ ucfirst($template->category ?? 'geral') }}</span></td>
                    <td class="text-truncate" style="max-width: 260px;">{{ \Illuminate\Support\Str::limit(strip_tags((string) $template->description), 80) ?: '-' }}</td>
                    <td>
                        @if($template->is_active)
                            <span class="badge badge-success">Sim</span>
                        @else
                            <span class="badge badge-secondary">Não</span>
                        @endif
                    </td>
                    <td>{{ $template->consent_forms_count ?? $template->consentForms->count() }}</td>
                    <td>
                        <a href="{{ route('consent-templates.show', $template) }}" class="btn btn-action btn-info" title="Visualizar">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="{{ route('consent-templates.edit', $template) }}" class="btn btn-action btn-primary" title="Editar">
                            <i class="fas fa-edit"></i>
                        </a>
                        <form action="{{ route('consent-templates.destroy', $template) }}" method="POST" class="d-inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" data-confirm="Tem certeza que deseja excluir este modelo?" class="btn btn-action btn-danger" title="Excluir">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <p class="text-center text-muted mb-0 py-4">Nenhum modelo de termo encontrado.</p>
        @endif
    </div>
</div>
@endsection

@extends('layouts.adminlte', ['title' => 'Perfis'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Perfis de Acesso</h3>
        <div class="card-tools">
            <a href="{{ route('roles.create') }}" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Novo
            </a>
        </div>
    </div>
    <div class="card-body">
        @php $isSuperAdmin = auth()->user()?->isSuperAdmin(); @endphp
        @if($roles->count() > 0)
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Descrição</th>
                    <th>Usuários</th>
                    <th style="width: 130px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($roles as $role)
                <tr>
                    <td><strong>{{ $role->name }}</strong></td>
                    <td>{{ strip_tags($role->description) ?: 'Sem descrição' }}</td>
                    <td><span class="badge badge-primary">{{ $role->users_count ?? 0 }}</span></td>
                    <td class="text-nowrap">
                        <a href="{{ route('roles.edit', $role) }}" class="btn btn-action btn-primary" title="Editar">
                            <i class="fas fa-edit"></i>
                        </a>
                        @if($isSuperAdmin && $role->slug !== 'super-admin')
                            <form action="{{ route('roles.destroy', $role) }}"
                                  method="POST"
                                  class="d-inline"
                                  onsubmit="return confirm('Tem certeza que deseja excluir permanentemente o perfil {{ addslashes($role->name) }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="btn btn-action btn-danger"
                                        title="{{ ($role->users_count ?? 0) > 0 ? 'Reatribua os usuários vinculados antes de excluir' : 'Excluir perfil' }}"
                                        {{ ($role->users_count ?? 0) > 0 ? 'disabled' : '' }}>
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <p class="text-center text-muted">Nenhum registro encontrado.</p>
        @endif
    </div>
</div>
@endsection
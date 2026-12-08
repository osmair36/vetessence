@extends('layouts.adminlte', ['title' => 'Usuários'])

@section('content')
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Usuários</h3>
        <div class="card-tools">
            <button onclick="openCreateModal()" class="btn btn-primary btn-sm">
                <i class="fas fa-plus"></i> Novo
            </button>
        </div>
    </div>
    <div class="card-body">
        @php $isSuperAdmin = auth()->user()?->isSuperAdmin(); @endphp
        @if($users->count() > 0)
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Função / Cargo</th>
                    <th>CRMV</th>
                    <th>Perfil de Acesso</th>
                    <th>Status / Acesso</th>
                    <th style="width: 130px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $user)
                <tr>
                    <td>
                        <div class="d-flex align-items-center">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle font-weight-bold text-sm" style="width: 32px; height: 32px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white); color: var(--brand-primary, #455e36);">
                                {{ substr($user->name, 0, 1) }}
                            </div>
                            <div class="ml-2">
                                <span class="font-weight-bold">{{ $user->name }}</span>
                                @if($user->is_veterinarian)
                                    <span class="badge badge-info ml-1">Veterinário(a)</span>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->display_job_title ?? '-' }}</td>
                    <td>{{ $user->formatted_crmv ?? '-' }}</td>
                    <td>{{ $user->role->name ?? '-' }}</td>
                    <td>
                        @if($user->canAuthenticate())
                            <span class="badge badge-success">Ativo (Login)</span>
                        @elseif($user->is_active)
                            <span class="badge badge-warning">Somente Profissional (Sem Login)</span>
                        @else
                            <span class="badge badge-danger">Inativo</span>
                        @endif
                    </td>
                    <td class="text-nowrap">
                        <button onclick="openEditModal({{ $user->id }})" class="btn btn-action btn-primary" title="Editar">
                            <i class="fas fa-edit"></i>
                        </button>
                        @if($isSuperAdmin && auth()->id() !== $user->id)
                            <form action="{{ route('users.destroy', $user) }}"
                                  method="POST"
                                  class="d-inline"
                                  onsubmit="return confirm('Tem certeza que deseja excluir permanentemente o usuário {{ addslashes($user->name) }}? Esta ação não pode ser desfeita.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-action btn-danger" title="Excluir usuário">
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

<!-- User Modal -->
<div class="modal fade" id="userModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle">Novo Usuário</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                @livewire('employee-form', ['context' => 'user'], key('user-form'))
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('livewire:initialized', function() {
        Livewire.on('close-modal', function() { $('#userModal').modal('hide'); });
        Livewire.on('user-saved', function() { location.reload(); });
    });
    function openCreateModal() {
        Livewire.dispatch('resetForm');
        document.getElementById('userModalTitle').textContent = 'Novo Usuário';
        $('#userModal').modal('show');
    }
    function openEditModal(id) {
        Livewire.dispatch('editUser', { id: id });
        document.getElementById('userModalTitle').textContent = 'Editar Usuário';
        $('#userModal').modal('show');
    }
</script>
@endpush

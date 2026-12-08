<div>
    <form wire:submit.prevent="save">
        <div class="form-group">
            <label>Nome *</label>
            <input type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror" required>
            @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
        </div>

        <div class="row">
            <div class="col-md-5">
                <div class="form-group">
                    <label>E-mail *</label>
                    <input type="email" wire:model="email" class="form-control @error('email') is-invalid @enderror" required>
                    @error('email') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Telefone</label>
                    <input type="text" wire:model="phone" class="form-control">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label>CRMV</label>
                    <input type="text" wire:model="crmv" class="form-control @error('crmv') is-invalid @enderror" placeholder="Ex: CRMV-PR 10554">
                    @error('crmv') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        @if($context === 'user')
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Senha {{ $userId ? '(deixe em branco para manter)' : '*' }}</label>
                    <input type="password" wire:model="password" class="form-control @error('password') is-invalid @enderror" {{ $userId ? '' : 'required' }}>
                    @error('password') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Confirmar Senha</label>
                    <input type="password" wire:model="password_confirmation" class="form-control @error('password_confirmation') is-invalid @enderror">
                    @error('password_confirmation') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>
        @else
            @unless($userId)
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    O funcionário receberá um e-mail para definir a própria senha.
                </div>
            @endunless
        @endif

        <div class="form-group">
            <label>Função / Cargo <small class="text-muted">(na empresa)</small></label>
            <input type="text" wire:model="job_title" class="form-control @error('job_title') is-invalid @enderror" maxlength="120" placeholder="Ex.: Médico(a) Veterinário(a), Recepcionista, Auxiliar, Tosador(a), Gerente...">
            <small class="form-text text-muted">Descreve o cargo ou função desempenhada na clínica (não altera as permissões de acesso do Perfil).</small>
            @error('job_title') <span class="invalid-feedback">{{ $message }}</span> @enderror
        </div>

        @if($context === 'user')
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Perfil de Acesso <small class="text-muted">(Permissões no sistema)</small></label>
                    <select wire:model="role_id" class="form-control @error('role_id') is-invalid @enderror">
                        <option value="">Nenhum</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}">{{ $role->name }}</option>
                        @endforeach
                    </select>
                    @error('role_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Unidade</label>
                    <select wire:model="branch_id" class="form-control @error('branch_id') is-invalid @enderror">
                        <option value="">Todas as unidades</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                    @error('branch_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>
        @else
        <div class="form-group">
            <label>Unidade</label>
            <select wire:model="branch_id" class="form-control @error('branch_id') is-invalid @enderror">
                <option value="">Todas as unidades</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                @endforeach
            </select>
            @error('branch_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
        </div>
        @endif

        @if($context === 'employee')
        <hr>
        <h6>Dados Funcionais</h6>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Departamento</label>
                    <select wire:model.live="department_id" class="form-control @error('department_id') is-invalid @enderror">
                        <option value="">Nenhum</option>
                        @foreach($departments as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('department_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Cargo</label>
                    <select wire:model="position_id" class="form-control @error('position_id') is-invalid @enderror">
                        <option value="">Nenhum</option>
                        @foreach($positions as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('position_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Data de Admissão</label>
                    <input type="date" wire:model="hire_date" class="form-control @error('hire_date') is-invalid @enderror">
                    @error('hire_date') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Tipo de Contrato</label>
                    <select wire:model="contract_type" class="form-control @error('contract_type') is-invalid @enderror">
                        <option value="">Nenhum</option>
                        @foreach($contractTypes as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('contract_type') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>
        @endif

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <div class="custom-control custom-switch mt-3">
                        <input type="checkbox" wire:model="is_active" class="custom-control-input" id="empIsActive">
                        <label class="custom-control-label" for="empIsActive">Ativo</label>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <div class="custom-control custom-switch mt-3">
                        <input type="checkbox" wire:model="is_veterinarian" class="custom-control-input" id="empIsVet">
                        <label class="custom-control-label" for="empIsVet">Veterinário(a)</label>
                    </div>
                </div>
            </div>
            @if($context === 'user')
            <div class="col-md-4">
                <div class="form-group">
                    <div class="custom-control custom-switch mt-3">
                        <input type="checkbox" wire:model="can_login" class="custom-control-input" id="empCanLogin">
                        <label class="custom-control-label" for="empCanLogin">Permitir Login</label>
                    </div>
                </div>
            </div>
            @endif
        </div>

        <div class="text-right">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar</button>
        </div>
    </form>
</div>

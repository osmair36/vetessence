<div>
    <form wire:submit.prevent="save">
        <div class="form-group">
            <label>Nome *</label>
            <input type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror" required>
            @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>CPF <small class="text-muted">(opcional)</small></label>
                    <input type="text" wire:model="cpf" class="form-control @error('cpf') is-invalid @enderror" placeholder="Opcional">
                    @error('cpf') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Data de Nascimento</label>
                    <input type="date" wire:model="birth_date" class="form-control @error('birth_date') is-invalid @enderror">
                    @error('birth_date') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Telefone *</label>
                    <input type="text" wire:model="phone" class="form-control @error('phone') is-invalid @enderror" required>
                    @error('phone') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>E-mail <small class="text-muted">(opcional)</small></label>
                    <input type="email" wire:model="email" class="form-control @error('email') is-invalid @enderror" placeholder="Opcional">
                    @error('email') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Endereço</label>
                    <input type="text" wire:model="address" class="form-control">
                </div>
            </div>
            <div class="col-md-2">
                <div class="form-group">
                    <label>Número</label>
                    <input type="text" wire:model="number" class="form-control">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Bairro</label>
                    <input type="text" wire:model="neighborhood" class="form-control">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Complemento</label>
            <input type="text" wire:model="complement" class="form-control">
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>CEP</label>
                    <input type="text" wire:model.blur="zipcode" class="form-control" maxlength="10" placeholder="00000-000">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Estado</label>
                    <select wire:model.live="state_id" class="form-control @error('state_id') is-invalid @enderror">
                        <option value="">Selecione...</option>
                        @foreach($states as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('state_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Cidade</label>
                    <select wire:model.live="city_id" class="form-control @error('city_id') is-invalid @enderror" @if(empty($cities)) disabled @endif>
                        <option value="">Selecione...</option>
                        @foreach($cities as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('city_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="form-group mt-2 p-2 border rounded bg-light">
            <label class="mb-1"><i class="fab fa-whatsapp text-success mr-1"></i> Autorização para Mensagens e Lembretes via WhatsApp (LGPD)</label>
            <select wire:model="whatsapp_opt_in" class="form-control mb-2">
                <option value="">Não confirmado (não enviar mensagens automáticas)</option>
                <option value="1">Autorizado pelo tutor (receber lembretes de vacinas e avisos)</option>
                <option value="0">Recusado / Não deseja receber mensagens pelo WhatsApp</option>
            </select>
            <div class="d-flex flex-wrap" style="gap: 16px;">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="tfNotifyEmail" wire:model="notify_email">
                    <label class="custom-control-label small" for="tfNotifyEmail">Aceita avisos por E-mail</label>
                </div>
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="tfNotifySms" wire:model="notify_sms">
                    <label class="custom-control-label small" for="tfNotifySms">Aceita avisos por SMS</label>
                </div>
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="tfNotifyMkt" wire:model="portal_notify_marketing">
                    <label class="custom-control-label small" for="tfNotifyMkt">Aceita comunicações comerciais / campanhas (LGPD)</label>
                </div>
            </div>
            <small class="text-muted d-block mt-1">Preferências e recusas (opt-out) são preservadas em cada edição conforme LGPD.</small>
        </div>

        <div class="text-right">
            <button type="button" class="btn btn-secondary" wire:click="$dispatch('close-modal')">Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar</button>
        </div>
    </form>
</div>

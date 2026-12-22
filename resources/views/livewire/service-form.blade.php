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
                    <label>Categoria</label>
                    <x-tom-select wire="category_id" :value="$category_id">
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </x-tom-select>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Duração (min)</label>
                    <input type="number" wire:model="duration" class="form-control" min="1">
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Preço Base *</label>
            <div class="input-group">
                <div class="input-group-prepend"><span class="input-group-text">R$</span></div>
                <input type="number" wire:model="price" class="form-control @error('price') is-invalid @enderror" step="0.01" min="0" required>
            </div>
            @error('price') <span class="invalid-feedback">{{ $message }}</span> @enderror
        </div>

        {{-- Faixas de Preço por Espécie e Porte (ServicePriceTier) --}}
        <div class="border rounded p-2 mb-3 bg-light">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="mb-0 small font-weight-bold"><i class="fas fa-paw text-success mr-1"></i> Preços por Espécie e Porte (opcional)</label>
                <button type="button" wire:click="addTier" class="btn btn-xs btn-outline-success">
                    <i class="fas fa-plus mr-1"></i> Adicionar Faixa
                </button>
            </div>
            @if(count($tiers) > 0)
                @foreach($tiers as $idx => $tier)
                <div class="row align-items-center mb-1" wire:key="tier-row-{{ $idx }}">
                    <div class="col-4">
                        <select wire:model="tiers.{{ $idx }}.species" class="form-control form-control-sm">
                            <option value="dog">Cão</option>
                            <option value="cat">Gato</option>
                            <option value="bird">Ave</option>
                            <option value="rodent">Roedor</option>
                            <option value="reptile">Réptil</option>
                            <option value="other">Outro</option>
                        </select>
                    </div>
                    <div class="col-4">
                        <select wire:model="tiers.{{ $idx }}.size" class="form-control form-control-sm">
                            <option value="">Qualquer porte</option>
                            <option value="mini">Mini</option>
                            <option value="small">Pequeno</option>
                            <option value="medium">Médio</option>
                            <option value="large">Grande</option>
                            <option value="giant">Gigante</option>
                        </select>
                    </div>
                    <div class="col-3">
                        <input type="number" step="0.01" min="0" wire:model="tiers.{{ $idx }}.price" class="form-control form-control-sm" placeholder="R$">
                    </div>
                    <div class="col-1 text-right">
                        <button type="button" wire:click="removeTier({{ $idx }})" class="btn btn-xs btn-outline-danger" title="Remover">&times;</button>
                    </div>
                </div>
                @endforeach
            @else
                <small class="text-muted">Sem faixas específicas — será utilizado o preço base para todas as espécies e portes.</small>
            @endif
        </div>

        <div class="form-group">
            <label>Descrição</label>
            <textarea wire:model="description" class="wysiwyg form-control @error('description') is-invalid @enderror" rows="2"></textarea>
            @error('description') <span class="invalid-feedback">{{ $message }}</span> @enderror
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" wire:model="is_active" class="custom-control-input" id="svcIsActive">
                        <label class="custom-control-label" for="svcIsActive">Ativo</label>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" wire:model="available_online" class="custom-control-input" id="svcAvailableOnline">
                        <label class="custom-control-label" for="svcAvailableOnline">
                            <i class="fab fa-whatsapp text-success mr-1"></i>Disponibilizar para agendamento pelo WhatsApp
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-right">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar</button>
        </div>
    </form>
</div>

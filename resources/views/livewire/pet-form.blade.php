<div>
    <form wire:submit.prevent="save">
        <div class="form-group text-center">
            @if ($photo)
                <img src="{{ $photo->temporaryUrl() }}" class="rounded-circle mb-2" style="width: 96px; height: 96px; object-fit: cover;" onerror="this.remove()">
            @elseif ($petId && ($existing = \App\Models\Pet::find($petId)) && $existing->photo_url)
                <img src="{{ $existing->photo_url }}" class="rounded-circle mb-2" style="width: 96px; height: 96px; object-fit: cover;">
            @else
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 96px; height: 96px; background: color-mix(in srgb, var(--brand-primary, #455e36) 15%, white);">
                    <i class="fas fa-paw" style="font-size: 2rem; color: var(--brand-primary, #455e36);"></i>
                </div>
            @endif
            <div class="custom-file">
                <input type="file" wire:model="photo" class="custom-file-input" id="petPhoto" accept="image/png,image/jpeg,image/webp">
                <label class="custom-file-label" for="petPhoto">Foto do pet</label>
            </div>
            @error('photo') <span class="text-danger small">{{ $message }}</span> @enderror
        </div>

        <div class="form-group">
            <label>Nome *</label>
            <input type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror" required>
            @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
        </div>

        <div class="form-group">
            <label>Tutor Responsável *</label>
            @if($petId)
                <input type="text" class="form-control-plaintext font-weight-bold" value="{{ $tutorName }}" readonly>
                <input type="hidden" wire:model="tutor_id">
            @else
                @if($tutor_id)
                    <div class="d-flex align-items-center justify-content-between p-2 border rounded bg-light mb-1">
                        <div>
                            <i class="fas fa-user-check text-success mr-2"></i>
                            <strong>{{ $tutorName }}</strong>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearTutor">
                            <i class="fas fa-times mr-1"></i> Trocar
                        </button>
                    </div>
                    <input type="hidden" wire:model="tutor_id">
                @else
                    <div class="input-group mb-1">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                        </div>
                        <input type="text"
                               wire:model.live.debounce.300ms="tutorSearch"
                               class="form-control @error('tutor_id') is-invalid @enderror"
                               placeholder="Buscar tutor por nome, CPF ou telefone...">
                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-primary" onclick="openNewTutorModal()" title="Novo Tutor">
                                <i class="fas fa-plus"></i> Novo
                            </button>
                        </div>
                    </div>
                    @if(isset($tutorResults) && count($tutorResults) > 0)
                        <div class="list-group border rounded shadow-sm mb-2" style="max-height: 200px; overflow-y: auto;">
                            @foreach($tutorResults as $t)
                                <button type="button"
                                        wire:click="selectTutor({{ $t->id }}, '{{ addslashes($t->name) }}')"
                                        class="list-group-item list-group-item-action py-2 px-3 d-flex justify-content-between align-items-center">
                                    <span><strong>{{ $t->name }}</strong></span>
                                    <small class="text-muted">{{ $t->cpf ? 'CPF: ' . $t->cpf : ($t->phone ?? '') }}</small>
                                </button>
                            @endforeach
                        </div>
                    @elseif(!empty($tutorSearch))
                        <div class="text-muted small p-2 border rounded bg-light mb-2">
                            <i class="fas fa-info-circle mr-1"></i> Nenhum tutor encontrado com esse termo. Clique em <strong>Novo</strong> para cadastrar.
                        </div>
                    @endif
                @endif
            @endif
            @error('tutor_id') <span class="text-danger small d-block mt-1">{{ $message }}</span> @enderror
        </div>

        <div id="tutorOverlay" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; z-index:1055;">
            <div style="position:absolute; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,.5);" onclick="closeTutorOverlay()"></div>
            <div class="modal-dialog modal-dialog-centered" role="document" style="pointer-events:auto;">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Novo Tutor</h5>
                        <button type="button" class="close" onclick="closeTutorOverlay()">&times;</button>
                    </div>
                    <div class="modal-body">
                        @livewire('tutor-form', key('tutor-form-pet'))
                    </div>
                </div>
            </div>
        </div>

        <script>
        document.addEventListener('livewire:initialized', function() {
            Livewire.on('close-modal', function() { closeTutorOverlay(); });
            Livewire.on('tutor-saved', function() { location.reload(); });
        });
        function openNewTutorModal() {
            document.getElementById('tutorOverlay').style.display = 'block';
            document.body.classList.add('overflow-hidden');
        }
        function closeTutorOverlay() {
            document.getElementById('tutorOverlay').style.display = 'none';
            document.body.classList.remove('overflow-hidden');
        }
        </script>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Espécie *</label>
                    <select wire:model.live="species" wire:change="onSpeciesChange" class="form-control @error('species') is-invalid @enderror" required>
                        <option value="">Selecione...</option>
                        @foreach($speciesOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('species') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Gênero *</label>
                    <select wire:model="gender" class="form-control @error('gender') is-invalid @enderror" required>
                        <option value="">Selecione...</option>
                        <option value="male">Macho</option>
                        <option value="female">Fêmea</option>
                    </select>
                    @error('gender') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Raça</label>
                    <select wire:model.live="breed_default_id" class="form-control">
                        <option value="">Selecione a Raça...</option>
                        @foreach($breeds as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                        <option value="other">Outra / Não listada (digitar manualmente)...</option>
                    </select>
                </div>
            </div>
            @if($breed_default_id === 'other')
            <div class="col-md-6">
                <div class="form-group">
                    <label>Nome da Raça Personalizada *</label>
                    <input type="text" wire:model="breed" class="form-control" placeholder="Digite o nome da raça...">
                </div>
            </div>
            @else
            <div class="col-md-6">
                <div class="form-group">
                    <label>Porte</label>
                    <select wire:model="size" class="form-control">
                        <option value="small">Pequeno</option>
                        <option value="medium">Médio</option>
                        <option value="large">Grande</option>
                        <option value="giant">Gigante</option>
                    </select>
                </div>
            </div>
            @endif
        </div>
        @if($breed_default_id === 'other')
        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Porte</label>
                    <select wire:model="size" class="form-control">
                        <option value="small">Pequeno</option>
                        <option value="medium">Médio</option>
                        <option value="large">Grande</option>
                        <option value="giant">Gigante</option>
                    </select>
                </div>
            </div>
        </div>
        @endif

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Data de Nascimento</label>
                    <input type="date" wire:model="birth_date" class="form-control">
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Peso (kg)</label>
                    <input type="number" wire:model="weight" step="0.001" min="0" placeholder="Ex: 0,250" class="form-control @error('weight') is-invalid @enderror">
                    <small class="form-text text-muted">Use até 3 casas decimais (ex.: 0,250 kg para 250 gramas).</small>
                    @error('weight') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Cor/Pelagem</label>
                    <input type="text" wire:model="color" class="form-control">
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Microchip</label>
                    <input type="text" wire:model="microchip" class="form-control" placeholder="Nº do microchip">
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Data do Microchip</label>
                    <input type="date" wire:model="microchip_date" class="form-control">
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>RG Animal</label>
                    <input type="text" wire:model="rg_number" class="form-control" placeholder="Registro Geral do Animal">
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group p-2 rounded border bg-light">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" wire:model="is_neutered" class="custom-control-input" id="petIsNeutered">
                        <label class="custom-control-label font-weight-bold text-dark" for="petIsNeutered">
                            <i class="fas fa-cut text-info mr-1"></i> Animal Castrado
                        </label>
                    </div>
                    <small class="text-muted d-block mt-1">Marque se o animal já foi castrado/esterilizado.</small>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group p-2 rounded border bg-light">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" wire:model="is_aggressive" class="custom-control-input" id="petIsAggressive">
                        <label class="custom-control-label font-weight-bold text-danger" for="petIsAggressive">
                            <i class="fas fa-exclamation-triangle text-danger mr-1"></i> Animal Bravo / Cuidado no Manejo
                        </label>
                    </div>
                    <small class="text-muted d-block mt-1">Exibe alerta de segurança destacado na ficha clínica.</small>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label><i class="fas fa-notes-medical text-danger mr-1"></i> Patologias / Condições Pré-existentes</label>
                    <input type="text" wire:model="pathologies" class="form-control" placeholder="Ex: Cardiopata, Atópico/Alérgico, Diabético, Renal...">
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label><i class="fas fa-syringe text-primary mr-1"></i> Cirurgias Prévias</label>
                    <input type="text" wire:model="surgical_history" class="form-control" placeholder="Ex: Castração em 2023, Ortopédica em membro pélvico...">
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Órgão Emissor RG</label>
                    <input type="text" wire:model="rg_issuer" class="form-control" placeholder="Ex: CFMV">
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Observações</label>
                    <textarea wire:model="notes" class="wysiwyg form-control @error('notes') is-invalid @enderror" rows="2"></textarea>
                    @error('notes') <span class="invalid-feedback">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="text-right">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar</button>
        </div>
    </form>
</div>

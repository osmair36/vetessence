@extends('layouts.adminlte', ['title' => 'Novo Termo de Consentimento'])

@section('content')
@php
    $prePetId = old('pet_id', $selectedPetId ?? request('pet_id'));
    $defaultVetId = old('veterinarian_id', auth()->user()?->is_veterinarian ? auth()->id() : '');
    $backUrl = safe_return_to(old('return_to', $returnTo ?? request('return_to')), route('consent-forms.index'), $prePetId ? (int) $prePetId : null);
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-file-signature mr-1"></i> Emitir Novo Termo de Consentimento</h3>
        <div class="card-tools">
            @can('admin')
                <a href="{{ route('consent-templates.index') }}" class="btn btn-outline-info btn-sm mr-1">
                    <i class="fas fa-cog"></i> Gerenciar Modelos
                </a>
            @endcan
            <a href="{{ $backUrl }}" class="btn btn-default btn-sm">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>
    <form action="{{ route('consent-forms.store') }}" method="POST">
        @csrf
        <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo ?? request('return_to')) }}">
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="pet_id">Animal *</label>
                        <x-tom-select name="pet_id" id="pet_id" :value="$prePetId" required>
                            @foreach($pets as $pet)
                                <option value="{{ $pet->id }}" {{ $prePetId == $pet->id ? 'selected' : '' }}>
                                    {{ $pet->name }} - {{ $pet->tutors->first()->name ?? 'Sem tutor' }}
                                </option>
                            @endforeach
                        </x-tom-select>
                        @error('pet_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="consent_template_id">Modelo de Termo (reutilizável)</label>
                        <x-tom-select name="consent_template_id" id="consent_template_id" :value="old('consent_template_id')">
                            @foreach($templates as $template)
                                <option value="{{ $template->id }}" {{ old('consent_template_id') == $template->id ? 'selected' : '' }}>
                                    {{ $template->name }} ({{ ucfirst($template->category ?? 'Geral') }})
                                </option>
                            @endforeach
                        </x-tom-select>
                        <small class="form-text text-muted">Ao escolher o modelo e o animal, as variáveis são preenchidas automaticamente com os dados atuais.</small>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label for="client_name">Nome do Tutor (para assinatura) *</label>
                        <input type="text" name="client_name" id="client_name" class="form-control @error('client_name') is-invalid @enderror" value="{{ old('client_name') }}" required>
                        @error('client_name')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="client_document">CPF/RG do Tutor</label>
                        <input type="text" name="client_document" id="client_document" class="form-control @error('client_document') is-invalid @enderror" value="{{ old('client_document') }}">
                        @error('client_document')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="veterinarian_id">Veterinário Responsável *</label>
                        <x-tom-select name="veterinarian_id" id="veterinarian_id" :value="$defaultVetId" required>
                            @foreach($veterinarians as $vet)
                                <option value="{{ $vet->id }}" {{ $defaultVetId == $vet->id ? 'selected' : '' }}>
                                    {{ $vet->name }}@if($vet->crmv) — CRMV {{ $vet->crmv }}@endif
                                </option>
                            @endforeach
                        </x-tom-select>
                        @error('veterinarian_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="witness_id">Testemunha</label>
                        <x-tom-select name="witness_id" id="witness_id" :value="old('witness_id')">
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" {{ old('witness_id') == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                            @endforeach
                        </x-tom-select>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="signed_content" class="mb-0">Conteúdo do Termo (editável para este atendimento)</label>
                    <div>
                        <button type="button" class="btn btn-xs btn-outline-secondary mr-1" id="btnReapplyTemplate" title="Recarregar texto do modelo com os dados atuais">
                            <i class="fas fa-sync-alt mr-1"></i> Recarregar Modelo
                        </button>
                        <button type="button" class="btn btn-xs btn-outline-info" id="btnToggleConsentPreview">
                            <i class="fas fa-eye mr-1"></i> Pré-visualizar
                        </button>
                    </div>
                </div>
                <textarea name="signed_content" id="signed_content" data-editor-height="340" rows="10" class="wysiwyg form-control @error('signed_content') is-invalid @enderror">{!! old('signed_content') !!}</textarea>
                <small class="text-muted">O texto salvo aqui fica registrado de forma independente: alterações futuras no modelo não modificarão este termo.</small>
                @error('signed_content')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
            </div>

            <div id="consentPreviewBox" class="card border-info mb-3" style="display: none;">
                <div class="card-header bg-light py-2">
                    <strong><i class="fas fa-file-alt text-info mr-1"></i> Pré-visualização Fiel do Documento</strong>
                </div>
                <div class="card-body" id="consentPreviewBody" style="line-height: 1.65; text-align: justify;"></div>
            </div>

            <div class="form-group">
                <label for="notes">Observações Complementares</label>
                <textarea name="notes" id="notes" data-editor-height="150" rows="2" class="wysiwyg form-control @error('notes') is-invalid @enderror">{!! old('notes') !!}</textarea>
            </div>

            <div class="form-group mb-0">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" name="mark_signed" id="mark_signed" class="custom-control-input" value="1" {{ old('mark_signed') ? 'checked' : '' }}>
                    <label class="custom-control-label" for="mark_signed"><strong>Marcar como já assinado</strong> (trava o texto contra edições futuras)</label>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancelar</a>
            <div>
                <button type="submit" name="open_print" value="1" class="btn btn-outline-primary mr-1">
                    <i class="fas fa-print mr-1"></i> Salvar e Imprimir
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save mr-1"></i> Salvar Termo
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const petsData = @json($pets->keyBy('id'));
    const previewUrl = @json(route('consent-forms.render-preview'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const templateSelect = document.getElementById('consent_template_id');
    const petSelect = document.getElementById('pet_id');
    const vetSelect = document.getElementById('veterinarian_id');
    const nameInput = document.getElementById('client_name');
    const docInput = document.getElementById('client_document');

    function setEditorContent(html) {
        const ed = (typeof tinymce !== 'undefined') ? tinymce.get('signed_content') : null;
        if (ed) {
            ed.setContent(html || '');
            tinymce.triggerSave();
        } else {
            const ta = document.getElementById('signed_content');
            if (ta) ta.value = html || '';
        }
    }

    function getEditorContent() {
        const ed = (typeof tinymce !== 'undefined') ? tinymce.get('signed_content') : null;
        return ed ? ed.getContent() : (document.getElementById('signed_content')?.value || '');
    }

    function updateTutorData(pId) {
        if (petsData[pId] && petsData[pId].tutors && petsData[pId].tutors.length > 0) {
            const tutor = petsData[pId].tutors[0];
            if (nameInput) nameInput.value = tutor.name || '';
            if (docInput) docInput.value = tutor.cpf || tutor.rg || '';
        }
    }

    async function loadResolvedTemplate() {
        const templateId = templateSelect ? templateSelect.value : '';
        if (!templateId) return;
        try {
            const resp = await fetch(previewUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    template_id: templateId,
                    pet_id: petSelect?.value || null,
                    veterinarian_id: vetSelect?.value || null,
                    client_name: nameInput?.value || null,
                    client_document: docInput?.value || null
                })
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (data.content !== undefined) {
                setEditorContent(data.content);
            }
        } catch (err) {
            console.warn('Falha ao carregar pré-visualização do modelo:', err);
        }
    }

    if (templateSelect) {
        templateSelect.addEventListener('change', loadResolvedTemplate);
    }
    if (petSelect) {
        petSelect.addEventListener('change', function() {
            updateTutorData(this.value);
            if (templateSelect && templateSelect.value) {
                loadResolvedTemplate();
            }
        });
        if (petSelect.value && (!nameInput || !nameInput.value)) {
            updateTutorData(petSelect.value);
        }
    }
    const btnReapply = document.getElementById('btnReapplyTemplate');
    if (btnReapply) {
        btnReapply.addEventListener('click', loadResolvedTemplate);
    }

    const btnPrev = document.getElementById('btnToggleConsentPreview');
    const prevBox = document.getElementById('consentPreviewBox');
    const prevBody = document.getElementById('consentPreviewBody');
    if (btnPrev && prevBox && prevBody) {
        btnPrev.addEventListener('click', function() {
            prevBody.innerHTML = getEditorContent() || '<em class="text-muted">Nenhum conteúdo preenchido.</em>';
            prevBox.style.display = prevBox.style.display === 'none' ? 'block' : 'none';
        });
    }
});
</script>
@endpush

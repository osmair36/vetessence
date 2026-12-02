<div class="row">
    <div class="col-md-6">
        <div class="form-group">
            <label for="name">Nome do Modelo *</label>
            <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                   value="{{ old('name', $consentTemplate->name ?? '') }}" required placeholder="Ex: Termo de Autorização Cirúrgica">
            @error('name')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label for="category">Categoria</label>
            <select name="category" id="category" class="form-control @error('category') is-invalid @enderror">
                @php
                    $cat = old('category', $consentTemplate->category ?? 'geral');
                    $categories = ['geral' => 'Geral', 'cirurgia' => 'Cirurgia / Anestesia', 'internacao' => 'Internação', 'vacinacao' => 'Vacinação', 'banho_tosa' => 'Banho & Tosa', 'eutanasia' => 'Eutanásia', 'viagem' => 'Declaração / Viagem', 'exames' => 'Exames / Procedimentos'];
                @endphp
                @foreach($categories as $key => $label)
                    <option value="{{ $key }}" {{ $cat === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            @error('category')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>
    <div class="col-md-2 d-flex align-items-end">
        <div class="form-group mb-2">
            <div class="custom-control custom-switch">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="custom-control-input" id="tpl_is_active"
                       {{ old('is_active', $consentTemplate->is_active ?? true) ? 'checked' : '' }}>
                <label class="custom-control-label" for="tpl_is_active">Ativo</label>
            </div>
        </div>
    </div>
</div>

<div class="form-group">
    <label for="description">Descrição resumida (opcional)</label>
    <input type="text" name="description" id="description" class="form-control @error('description') is-invalid @enderror"
           value="{{ old('description', strip_tags((string) ($consentTemplate->description ?? ''))) }}"
           placeholder="Breve descrição de quando utilizar este modelo">
    @error('description')<span class="invalid-feedback">{{ $message }}</span>@enderror
</div>

<div class="form-group">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <label for="template_content_editor" class="mb-0">Conteúdo do Termo *</label>
        <button type="button" class="btn btn-xs btn-outline-info" id="btnTogglePreviewTpl">
            <i class="fas fa-eye mr-1"></i> Pré-visualizar documento
        </button>
    </div>

    <div class="border rounded p-2 mb-2 bg-light">
        <small class="text-muted d-block mb-1"><strong>Variáveis disponíveis</strong> (clique para inserir no texto na posição do cursor):</small>
        <div class="d-flex flex-wrap" style="gap: 4px;">
            @foreach(($variables ?? []) as $varCode => $varLabel)
                <button type="button" class="btn btn-xs btn-outline-secondary insert-var-btn" data-var="{{ $varCode }}" title="{{ $varLabel }}">
                    <code>{{ $varCode }}</code>
                </button>
            @endforeach
        </div>
    </div>

    <textarea name="content" id="template_content_editor" data-editor-height="380" rows="12"
              class="wysiwyg form-control @error('content') is-invalid @enderror">{!! old('content', $consentTemplate->content ?? '') !!}</textarea>
    @error('content')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
</div>

<div id="templateLivePreviewBox" class="card border-info mt-3" style="display: none;">
    <div class="card-header bg-light py-2">
        <strong><i class="fas fa-file-alt mr-1 text-info"></i> Pré-visualização do Conteúdo Formatado</strong>
    </div>
    <div class="card-body" id="templateLivePreviewBody" style="font-size: 14px; line-height: 1.6; text-align: justify;"></div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.insert-var-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const variable = btn.dataset.var || '';
            const ed = (typeof tinymce !== 'undefined') ? tinymce.get('template_content_editor') : null;
            if (ed) {
                ed.focus();
                ed.insertContent(variable);
                tinymce.triggerSave();
            } else {
                const ta = document.getElementById('template_content_editor');
                if (ta) {
                    const start = ta.selectionStart || ta.value.length;
                    ta.value = ta.value.slice(0, start) + variable + ta.value.slice(ta.selectionEnd || start);
                    ta.focus();
                }
            }
        });
    });

    const btnPreview = document.getElementById('btnTogglePreviewTpl');
    const previewBox = document.getElementById('templateLivePreviewBox');
    const previewBody = document.getElementById('templateLivePreviewBody');
    if (btnPreview && previewBox && previewBody) {
        btnPreview.addEventListener('click', function() {
            const ed = (typeof tinymce !== 'undefined') ? tinymce.get('template_content_editor') : null;
            const html = ed ? ed.getContent() : (document.getElementById('template_content_editor')?.value || '');
            previewBody.innerHTML = html || '<em class="text-muted">Nenhum conteúdo inserido.</em>';
            previewBox.style.display = previewBox.style.display === 'none' ? 'block' : 'none';
        });
    }
});
</script>
@endpush

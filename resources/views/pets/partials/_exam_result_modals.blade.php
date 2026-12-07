@php
    $maxSizeMb = (int) config('exam_attachments.max_size_mb', 20);
    $maxFiles = (int) config('exam_attachments.max_files_per_upload', 5);
    $examSuggestions = (array) config('exam_attachments.common_suggestions', []);
    $existingExamsList = collect();
    foreach (($pet->laboratoryOrders ?? collect()) as $lo) {
        $existingExamsList->push([
            'key' => 'laboratory_order:' . $lo->id,
            'type' => 'laboratory_order',
            'id' => $lo->id,
            'label' => $lo->order_number . ' — ' . ($lo->tests->pluck('test_name')->join(', ') ?: 'Solicitação Lab.') . ' (' . ($lo->order_date?->format('d/m/Y') ?? '-') . ')',
            'name' => $lo->tests->pluck('test_name')->join(', ') ?: $lo->order_number,
            'category' => 'laboratory',
            'date' => $lo->order_date?->format('Y-m-d') ?? date('Y-m-d'),
            'lab' => $lo->lab_name ?? '',
            'vet_id' => $lo->vet_id ?? '',
        ]);
    }
    foreach (($pet->imagingExams ?? collect()) as $ie) {
        $existingExamsList->push([
            'key' => 'imaging_exam:' . $ie->id,
            'type' => 'imaging_exam',
            'id' => $ie->id,
            'label' => $ie->exam_number . ' — ' . $ie->exam_type . ($ie->region ? ' (' . $ie->region . ')' : '') . ' (' . ($ie->exam_date?->format('d/m/Y') ?? '-') . ')',
            'name' => $ie->exam_type . ($ie->region ? ' — ' . $ie->region : ''),
            'category' => 'imaging',
            'date' => $ie->exam_date?->format('Y-m-d') ?? date('Y-m-d'),
            'lab' => '',
            'vet_id' => $ie->vet_id ?? '',
        ]);
    }
    foreach (($pet->exams ?? collect()) as $ex) {
        $existingExamsList->push([
            'key' => 'exam:' . $ex->id,
            'type' => 'exam',
            'id' => $ex->id,
            'label' => 'EXM-' . str_pad((string) $ex->id, 4, '0', STR_PAD_LEFT) . ' — ' . ($ex->type ?: 'Exame') . ' (' . ($ex->requested_date?->format('d/m/Y') ?? '-') . ')',
            'name' => $ex->type ?: 'Exame',
            'category' => 'laboratory',
            'date' => $ex->requested_date?->format('Y-m-d') ?? date('Y-m-d'),
            'lab' => $ex->lab_name ?? '',
            'vet_id' => $ex->vet_id ?? '',
        ]);
    }
@endphp

<datalist id="exam_name_suggestions">
    @foreach($examSuggestions as $sug)
        <option value="{{ $sug }}">
    @endforeach
</datalist>

{{-- 1. MODAL: + ANEXAR RESULTADO DE EXAME (Cenário A e Cenário B) --}}
@can('exam-results.create')
<div class="modal fade" id="attachExamResultModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <form action="{{ route('pets.exam-results.store', $pet) }}" method="POST" enctype="multipart/form-data" class="modal-content" id="attachExamResultForm">
            @csrf
            <input type="hidden" name="return_to" value="pet">
            <input type="hidden" name="submission_token" value="{{ $examSubmissionToken ?? \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="linked_exam_type" id="aer_linked_type" value="">
            <input type="hidden" name="linked_exam_id" id="aer_linked_id" value="">

            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-file-upload mr-2"></i>Anexar Resultado de Exame (PDF)</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border py-2 mb-3 d-flex justify-content-between align-items-center flex-wrap">
                    <div>
                        <i class="fas fa-paw text-primary mr-1"></i>
                        <strong>Paciente:</strong> {{ $pet->name }}
                        <span class="text-muted small">({{ $pet->species_label }}@if($pet->breed) • {{ $pet->breed }}@endif)</span>
                    </div>
                    <small class="text-muted"><i class="fas fa-lock mr-1"></i>Armazenamento privado • Somente PDF (máx. {{ $maxSizeMb }} MB/arquivo)</small>
                </div>

                @if($existingExamsList->count() > 0)
                <div class="form-group">
                    <label class="small font-weight-bold text-uppercase text-muted">Origem do Exame</label>
                    <div class="btn-group btn-group-toggle d-flex" data-toggle="buttons">
                        <label class="btn btn-outline-secondary btn-sm active flex-fill" id="aer_mode_external_lbl">
                            <input type="radio" name="aer_mode" id="aer_mode_external" value="external" checked onchange="toggleExamOriginMode('external')">
                            <i class="fas fa-hospital-alt mr-1"></i> Exame Externo / Novo Registro
                        </label>
                        <label class="btn btn-outline-primary btn-sm flex-fill" id="aer_mode_existing_lbl">
                            <input type="radio" name="aer_mode" id="aer_mode_existing" value="existing" onchange="toggleExamOriginMode('existing')">
                            <i class="fas fa-link mr-1"></i> Vincular a Exame Já Cadastrado ({{ $existingExamsList->count() }})
                        </label>
                    </div>
                </div>

                <div class="form-group" id="aer_existing_select_box" style="display: none;">
                    <label for="aer_existing_selector">Selecionar Solicitação / Exame Cadastrado *</label>
                    <select id="aer_existing_selector" class="form-control form-control-sm" onchange="applyLinkedExamSelection(this)">
                        <option value="">— Selecione um exame já cadastrado deste animal —</option>
                        @foreach($existingExamsList as $item)
                            <option value="{{ $item['key'] }}"
                                    data-type="{{ $item['type'] }}"
                                    data-id="{{ $item['id'] }}"
                                    data-name="{{ $item['name'] }}"
                                    data-category="{{ $item['category'] }}"
                                    data-date="{{ $item['date'] }}"
                                    data-lab="{{ $item['lab'] }}"
                                    data-vet="{{ $item['vet_id'] }}">
                                {{ $item['label'] }}
                            </option>
                        @endforeach
                    </select>
                    <small class="form-text text-muted">Os PDFs serão vinculados ao exame existente sem criar registros duplicados.</small>
                </div>
                @endif

                <div class="row">
                    <div class="col-md-7">
                        <div class="form-group">
                            <label for="aer_exam_name">Nome do Exame *</label>
                            <input type="text" name="exam_name" id="aer_exam_name" list="exam_name_suggestions" class="form-control" placeholder="Ex: Hemograma Completo, Ultrassonografia Abdominal..." required>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="form-group">
                            <label for="aer_category">Categoria *</label>
                            <select name="category" id="aer_category" class="form-control" required>
                                @foreach(\App\Models\PetExamResult::CATEGORIES as $cKey => $cLabel)
                                    <option value="{{ $cKey }}">{{ $cLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="aer_exam_date">Data do Exame *</label>
                            <input type="date" name="exam_date" id="aer_exam_date" value="{{ date('Y-m-d') }}" class="form-control" required>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="aer_result_date">Data do Resultado <small class="text-muted">(opcional)</small></label>
                            <input type="date" name="result_date" id="aer_result_date" value="{{ date('Y-m-d') }}" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="aer_laboratory_name">Laboratório / Prestador</label>
                            <input type="text" name="laboratory_name" id="aer_laboratory_name" class="form-control" placeholder="Ex: LabVet, Clínica Imagem...">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="aer_vet_id">Veterinário Solicitante <small class="text-muted">(opcional)</small></label>
                            <select name="requesting_vet_id" id="aer_vet_id" class="form-control">
                                <option value="">— Não informado —</option>
                                @foreach(($veterinarians ?? []) as $vet)
                                    <option value="{{ $vet->id }}">{{ $vet->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="aer_file_description">Identificação do(s) PDF(s) <small class="text-muted">(opcional)</small></label>
                            <input type="text" name="file_description" id="aer_file_description" class="form-control" placeholder="Ex: Laudo principal, Imagens complementares...">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="aer_files">Arquivo(s) PDF do Resultado *</label>
                    <div class="border rounded p-3 bg-light">
                        <input type="file" name="files[]" id="aer_files" accept="application/pdf,.pdf" multiple required class="form-control-file" onchange="validateSelectedPdfs(this, 'aer_files_preview', 'aer_files_error')">
                        <small class="form-text text-muted mt-1">
                            Aceita somente arquivos <strong>.PDF</strong> (até <strong>{{ $maxFiles }}</strong> arquivo(s) por envio, máx. <strong>{{ $maxSizeMb }} MB</strong> cada).
                        </small>
                        <div id="aer_files_error" class="text-danger small font-weight-bold mt-2" style="display: none;"></div>
                        <div id="aer_files_preview" class="mt-2 small"></div>
                    </div>
                </div>

                <div class="form-group mb-0">
                    <label for="aer_notes">Descrição / Observações <small class="text-muted">(opcional)</small></label>
                    <textarea name="notes" id="aer_notes" rows="2" class="form-control" placeholder="Observações clínicas relevantes sobre o resultado..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success" id="aer_submit_btn">
                    <i class="fas fa-save mr-1"></i> Salvar e Anexar PDF
                </button>
            </div>
        </form>
    </div>
</div>

{{-- 2. MODAL: ANEXAR PDF COMPLEMENTAR --}}
<div class="modal fade" id="attachMorePdfModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form action="" method="POST" enctype="multipart/form-data" class="modal-content" id="attachMorePdfForm">
            @csrf
            <input type="hidden" name="return_to" value="pet">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-paperclip mr-1"></i> Anexar PDF Complementar</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Exame: <strong id="amp_exam_name"></strong></p>
                <div class="form-group">
                    <label>Descrição do documento complementar <small class="text-muted">(opcional)</small></label>
                    <input type="text" name="file_description" class="form-control form-control-sm" placeholder="Ex: Imagens complementares, Adendo do laudo...">
                </div>
                <div class="form-group mb-0">
                    <label>Selecionar arquivo(s) PDF *</label>
                    <input type="file" name="files[]" accept="application/pdf,.pdf" multiple required class="form-control-file" onchange="validateSelectedPdfs(this, 'amp_files_preview', 'amp_files_error')">
                    <small class="form-text text-muted">Somente PDF, máx. {{ $maxSizeMb }} MB por arquivo.</small>
                    <div id="amp_files_error" class="text-danger small font-weight-bold mt-2" style="display: none;"></div>
                    <div id="amp_files_preview" class="mt-2 small"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-upload mr-1"></i> Anexar</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- 3. MODAL: SUBSTITUIR PDF (COM VERSIONAMENTO) --}}
@can('exam-results.replace')
<div class="modal fade" id="replacePdfModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form action="" method="POST" enctype="multipart/form-data" class="modal-content" id="replacePdfForm">
            @csrf
            <input type="hidden" name="return_to" value="pet">
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="fas fa-sync-alt mr-1"></i> Substituir PDF (Nova Versão)</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border py-2 small">
                    Arquivo atual: <strong id="rep_old_name"></strong> (<span id="rep_old_ver"></span>).<br>
                    <span class="text-muted">A versão anterior será preservada integralmente no histórico de versões.</span>
                </div>
                <div class="form-group">
                    <label>Novo arquivo PDF *</label>
                    <input type="file" name="file" accept="application/pdf,.pdf" required class="form-control-file" onchange="validateSelectedPdfs(this, 'rep_file_preview', 'rep_file_error')">
                    <div id="rep_file_error" class="text-danger small font-weight-bold mt-2" style="display: none;"></div>
                    <div id="rep_file_preview" class="mt-2 small"></div>
                </div>
                <div class="form-group mb-0">
                    <label>Motivo da substituição <small class="text-muted">(opcional)</small></label>
                    <input type="text" name="replacement_reason" class="form-control form-control-sm" placeholder="Ex: Retificação do laboratório, página corrigida...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-warning"><i class="fas fa-sync-alt mr-1"></i> Salvar Nova Versão</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- 4. MODAL: EDITAR DADOS DO EXAME --}}
@can('exam-results.edit')
<div class="modal fade" id="editExamResultModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <form action="" method="POST" class="modal-content" id="editExamResultForm">
            @csrf
            @method('PUT')
            <input type="hidden" name="return_to" value="pet">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-edit mr-1"></i> Editar Dados do Exame</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-7">
                        <div class="form-group">
                            <label>Nome do Exame *</label>
                            <input type="text" name="exam_name" id="eer_exam_name" list="exam_name_suggestions" class="form-control" required>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="form-group">
                            <label>Categoria *</label>
                            <select name="category" id="eer_category" class="form-control" required>
                                @foreach(\App\Models\PetExamResult::CATEGORIES as $cKey => $cLabel)
                                    <option value="{{ $cKey }}">{{ $cLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Data do Exame *</label>
                            <input type="date" name="exam_date" id="eer_exam_date" class="form-control" required>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Data do Resultado</label>
                            <input type="date" name="result_date" id="eer_result_date" class="form-control">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Laboratório</label>
                            <input type="text" name="laboratory_name" id="eer_laboratory_name" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label>Veterinário Solicitante</label>
                    <select name="requesting_vet_id" id="eer_vet_id" class="form-control">
                        <option value="">— Não informado —</option>
                        @foreach(($veterinarians ?? []) as $vet)
                            <option value="{{ $vet->id }}">{{ $vet->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label>Observações</label>
                    <textarea name="notes" id="eer_notes" rows="2" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Salvar Alterações</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- 5. MODAL: CONFIRMAR ARQUIVAMENTO DE ANEXO --}}
@can('exam-results.delete')
<div class="modal fade" id="archiveAttachmentModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form action="" method="POST" class="modal-content" id="archiveAttachmentForm">
            @csrf
            @method('DELETE')
            <input type="hidden" name="return_to" value="pet">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-trash-alt mr-1"></i> Arquivar / Remover Anexo PDF</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="small">Deseja arquivar o arquivo <strong id="arch_att_name"></strong>?</p>
                <p class="small text-muted">O exame original permanecerá íntegro e a operação ficará registrada na auditoria do sistema.</p>
                <div class="form-group mb-0">
                    <label class="small">Motivo do arquivamento (opcional)</label>
                    <input type="text" name="archived_reason" class="form-control form-control-sm" placeholder="Ex: Arquivo enviado no paciente errado, duplicado...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger"><i class="fas fa-trash-alt mr-1"></i> Confirmar Arquivamento</button>
            </div>
        </form>
    </div>
</div>
@endcan

{{-- 6. MODAL: HISTÓRICO DE VERSÕES E AUDITORIA --}}
<div class="modal fade" id="examHistoryModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="fas fa-history mr-1"></i> Histórico de Versões e Auditoria — <span id="eh_exam_title"></span></h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body" id="eh_modal_body">
                <div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Carregando histórico...</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

{{-- 7. MODAL: VISUALIZADOR INTEGRADO DE PDF --}}
<div class="modal fade" id="pdfViewerModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document" style="max-width: 92vw;">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h5 class="modal-title text-truncate" style="max-width: 60%;">
                    <i class="fas fa-file-pdf text-danger mr-2"></i>
                    <span id="pvm_title">Visualizar Resultado de Exame</span>
                </h5>
                <div class="d-flex align-items-center" style="gap: 6px;">
                    <button type="button" class="btn btn-sm btn-success" onclick="printIntegratedPdf()">
                        <i class="fas fa-print mr-1"></i> Imprimir
                    </button>
                    <a href="#" id="pvm_download_btn" class="btn btn-sm btn-primary">
                        <i class="fas fa-download mr-1"></i> Baixar
                    </a>
                    <a href="#" id="pvm_newtab_btn" target="_blank" class="btn btn-sm btn-outline-light" title="Abrir em nova aba (ideal para celular/tablet)">
                        <i class="fas fa-external-link-alt mr-1"></i> Nova Aba
                    </a>
                    <button type="button" class="close text-white ml-2" data-dismiss="modal">&times;</button>
                </div>
            </div>
            <div class="modal-body p-0 bg-secondary" style="height: 78vh;">
                <iframe id="pdfViewerFrame" src="about:blank" style="width: 100%; height: 100%; border: none;" title="Visualizador de PDF"></iframe>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <small class="text-muted">Caso o visualizador não carregue em dispositivos móveis, utilize <strong>Nova Aba</strong> ou <strong>Baixar</strong>.</small>
                <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function() {
    var MAX_PDF_BYTES = {{ $maxSizeMb * 1024 * 1024 }};
    var MAX_PDF_MB = {{ $maxSizeMb }};
    var MAX_PDF_FILES = {{ $maxFiles }};

    window.toggleExamOriginMode = function(mode) {
        var box = document.getElementById('aer_existing_select_box');
        var lType = document.getElementById('aer_linked_type');
        var lId = document.getElementById('aer_linked_id');
        var selector = document.getElementById('aer_existing_selector');
        if (mode === 'existing') {
            if (box) box.style.display = 'block';
        } else {
            if (box) box.style.display = 'none';
            if (lType) lType.value = '';
            if (lId) lId.value = '';
            if (selector) selector.value = '';
        }
    };

    window.applyLinkedExamSelection = function(sel) {
        var opt = sel.options[sel.selectedIndex];
        var lType = document.getElementById('aer_linked_type');
        var lId = document.getElementById('aer_linked_id');
        if (!opt || !opt.value) {
            if (lType) lType.value = '';
            if (lId) lId.value = '';
            return;
        }
        if (lType) lType.value = opt.dataset.type || '';
        if (lId) lId.value = opt.dataset.id || '';
        if (opt.dataset.name) document.getElementById('aer_exam_name').value = opt.dataset.name;
        if (opt.dataset.category) document.getElementById('aer_category').value = opt.dataset.category;
        if (opt.dataset.date) document.getElementById('aer_exam_date').value = opt.dataset.date;
        if (opt.dataset.lab) document.getElementById('aer_laboratory_name').value = opt.dataset.lab;
        if (opt.dataset.vet) document.getElementById('aer_vet_id').value = opt.dataset.vet;
    };

    window.openAttachExamModal = function(linkedType, linkedId, examName, category, examDate, labName, vetId) {
        var form = document.getElementById('attachExamResultForm');
        if (!form) return;
        form.reset();
        document.getElementById('aer_files_preview').innerHTML = '';
        document.getElementById('aer_files_error').style.display = 'none';

        var submitBtn = document.getElementById('aer_submit_btn');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-save mr-1"></i> Salvar e Anexar PDF';
        }

        if (linkedType && linkedId) {
            var extRadio = document.getElementById('aer_mode_existing');
            if (extRadio) {
                extRadio.checked = true;
                document.getElementById('aer_mode_existing_lbl')?.classList.add('active');
                document.getElementById('aer_mode_external_lbl')?.classList.remove('active');
            }
            toggleExamOriginMode('existing');
            document.getElementById('aer_linked_type').value = linkedType;
            document.getElementById('aer_linked_id').value = linkedId;
            var sel = document.getElementById('aer_existing_selector');
            if (sel) sel.value = linkedType + ':' + linkedId;
            if (examName) document.getElementById('aer_exam_name').value = examName;
            if (category) document.getElementById('aer_category').value = category;
            if (examDate) document.getElementById('aer_exam_date').value = examDate;
            if (labName) document.getElementById('aer_laboratory_name').value = labName;
            if (vetId) document.getElementById('aer_vet_id').value = vetId;
        } else {
            var radioExt = document.getElementById('aer_mode_external');
            if (radioExt) {
                radioExt.checked = true;
                document.getElementById('aer_mode_external_lbl')?.classList.add('active');
                document.getElementById('aer_mode_existing_lbl')?.classList.remove('active');
            }
            toggleExamOriginMode('external');
        }
        $('#attachExamResultModal').modal('show');
    };

    window.validateSelectedPdfs = function(input, previewId, errorId) {
        var preview = document.getElementById(previewId);
        var errorEl = document.getElementById(errorId);
        var files = Array.from(input.files || []);
        var errors = [];
        var badges = [];

        if (files.length > MAX_PDF_FILES) {
            errors.push('Selecione no máximo ' + MAX_PDF_FILES + ' arquivos PDF por envio.');
        }

        files.forEach(function(f) {
            var lower = (f.name || '').toLowerCase();
            if (!lower.endsWith('.pdf')) {
                errors.push('Arquivo inválido (somente PDF): ' + f.name);
            } else if (f.size === 0) {
                errors.push('Arquivo vazio ou corrompido: ' + f.name);
            } else if (f.size > MAX_PDF_BYTES) {
                errors.push('Arquivo acima do limite de ' + MAX_PDF_MB + ' MB: ' + f.name + ' (' + (f.size / 1048576).toFixed(2) + ' MB)');
            } else {
                badges.push('<span class="badge badge-light border mr-1 mb-1"><i class="fas fa-file-pdf text-danger mr-1"></i>' + escapeText(f.name) + ' (' + (f.size / 1024).toFixed(0) + ' KB)</span>');
            }
        });

        if (errors.length > 0) {
            errorEl.innerHTML = errors.join('<br>');
            errorEl.style.display = 'block';
            preview.innerHTML = '';
            input.value = '';
        } else {
            errorEl.style.display = 'none';
            preview.innerHTML = badges.join(' ');
        }
    };

    function escapeText(str) {
        var d = document.createElement('div');
        d.textContent = str || '';
        return d.innerHTML;
    }

    // Proteção contra duplo clique no envio
    var attachForm = document.getElementById('attachExamResultForm');
    if (attachForm) {
        attachForm.addEventListener('submit', function() {
            var btn = document.getElementById('aer_submit_btn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Enviando PDF(s)...';
            }
        });
    }

    window.openAttachMoreModal = function(url, examName) {
        var form = document.getElementById('attachMorePdfForm');
        if (!form) return;
        form.action = url;
        form.reset();
        document.getElementById('amp_exam_name').textContent = examName || '';
        document.getElementById('amp_files_preview').innerHTML = '';
        document.getElementById('amp_files_error').style.display = 'none';
        $('#attachMorePdfModal').modal('show');
    };

    window.openReplacePdfModal = function(url, oldName, oldVer) {
        var form = document.getElementById('replacePdfForm');
        if (!form) return;
        form.action = url;
        form.reset();
        document.getElementById('rep_old_name').textContent = oldName || '';
        document.getElementById('rep_old_ver').textContent = oldVer || 'v1';
        document.getElementById('rep_file_preview').innerHTML = '';
        document.getElementById('rep_file_error').style.display = 'none';
        $('#replacePdfModal').modal('show');
    };

    window.openEditExamResultModal = function(data) {
        var form = document.getElementById('editExamResultForm');
        if (!form || !data) return;
        form.action = data.url;
        document.getElementById('eer_exam_name').value = data.exam_name || '';
        document.getElementById('eer_category').value = data.category || 'laboratory';
        document.getElementById('eer_exam_date').value = data.exam_date || '';
        document.getElementById('eer_result_date').value = data.result_date || '';
        document.getElementById('eer_laboratory_name').value = data.laboratory_name || '';
        document.getElementById('eer_vet_id').value = data.requesting_vet_id || '';
        document.getElementById('eer_notes').value = data.notes || '';
        $('#editExamResultModal').modal('show');
    };

    window.openArchiveAttachmentModal = function(url, attName) {
        var form = document.getElementById('archiveAttachmentForm');
        if (!form) return;
        form.action = url;
        form.reset();
        document.getElementById('arch_att_name').textContent = attName || '';
        $('#archiveAttachmentModal').modal('show');
    };

    window.openPdfViewerModal = function(streamUrl, downloadUrl, viewerUrl, title) {
        document.getElementById('pvm_title').textContent = title || 'Resultado de Exame (PDF)';
        document.getElementById('pvm_download_btn').href = downloadUrl;
        document.getElementById('pvm_newtab_btn').href = viewerUrl;
        document.getElementById('pdfViewerFrame').src = streamUrl;
        $('#pdfViewerModal').modal('show');
    };

    $('#pdfViewerModal').on('hidden.bs.modal', function() {
        document.getElementById('pdfViewerFrame').src = 'about:blank';
    });

    window.printIntegratedPdf = function() {
        var iframe = document.getElementById('pdfViewerFrame');
        try {
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
                return;
            }
        } catch (e) {}
        var newTab = document.getElementById('pvm_newtab_btn');
        if (newTab && newTab.href) {
            window.open(newTab.href + '?print=1', '_blank');
        }
    };

    window.openExamHistoryModal = function(historyUrl) {
        var body = document.getElementById('eh_modal_body');
        document.getElementById('eh_exam_title').textContent = '...';
        body.innerHTML = '<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Carregando histórico...</div>';
        $('#examHistoryModal').modal('show');

        fetch(historyUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.ok ? r.json() : Promise.reject(r); })
            .then(function(data) {
                document.getElementById('eh_exam_title').textContent = data.exam_name || '';
                var html = '<h6 class="font-weight-bold"><i class="fas fa-file-pdf text-danger mr-1"></i> Versões e Anexos</h6>';
                if (data.attachments && data.attachments.length > 0) {
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered mb-3"><thead><tr><th>Versão</th><th>Arquivo</th><th>Situação</th><th>Enviado por / Data</th><th>Motivo / Obs.</th><th>Ação</th></tr></thead><tbody>';
                    data.attachments.forEach(function(a) {
                        var badge = a.is_archived
                            ? '<span class="badge badge-danger">Arquivado</span>'
                            : (a.is_current ? '<span class="badge badge-success">Atual</span>' : '<span class="badge badge-secondary">Substituído</span>');
                        var reason = a.archived_reason || a.replacement_reason || a.description || '—';
                        var actions = a.viewer_url
                            ? '<a href="' + a.viewer_url + '" target="_blank" class="btn btn-xs btn-outline-primary"><i class="fas fa-eye"></i></a>'
                            : '<span class="text-muted small">—</span>';
                        html += '<tr><td><strong>' + escapeText(a.version) + '</strong></td><td>' + escapeText(a.original_name) + ' <small class="text-muted">(' + escapeText(a.formatted_size) + ')</small></td><td>' + badge + '</td><td>' + escapeText(a.uploader) + '<br><small class="text-muted">' + escapeText(a.created_at) + '</small></td><td class="small">' + escapeText(reason) + '</td><td>' + actions + '</td></tr>';
                    });
                    html += '</tbody></table></div>';
                } else {
                    html += '<p class="text-muted small">Nenhum anexo registrado.</p>';
                }

                html += '<h6 class="font-weight-bold mt-2"><i class="fas fa-shield-alt text-info mr-1"></i> Registro de Auditoria</h6>';
                if (data.audit_logs && data.audit_logs.length > 0) {
                    html += '<div class="table-responsive"><table class="table table-sm table-striped mb-0"><thead><tr><th>Data / Hora</th><th>Ação</th><th>Usuário</th><th>Detalhe</th></tr></thead><tbody>';
                    data.audit_logs.forEach(function(l) {
                        html += '<tr><td class="small text-nowrap">' + escapeText(l.date) + '</td><td class="small font-weight-bold">' + escapeText(l.action) + '</td><td class="small">' + escapeText(l.user) + '</td><td class="small text-muted">' + escapeText(l.details) + '</td></tr>';
                    });
                    html += '</tbody></table></div>';
                } else {
                    html += '<p class="text-muted small mb-0">Nenhum evento de auditoria registrado.</p>';
                }
                body.innerHTML = html;
            })
            .catch(function() {
                body.innerHTML = '<div class="alert alert-danger mb-0">Não foi possível carregar o histórico deste exame.</div>';
            });
    };
})();
</script>
@endpush

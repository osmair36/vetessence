@php
    $linkedPet = $pet ?? null;
    $linkedResult = $examResult ?? null;
    $linkedAttachments = $linkedResult?->currentAttachments ?? collect();
    $maxSizeMb = (int) config('exam_attachments.max_size_mb', 20);
@endphp

@if($linkedPet && (auth()->user()?->can('exam-results.view') || auth()->user()?->can('exam-results.create')))
<hr>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap" style="gap: 6px;">
    <h5 class="mb-0">
        <i class="fas fa-file-pdf text-danger mr-1"></i>
        Resultados / Laudos em PDF Anexados ({{ $linkedAttachments->count() }})
    </h5>
    @can('exam-results.create')
    <button type="button" class="btn btn-sm btn-success" data-toggle="modal" data-target="#linkedExamUploadModal">
        <i class="fas fa-file-upload mr-1"></i> + Anexar Resultado PDF
    </button>
    @endcan
</div>

@if($linkedAttachments->count() > 0)
    <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
            <thead class="thead-light">
                <tr>
                    <th>Arquivo PDF</th>
                    <th>Versão</th>
                    <th>Tamanho</th>
                    <th>Enviado por / Data</th>
                    <th style="width: 140px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                @foreach($linkedAttachments as $att)
                <tr>
                    <td class="align-middle">
                        <a href="{{ route('pets.exam-results.attachments.viewer', [$linkedPet, $att]) }}" class="font-weight-bold text-danger">
                            <i class="fas fa-file-pdf mr-1"></i>{{ $att->original_name }}
                        </a>
                        @if($att->description)
                            <br><small class="text-muted">{{ $att->description }}</small>
                        @endif
                    </td>
                    <td class="align-middle"><span class="badge badge-light border">{{ $att->version_label }}</span></td>
                    <td class="align-middle">{{ $att->formatted_size }}</td>
                    <td class="align-middle small">{{ $att->uploader?->name ?? '-' }} — {{ $att->created_at?->format('d/m/Y H:i') }}</td>
                    <td class="align-middle text-nowrap">
                        <a href="{{ route('pets.exam-results.attachments.viewer', [$linkedPet, $att]) }}" class="btn btn-xs btn-outline-primary" title="Visualizar"><i class="fas fa-eye"></i></a>
                        @can('exam-results.download')
                        <a href="{{ route('pets.exam-results.attachments.download', [$linkedPet, $att]) }}" class="btn btn-xs btn-outline-success" title="Baixar"><i class="fas fa-download"></i></a>
                        @endcan
                        <a href="{{ route('pets.exam-results.attachments.viewer', [$linkedPet, $att]) }}?print=1" target="_blank" class="btn btn-xs btn-outline-secondary" title="Imprimir"><i class="fas fa-print"></i></a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    <p class="text-muted small mb-0">Nenhum resultado em PDF anexado a este exame ainda. Os arquivos anexados aqui aparecem automaticamente na ficha do paciente.</p>
@endif

@can('exam-results.create')
<div class="modal fade" id="linkedExamUploadModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form action="{{ route('pets.exam-results.store', $linkedPet) }}" method="POST" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="linked_exam_type" value="{{ $linkedType }}">
            <input type="hidden" name="linked_exam_id" value="{{ $linkedId }}">
            <input type="hidden" name="return_to" value="{{ $returnUrl ?? url()->current() }}">
            <input type="hidden" name="submission_token" value="{{ \Illuminate\Support\Str::uuid() }}">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-file-upload mr-1"></i> Anexar Resultado PDF ao Exame</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Laboratório / Prestador <small class="text-muted">(opcional)</small></label>
                    <input type="text" name="laboratory_name" value="{{ $defaultLab ?? '' }}" class="form-control form-control-sm" placeholder="Nome do laboratório">
                </div>
                <div class="form-group">
                    <label>Data do Resultado <small class="text-muted">(opcional)</small></label>
                    <input type="date" name="result_date" value="{{ date('Y-m-d') }}" class="form-control form-control-sm">
                </div>
                <div class="form-group">
                    <label>Identificação do(s) documento(s) <small class="text-muted">(opcional)</small></label>
                    <input type="text" name="file_description" class="form-control form-control-sm" placeholder="Ex: Laudo principal, Imagens complementares...">
                </div>
                <div class="form-group mb-0">
                    <label>Arquivo(s) PDF *</label>
                    <input type="file" name="files[]" accept="application/pdf,.pdf" multiple required class="form-control-file">
                    <small class="form-text text-muted">Somente PDF (máx. {{ $maxSizeMb }} MB cada). O arquivo será salvo em armazenamento privado e aparecerá também na ficha do paciente.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-save mr-1"></i> Anexar PDF</button>
            </div>
        </form>
    </div>
</div>
@endcan
@endif

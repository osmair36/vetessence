@php
    $canViewResults = auth()->user()?->can('exam-results.view') ?? false;
    $canCreateResults = auth()->user()?->can('exam-results.create') ?? false;
    $canEditResults = auth()->user()?->can('exam-results.edit') ?? false;
    $canReplacePdf = auth()->user()?->can('exam-results.replace') ?? false;
    $canDeleteResults = auth()->user()?->can('exam-results.delete') ?? false;
    $canDownloadPdf = auth()->user()?->can('exam-results.download') ?? false;

    $resultsCollection = $examResults ?? collect();
    $resultsTotalCount = $examResultsTotal ?? ($resultsCollection instanceof \Illuminate\Pagination\AbstractPaginator ? $resultsCollection->total() : $resultsCollection->count());
    $labOrders = $pet->laboratoryOrders?->sortByDesc('order_date')->sortByDesc('id') ?? collect();
    $imgExams = $pet->imagingExams?->sortByDesc('exam_date')->sortByDesc('id') ?? collect();
    $legacyExams = $pet->exams?->sortByDesc('requested_date')->sortByDesc('id') ?? collect();
    $hasExamFilter = request()->hasAny(['exam_search', 'exam_category', 'exam_from', 'exam_to', 'exam_has_pdf', 'exam_sort'])
        && collect(request()->only(['exam_search', 'exam_category', 'exam_from', 'exam_to', 'exam_has_pdf']))->filter(fn($v) => $v !== null && $v !== '')->isNotEmpty();
    $currentSort = request('exam_sort', 'desc') === 'asc' ? 'asc' : 'desc';
    $toggleSortQuery = array_merge(request()->query(), ['exam_sort' => $currentSort === 'desc' ? 'asc' : 'desc']);
@endphp

<div class="card card-outline card-primary mt-3" id="card-exames">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 6px;">
        <h5 class="mb-0">
            <i class="fas fa-file-medical-alt mr-2 text-primary"></i>
            <strong>Exames e Resultados</strong>
            <span class="badge badge-primary ml-1">{{ $resultsTotalCount }}</span>
            @if($labOrders->count() > 0)
                <span class="badge badge-light border ml-1" title="Solicitações de exames emitidas">{{ $labOrders->count() }} pedido(s)</span>
            @endif
        </h5>
        <div class="d-flex flex-wrap align-items-center" style="gap: 6px;">
            @if($canCreateResults)
                <button type="button" class="btn btn-sm btn-success font-weight-bold" onclick="openAttachExamModal()">
                    <i class="fas fa-file-upload mr-1"></i> + Anexar Resultado de Exame
                </button>
            @endif
            @can('laboratorio')
                <a href="{{ route('laboratory-orders.create') }}?pet_id={{ $pet->id }}&return_to=pet" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-plus mr-1"></i> Novo Pedido
                </a>
            @endcan
        </div>
    </div>

    <div class="card-body p-0">
        @if($errors->has('files') || $errors->has('file') || $errors->has('exam_name') || $errors->has('exam_date') || $errors->has('linked_exam_id'))
            <div class="alert alert-danger m-3 mb-0 py-2">
                <strong><i class="fas fa-exclamation-triangle mr-1"></i> Não foi possível salvar o resultado do exame:</strong>
                <ul class="mb-0 pl-3 mt-1 small">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($canViewResults)
            {{-- Barra de Pesquisa, Filtros e Ordenação --}}
            <form method="GET" action="{{ route('pets.show', $pet) }}#card-exames" class="px-3 py-2 border-bottom bg-light">
                <div class="row align-items-end">
                    <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                        <label class="small text-muted mb-0">Buscar exame, lab. ou PDF</label>
                        <input type="text" name="exam_search" value="{{ request('exam_search') }}" class="form-control form-control-sm" placeholder="Ex: Hemograma, Ultrassom...">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2 mb-md-0">
                        <label class="small text-muted mb-0">Categoria</label>
                        <select name="exam_category" class="form-control form-control-sm">
                            <option value="">Todas</option>
                            @foreach(\App\Models\PetExamResult::CATEGORIES as $cKey => $cLabel)
                                <option value="{{ $cKey }}" {{ request('exam_category') === $cKey ? 'selected' : '' }}>{{ $cLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 col-6 mb-2 mb-md-0">
                        <label class="small text-muted mb-0">De</label>
                        <input type="date" name="exam_from" value="{{ request('exam_from') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2 col-6 mb-2 mb-md-0">
                        <label class="small text-muted mb-0">Até</label>
                        <input type="date" name="exam_to" value="{{ request('exam_to') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3 col-12 d-flex align-items-center justify-content-md-end flex-wrap" style="gap: 4px;">
                        <select name="exam_has_pdf" class="form-control form-control-sm" style="width: auto;">
                            <option value="">PDF: Todos</option>
                            <option value="1" {{ request('exam_has_pdf') === '1' ? 'selected' : '' }}>Com PDF</option>
                            <option value="0" {{ request('exam_has_pdf') === '0' ? 'selected' : '' }}>Sem PDF</option>
                        </select>
                        <input type="hidden" name="exam_sort" value="{{ $currentSort }}">
                        <button type="submit" class="btn btn-sm btn-primary" title="Filtrar exames"><i class="fas fa-search"></i></button>
                        <a href="{{ route('pets.show', array_merge(['pet' => $pet], $toggleSortQuery)) }}#card-exames"
                           class="btn btn-sm btn-outline-secondary"
                           title="Alternar ordenação por data ({{ $currentSort === 'desc' ? 'atualmente mais recentes primeiro' : 'atualmente mais antigos primeiro' }})">
                            <i class="fas fa-sort-amount-{{ $currentSort === 'desc' ? 'down' : 'up' }}"></i>
                        </a>
                        @if($hasExamFilter)
                            <a href="{{ route('pets.show', $pet) }}#card-exames" class="btn btn-sm btn-outline-danger" title="Limpar filtros"><i class="fas fa-times"></i></a>
                        @endif
                    </div>
                </div>
            </form>

            {{-- Listagem principal de Exames e Resultados com PDFs --}}
            @if($resultsCollection->count() > 0)
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-sm mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th style="width: 95px;">Data Exame</th>
                            <th>Nome do Exame</th>
                            <th style="width: 115px;">Categoria</th>
                            <th>Laboratório</th>
                            <th style="width: 95px;">Data Result.</th>
                            <th>Arquivo(s) PDF</th>
                            <th>Responsável</th>
                            <th style="width: 125px;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($resultsCollection as $res)
                        <tr>
                            <td class="align-middle text-nowrap">
                                <strong>{{ $res->exam_date?->format('d/m/Y') ?? '-' }}</strong>
                            </td>
                            <td class="align-middle">
                                <strong>{{ $res->exam_name }}</strong>
                                @if($res->is_external)
                                    <span class="badge badge-secondary ml-1" title="Exame realizado fora da clínica">Externo</span>
                                @elseif($res->linked_reference_code)
                                    @if($res->linked_show_url)
                                        <a href="{{ $res->linked_show_url }}" class="badge badge-light border ml-1" title="Abrir exame original vinculado">{{ $res->linked_reference_code }}</a>
                                    @else
                                        <span class="badge badge-light border ml-1">{{ $res->linked_reference_code }}</span>
                                    @endif
                                @endif
                                @if($res->requestingVet)
                                    <br><small class="text-muted"><i class="fas fa-user-md mr-1"></i>Solic.: {{ $res->requestingVet->name }}</small>
                                @endif
                                @if($res->notes)
                                    <br><small class="text-muted">{{ Str::limit(strip_tags($res->notes), 85) }}</small>
                                @endif
                            </td>
                            <td class="align-middle">
                                <span class="badge badge-{{ $res->category_badge }}">{{ $res->category_label }}</span>
                            </td>
                            <td class="align-middle">
                                {{ $res->laboratory_name ?: '—' }}
                            </td>
                            <td class="align-middle text-nowrap">
                                {{ $res->result_date?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="align-middle">
                                @forelse($res->currentAttachments as $att)
                                    <div class="d-flex align-items-center justify-content-between bg-white border rounded px-2 py-1 mb-1" style="gap: 6px;">
                                        <div class="text-truncate" style="max-width: 210px;">
                                            <a href="javascript:void(0)"
                                               onclick="openPdfViewerModal('{{ route('pets.exam-results.attachments.stream', [$pet, $att]) }}', '{{ route('pets.exam-results.attachments.download', [$pet, $att]) }}', '{{ route('pets.exam-results.attachments.viewer', [$pet, $att]) }}', '{{ addslashes($att->original_name) }}')"
                                               class="font-weight-bold text-danger"
                                               title="{{ $att->original_name }} ({{ $att->formatted_size }})">
                                                <i class="fas fa-file-pdf mr-1"></i>{{ $att->original_name }}
                                            </a>
                                            <span class="badge badge-light border ml-1">{{ $att->version_label }}</span>
                                            <small class="text-muted ml-1">({{ $att->formatted_size }})</small>
                                            @if($att->description)
                                                <div class="small text-muted text-truncate">{{ $att->description }}</div>
                                            @endif
                                        </div>
                                        <div class="text-nowrap">
                                            <button type="button"
                                                    onclick="openPdfViewerModal('{{ route('pets.exam-results.attachments.stream', [$pet, $att]) }}', '{{ route('pets.exam-results.attachments.download', [$pet, $att]) }}', '{{ route('pets.exam-results.attachments.viewer', [$pet, $att]) }}', '{{ addslashes($att->original_name) }}')"
                                                    class="btn btn-xs btn-outline-primary" title="Visualizar PDF">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            @if($canDownloadPdf)
                                            <a href="{{ route('pets.exam-results.attachments.download', [$pet, $att]) }}" class="btn btn-xs btn-outline-success" title="Baixar PDF">
                                                <i class="fas fa-download"></i>
                                            </a>
                                            @endif
                                            <a href="{{ route('pets.exam-results.attachments.viewer', [$pet, $att]) }}?print=1" target="_blank" class="btn btn-xs btn-outline-secondary" title="Abrir / Imprimir PDF">
                                                <i class="fas fa-print"></i>
                                            </a>
                                            @if($canReplacePdf)
                                            <button type="button"
                                                    onclick="openReplacePdfModal('{{ route('pets.exam-results.attachments.replace', [$pet, $att]) }}', '{{ addslashes($att->original_name) }}', '{{ $att->version_label }}')"
                                                    class="btn btn-xs btn-outline-warning" title="Substituir PDF (mantém versão anterior)">
                                                <i class="fas fa-sync-alt"></i>
                                            </button>
                                            @endif
                                            @if($canDeleteResults)
                                            <button type="button"
                                                    onclick="openArchiveAttachmentModal('{{ route('pets.exam-results.attachments.archive', [$pet, $att]) }}', '{{ addslashes($att->original_name) }}')"
                                                    class="btn btn-xs btn-outline-danger" title="Arquivar/Remover Anexo">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <span class="text-muted small">Nenhum PDF ativo</span>
                                @endforelse
                            </td>
                            <td class="align-middle small">
                                {{ $res->creator?->name ?? $res->currentAttachments->first()?->uploader?->name ?? '-' }}
                                <br><span class="text-muted">{{ $res->created_at?->format('d/m/Y') }}</span>
                            </td>
                            <td class="align-middle text-nowrap">
                                @if($canCreateResults)
                                <button type="button"
                                        onclick="openAttachMoreModal('{{ route('pets.exam-results.attach-more', [$pet, $res]) }}', '{{ addslashes($res->exam_name) }}')"
                                        class="btn btn-action btn-success" title="Anexar PDF complementar">
                                    <i class="fas fa-paperclip"></i>
                                </button>
                                @endif
                                @if($canEditResults)
                                <button type="button"
                                        onclick="openEditExamResultModal({{ json_encode([
                                            'url' => route('pets.exam-results.update', [$pet, $res]),
                                            'exam_name' => $res->exam_name,
                                            'category' => $res->category,
                                            'exam_date' => $res->exam_date?->format('Y-m-d'),
                                            'result_date' => $res->result_date?->format('Y-m-d'),
                                            'laboratory_name' => $res->laboratory_name,
                                            'requesting_vet_id' => $res->requesting_vet_id,
                                            'notes' => $res->notes,
                                        ]) }})"
                                        class="btn btn-action btn-primary" title="Editar dados do exame">
                                    <i class="fas fa-edit"></i>
                                </button>
                                @endif
                                <button type="button"
                                        onclick="openExamHistoryModal('{{ route('pets.exam-results.history', [$pet, $res]) }}')"
                                        class="btn btn-action btn-info" title="Histórico de versões e auditoria">
                                    <i class="fas fa-history"></i>
                                </button>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($resultsCollection instanceof \Illuminate\Pagination\AbstractPaginator && $resultsCollection->hasPages())
                <div class="px-3 py-2 border-top d-flex justify-content-end">
                    {{ $resultsCollection->fragment('card-exames')->links() }}
                </div>
            @endif
            @else
                <div class="text-center text-muted py-4 px-3">
                    <i class="fas fa-file-pdf fa-2x mb-2 text-secondary opacity-50"></i>
                    <p class="mb-1">
                        {{ $hasExamFilter ? 'Nenhum resultado de exame encontrado para os filtros selecionados.' : 'Nenhum resultado de exame em PDF anexado para este animal ainda.' }}
                    </p>
                    @if($canCreateResults && !$hasExamFilter)
                        <button type="button" class="btn btn-sm btn-success mt-1" onclick="openAttachExamModal()">
                            <i class="fas fa-file-upload mr-1"></i> Anexar primeiro resultado em PDF
                        </button>
                    @endif
                </div>
            @endif
        @else
            <div class="p-3 text-muted small">Você não possui permissão para visualizar resultados de exames.</div>
        @endif

        {{-- Solicitações de Exames e Exames Internos já cadastrados (com vínculo rápido sem duplicação) --}}
        @if($labOrders->count() > 0 || $imgExams->count() > 0 || $legacyExams->count() > 0)
        <div class="border-top">
            <div class="px-3 py-2 bg-light d-flex justify-content-between align-items-center">
                <strong class="small text-uppercase text-muted">
                    <i class="fas fa-clipboard-list mr-1"></i> Solicitações de Exames e Exames Cadastrados ({{ $labOrders->count() + $imgExams->count() + $legacyExams->count() }})
                </strong>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Pedido / Código</th>
                            <th>Data</th>
                            <th>Exame(s)</th>
                            <th>Veterinário(a)</th>
                            <th>Resultado PDF</th>
                            <th style="width: 205px;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($labOrders as $labOrder)
                        @php $linkedAtts = $labOrder->examResult?->currentAttachments ?? collect(); @endphp
                        <tr>
                            <td class="align-middle">
                                <strong>{{ $labOrder->order_number }}</strong>
                                @if(($labOrder->urgency ?? 'routine') === 'urgent')
                                    <span class="badge badge-danger ml-1">Urgente</span>
                                @endif
                            </td>
                            <td class="align-middle text-nowrap">{{ $labOrder->order_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="align-middle">
                                {{ $labOrder->tests->pluck('test_name')->join(', ') ?: '-' }}
                                @if($labOrder->clinical_indication)
                                    <br><small class="text-muted">{{ Str::limit($labOrder->clinical_indication, 60) }}</small>
                                @endif
                            </td>
                            <td class="align-middle">{{ $labOrder->vet->name ?? '-' }}</td>
                            <td class="align-middle">
                                @if($linkedAtts->count() > 0)
                                    <span class="badge badge-success"><i class="fas fa-file-pdf mr-1"></i>{{ $linkedAtts->count() }} PDF(s)</span>
                                @else
                                    <span class="badge badge-light border text-muted">Sem PDF</span>
                                @endif
                            </td>
                            <td class="align-middle text-nowrap">
                                @if($canCreateResults)
                                    <button type="button"
                                            onclick="openAttachExamModal('laboratory_order', {{ $labOrder->id }}, '{{ addslashes($labOrder->tests->pluck('test_name')->join(', ') ?: $labOrder->order_number) }}', 'laboratory', '{{ $labOrder->order_date?->format('Y-m-d') ?? date('Y-m-d') }}', '{{ addslashes($labOrder->lab_name ?? '') }}', '{{ $labOrder->vet_id ?? '' }}')"
                                            class="btn btn-action btn-outline-success" title="Anexar Resultado PDF a esta solicitação">
                                        <i class="fas fa-file-upload"></i>
                                    </button>
                                @endif
                                <a href="{{ route('laboratory-orders.print', [$labOrder, 'return_to' => 'pet']) }}" target="_blank" class="btn btn-action btn-success" title="Imprimir Pedido"><i class="fas fa-print"></i></a>
                                <a href="{{ route('laboratory-orders.pdf', $labOrder) }}" class="btn btn-action btn-danger" title="Baixar PDF do Pedido"><i class="fas fa-file-pdf"></i></a>
                                <a href="{{ route('laboratory-orders.show', [$labOrder, 'return_to' => 'pet']) }}" class="btn btn-action btn-info" title="Visualizar"><i class="fas fa-eye"></i></a>
                                <a href="{{ route('laboratory-orders.edit', [$labOrder, 'return_to' => 'pet']) }}" class="btn btn-action btn-primary" title="Editar"><i class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                        @endforeach

                        @foreach($imgExams as $imgEx)
                        @php $linkedAtts = $imgEx->examResult?->currentAttachments ?? collect(); @endphp
                        <tr>
                            <td class="align-middle"><strong>{{ $imgEx->exam_number }}</strong> <span class="badge badge-primary">Imagem</span></td>
                            <td class="align-middle text-nowrap">{{ $imgEx->exam_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="align-middle">{{ $imgEx->exam_type }}@if($imgEx->region) — {{ $imgEx->region }}@endif</td>
                            <td class="align-middle">{{ $imgEx->vet->name ?? '-' }}</td>
                            <td class="align-middle">
                                @if($linkedAtts->count() > 0)
                                    <span class="badge badge-success"><i class="fas fa-file-pdf mr-1"></i>{{ $linkedAtts->count() }} PDF(s)</span>
                                @else
                                    <span class="badge badge-light border text-muted">Sem PDF</span>
                                @endif
                            </td>
                            <td class="align-middle text-nowrap">
                                @if($canCreateResults)
                                    <button type="button"
                                            onclick="openAttachExamModal('imaging_exam', {{ $imgEx->id }}, '{{ addslashes($imgEx->exam_type . ($imgEx->region ? ' - ' . $imgEx->region : '')) }}', 'imaging', '{{ $imgEx->exam_date?->format('Y-m-d') ?? date('Y-m-d') }}', '', '{{ $imgEx->vet_id ?? '' }}')"
                                            class="btn btn-action btn-outline-success" title="Anexar Laudo PDF a este exame de imagem">
                                        <i class="fas fa-file-upload"></i>
                                    </button>
                                @endif
                                <a href="{{ route('imaging-exams.show', $imgEx) }}" class="btn btn-action btn-info" title="Visualizar"><i class="fas fa-eye"></i></a>
                            </td>
                        </tr>
                        @endforeach

                        @foreach($legacyExams as $legEx)
                        @php $linkedAtts = $legEx->examResult?->currentAttachments ?? collect(); @endphp
                        <tr>
                            <td class="align-middle"><strong>EXM-{{ str_pad((string) $legEx->id, 4, '0', STR_PAD_LEFT) }}</strong></td>
                            <td class="align-middle text-nowrap">{{ $legEx->requested_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="align-middle">{{ $legEx->type ?: 'Exame' }}</td>
                            <td class="align-middle">{{ $legEx->vet->name ?? '-' }}</td>
                            <td class="align-middle">
                                @if($linkedAtts->count() > 0)
                                    <span class="badge badge-success"><i class="fas fa-file-pdf mr-1"></i>{{ $linkedAtts->count() }} PDF(s)</span>
                                @else
                                    <span class="badge badge-light border text-muted">Sem PDF</span>
                                @endif
                            </td>
                            <td class="align-middle text-nowrap">
                                @if($canCreateResults)
                                    <button type="button"
                                            onclick="openAttachExamModal('exam', {{ $legEx->id }}, '{{ addslashes($legEx->type ?: 'Exame') }}', 'laboratory', '{{ $legEx->requested_date?->format('Y-m-d') ?? date('Y-m-d') }}', '{{ addslashes($legEx->lab_name ?? '') }}', '{{ $legEx->vet_id ?? '' }}')"
                                            class="btn btn-action btn-outline-success" title="Anexar Resultado PDF a este exame">
                                        <i class="fas fa-file-upload"></i>
                                    </button>
                                @endif
                                <a href="{{ route('exams.show', $legEx) }}" class="btn btn-action btn-info" title="Visualizar"><i class="fas fa-eye"></i></a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>
</div>

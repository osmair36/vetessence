@extends('layouts.adminlte', ['title' => 'Biblioteca Clínica e Farmacológica Integrada'])

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:.5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-book-medical text-success mr-1"></i> Biblioteca Clínica, Modelos SOAP e Farmacologia
            </h4>
            <small class="text-muted">Base técnica veterinária com governança editorial, versionamento imutável e aprovação restrita a profissional com CRMV.</small>
        </div>
        <div class="d-flex flex-wrap" style="gap:.4rem;">
            <a href="{{ route('medical-records.create') }}" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-file-medical mr-1"></i> Novo Prontuário
            </a>
            <a href="{{ route('prescriptions.create') }}" class="btn btn-outline-success btn-sm">
                <i class="fas fa-prescription mr-1"></i> Nova Receita
            </a>
            <a href="{{ route('weight-records.index') }}" class="btn btn-outline-info btn-sm">
                <i class="fas fa-weight mr-1"></i> Controle de Peso
            </a>
        </div>
    </div>

    {{-- Abas --}}
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'library' ? 'active font-weight-bold' : '' }}" href="{{ route('clinical-library.index', ['tab' => 'library']) }}">
                <i class="fas fa-book-open mr-1"></i> Biblioteca Clínica ({{ $entries->count() }})
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'templates' ? 'active font-weight-bold' : '' }}" href="{{ route('clinical-library.index', ['tab' => 'templates']) }}">
                <i class="fas fa-notes-medical mr-1"></i> Modelos SOAP ({{ $templates->count() }})
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'pharmacology' ? 'active font-weight-bold' : '' }}" href="{{ route('clinical-library.index', ['tab' => 'pharmacology']) }}">
                <i class="fas fa-pills mr-1"></i> Bulário &amp; Farmacologia ({{ $drugs->count() }})
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'governance' ? 'active font-weight-bold' : '' }}" href="{{ route('clinical-library.index', ['tab' => 'governance']) }}">
                <i class="fas fa-shield-alt mr-1"></i> Governança &amp; Revisões
                @if($pendingReviewCount > 0)
                    <span class="badge badge-warning ml-1">{{ $pendingReviewCount }}</span>
                @endif
            </a>
        </li>
    </ul>

    @php
        $statusBadge = function (string $st): string {
            return match ($st) {
                'approved' => 'badge-success',
                'in_review' => 'badge-info',
                'outdated' => 'badge-warning',
                'archived' => 'badge-dark',
                default => 'badge-secondary',
            };
        };
    @endphp

    {{-- ABA 1: BIBLIOTECA CLÍNICA --}}
    @if($tab === 'library')
        <div class="card card-outline card-success mb-3">
            <div class="card-body py-2">
                <form method="GET" action="{{ route('clinical-library.index') }}" class="form-row align-items-end">
                    <input type="hidden" name="tab" value="library">
                    <div class="form-group col-md-4 mb-2">
                        <label class="small font-weight-bold mb-1">Pesquisar patologia, sinais ou protocolo</label>
                        <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Ex.: Dermatite, Otite, Insuficiência Renal...">
                    </div>
                    <div class="form-group col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Espécie</label>
                        <input type="text" name="species" value="{{ $species }}" class="form-control form-control-sm" placeholder="Cão / Gato">
                    </div>
                    <div class="form-group col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Especialidade</label>
                        <input type="text" name="specialty" value="{{ $specialty }}" class="form-control form-control-sm" placeholder="Dermatologia...">
                    </div>
                    <div class="form-group col-md-2 mb-2">
                        <label class="small font-weight-bold mb-1">Status Editorial</label>
                        <select name="editorial_status" class="form-control form-control-sm">
                            <option value="">Todos</option>
                            @foreach(\App\Models\ClinicalLibraryEntry::STATUS_LABELS as $k => $lbl)
                                <option value="{{ $k }}" {{ $statusFilter === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2 mb-2">
                        <button type="submit" class="btn btn-success btn-sm btn-block"><i class="fas fa-search mr-1"></i> Filtrar</button>
                    </div>
                </form>
            </div>
        </div>

        @can('clinical-library.manage')
        <div class="card card-outline card-primary collapsed-card mb-3">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-plus-circle mr-1"></i> Cadastrar Novo Conteúdo na Biblioteca Clínica (Rascunho)</h3>
                <div class="card-tools">
                    <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('clinical-library.entries.store') }}">
                    @csrf
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>Título / Patologia *</label><input type="text" name="title" class="form-control form-control-sm" required></div>
                        <div class="form-group col-md-2"><label>Espécie *</label><input type="text" name="species" class="form-control form-control-sm" value="Cão e Gato" required></div>
                        <div class="form-group col-md-3"><label>Especialidade *</label><input type="text" name="specialty" class="form-control form-control-sm" value="Clínica Geral" required></div>
                        <div class="form-group col-md-3"><label>Fonte Bibliográfica *</label><input type="text" name="bibliographic_source" class="form-control form-control-sm" placeholder="Ex.: Nelson & Couto 6ª ed." required></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Sinais Clínicos</label><textarea name="clinical_signs" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="form-group col-md-6"><label>Exames Sugeridos</label><textarea name="suggested_exams" rows="2" class="form-control form-control-sm"></textarea></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>Protocolos</label><textarea name="protocols" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="form-group col-md-4"><label>Conduta / Tratamento</label><textarea name="treatment_guidelines" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="form-group col-md-4"><label>Orientações ao Tutor</label><textarea name="tutor_guidance" rows="2" class="form-control form-control-sm"></textarea></div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save mr-1"></i> Salvar em Rascunho (v1)</button>
                </form>
            </div>
        </div>
        @endcan

        @forelse($entries as $entry)
            <div class="card mb-2">
                <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center" style="gap:.4rem;">
                    <div>
                        <strong>{{ $entry->title }}</strong>
                        <span class="badge {{ $statusBadge($entry->editorial_status) }} ml-1">{{ $entry->statusLabel() }}</span>
                        <span class="badge badge-light border ml-1">v{{ $entry->version }}</span>
                        <small class="text-muted ml-2">{{ $entry->species }} · {{ $entry->specialty }}</small>
                    </div>
                    <div class="d-flex flex-wrap" style="gap:.3rem;">
                        @if($entry->editorial_status === 'draft')
                            @can('clinical-library.review')
                                <form method="POST" action="{{ route('clinical-library.governance.review', ['library', $entry->id]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-xs btn-outline-info">Enviar p/ Revisão</button>
                                </form>
                            @endcan
                        @endif
                        @if(in_array($entry->editorial_status, ['draft', 'in_review'], true))
                            @can('clinical-library.approve')
                                <form method="POST" action="{{ route('clinical-library.governance.approve', ['library', $entry->id]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-xs btn-success"><i class="fas fa-check mr-1"></i> Aprovar (CRMV)</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>
                <div class="card-body py-2 small">
                    <div class="row">
                        @if($entry->clinical_signs)<div class="col-md-4 mb-1"><strong>Sinais Clínicos:</strong> {{ $entry->clinical_signs }}</div>@endif
                        @if($entry->suggested_exams)<div class="col-md-4 mb-1"><strong>Exames Sugeridos:</strong> {{ $entry->suggested_exams }}</div>@endif
                        @if($entry->treatment_guidelines)<div class="col-md-4 mb-1"><strong>Conduta / Tratamento:</strong> {{ $entry->treatment_guidelines }}</div>@endif
                    </div>
                    <div class="text-muted mt-1 border-top pt-1">
                        <strong>Fonte:</strong> {{ $entry->bibliographic_source ?: 'Não informada' }}
                        @if($entry->approver)
                            · <strong>Aprovado por:</strong> {{ $entry->approver->name }} ({{ $entry->approver->formatted_crmv ?: 'CRMV' }}) em {{ $entry->approved_at?->format('d/m/Y') }}
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="alert alert-light border text-center text-muted">Nenhum conteúdo clínico cadastrado para os filtros aplicados.</div>
        @endforelse

    {{-- ABA 2: MODELOS SOAP --}}
    @elseif($tab === 'templates')
        @can('attendance-templates.manage')
        <div class="card card-outline card-primary mb-3">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-plus-circle mr-1"></i> Novo Modelo de Atendimento SOAP</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('clinical-library.templates.store') }}">
                    @csrf
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>Nome do Modelo *</label><input type="text" name="name" class="form-control form-control-sm" placeholder="Ex.: Consulta Dermatológica SOAP" required></div>
                        <div class="form-group col-md-3"><label>Especialidade *</label><input type="text" name="specialty" class="form-control form-control-sm" value="Clínica Geral" required></div>
                        <div class="form-group col-md-2"><label>Tipo *</label><input type="text" name="appointment_type" class="form-control form-control-sm" value="consulta" required></div>
                        <div class="form-group col-md-3"><label>Fonte Bibliográfica</label><input type="text" name="bibliographic_source" class="form-control form-control-sm" placeholder="Protocolo interno / RT"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>S — Subjetivo (Anamnese)</label><textarea name="subjective_template" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="form-group col-md-6"><label>O — Objetivo (Exame Físico)</label><textarea name="objective_template" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="form-group col-md-6"><label>A — Avaliação (Suspeitas / Diagnóstico)</label><textarea name="assessment_template" rows="2" class="form-control form-control-sm"></textarea></div>
                        <div class="form-group col-md-6"><label>P — Plano (Exames / Tratamento / Orientações)</label><textarea name="plan_template" rows="2" class="form-control form-control-sm"></textarea></div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save mr-1"></i> Criar Modelo SOAP</button>
                </form>
            </div>
        </div>
        @endcan

        <div class="row">
            @forelse($templates as $tpl)
                <div class="col-lg-6 mb-3">
                    <div class="card h-100">
                        <div class="card-header py-2 d-flex justify-content-between align-items-center">
                            <div>
                                <strong>{{ $tpl->name }}</strong>
                                <span class="badge {{ $statusBadge($tpl->editorial_status) }} ml-1">{{ $tpl->statusLabel() }}</span>
                                <span class="badge badge-light border">v{{ $tpl->version }}</span>
                                <div class="small text-muted">{{ $tpl->specialty }} · {{ $tpl->appointment_type }}</div>
                            </div>
                            @if(in_array($tpl->editorial_status, ['draft', 'in_review'], true))
                                @can('clinical-library.approve')
                                    <form method="POST" action="{{ route('clinical-library.governance.approve', ['template', $tpl->id]) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-success">Aprovar (CRMV)</button>
                                    </form>
                                @endcan
                            @endif
                        </div>
                        <div class="card-body py-2 small">
                            @if($tpl->subjective_template)<div><strong>S:</strong> {{ $tpl->subjective_template }}</div>@endif
                            @if($tpl->objective_template)<div><strong>O:</strong> {{ $tpl->objective_template }}</div>@endif
                            @if($tpl->assessment_template)<div><strong>A:</strong> {{ $tpl->assessment_template }}</div>@endif
                            @if($tpl->plan_template)<div><strong>P:</strong> {{ $tpl->plan_template }}</div>@endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12"><div class="alert alert-light border text-center text-muted">Nenhum modelo SOAP cadastrado.</div></div>
            @endforelse
        </div>

    {{-- ABA 3: BULÁRIO & FARMACOLOGIA --}}
    @elseif($tab === 'pharmacology')
        <div class="mb-3">
            @livewire('dosage-calculator')
        </div>

        @can('clinical-library.manage')
        <div class="card card-outline card-primary collapsed-card mb-3">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-plus-circle mr-1"></i> Cadastrar Fármaco no Bulário Veterinário</h3>
                <div class="card-tools"><button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button></div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('clinical-library.drugs.store') }}">
                    @csrf
                    <div class="form-row">
                        <div class="form-group col-md-3"><label>Fármaco *</label><input type="text" name="drug" class="form-control form-control-sm" required></div>
                        <div class="form-group col-md-2"><label>Espécie *</label><input type="text" name="species" class="form-control form-control-sm" value="Cão" required></div>
                        <div class="form-group col-md-2"><label>Dose Padrão *</label><input type="number" step="0.01" name="dosage_mg_kg" class="form-control form-control-sm" required></div>
                        <div class="form-group col-md-1"><label>Min</label><input type="number" step="0.01" name="min_dosage_mg_kg" class="form-control form-control-sm"></div>
                        <div class="form-group col-md-1"><label>Max</label><input type="number" step="0.01" name="max_dosage_mg_kg" class="form-control form-control-sm"></div>
                        <div class="form-group col-md-1"><label>Unid. *</label><input type="text" name="dose_unit" class="form-control form-control-sm" value="mg/kg" required></div>
                        <div class="form-group col-md-2"><label>Dose Máx (mg)</label><input type="number" step="0.01" name="max_dose" class="form-control form-control-sm"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-2"><label>Via *</label><input type="text" name="route" class="form-control form-control-sm" value="Oral (VO)" required></div>
                        <div class="form-group col-md-2"><label>Frequência</label><input type="text" name="frequency" class="form-control form-control-sm" placeholder="q12h / BID"></div>
                        <div class="form-group col-md-2"><label>Duração</label><input type="text" name="default_duration" class="form-control form-control-sm" placeholder="7 dias"></div>
                        <div class="form-group col-md-6"><label>Fonte Bibliográfica *</label><input type="text" name="bibliographic_source" class="form-control form-control-sm" placeholder="Plumb's Veterinary Drug Handbook" required></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Contraindicações</label><input type="text" name="contraindications" class="form-control form-control-sm"></div>
                        <div class="form-group col-md-6"><label>Avisos de Espécie</label><input type="text" name="species_warnings" class="form-control form-control-sm"></div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save mr-1"></i> Cadastrar em Rascunho</button>
                </form>
            </div>
        </div>
        @endcan

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title mb-0"><i class="fas fa-pills mr-1"></i> Bulário Veterinário ({{ $drugs->count() }} registros · {{ $interactionsCount }} interações ativas)</h3>
                <a href="{{ route('drug-interactions.index') }}" class="btn btn-xs btn-outline-warning">Ver Interações Medicamentosas</a>
            </div>
            <div class="card-body table-responsive p-0">
                <table class="table table-sm table-striped table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Fármaco</th>
                            <th>Espécie</th>
                            <th>Dose / Faixa</th>
                            <th>Dose Máx.</th>
                            <th>Via / Freq.</th>
                            <th>Status Editorial</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($drugs as $d)
                            <tr>
                                <td>
                                    <strong>{{ $d->drug }}</strong>
                                    @if($d->bibliographic_source)<small class="text-muted d-block">{{ $d->bibliographic_source }}</small>@endif
                                </td>
                                <td>{{ $d->species }}</td>
                                <td>
                                    {{ $d->dosage_mg_kg }} {{ $d->dose_unit ?: 'mg/kg' }}
                                    @if($d->min_dosage_mg_kg && $d->max_dosage_mg_kg)
                                        <small class="text-muted d-block">({{ $d->min_dosage_mg_kg }}–{{ $d->max_dosage_mg_kg }})</small>
                                    @endif
                                </td>
                                <td>{{ $d->max_dose ? $d->max_dose . ' mg' : '—' }}</td>
                                <td>{{ $d->route }} {{ $d->frequency ? '· ' . $d->frequency : '' }}</td>
                                <td><span class="badge {{ $statusBadge($d->editorial_status ?? 'approved') }}">{{ $d->statusLabel() }}</span></td>
                                <td>
                                    @if(in_array($d->editorial_status ?? 'approved', ['draft', 'in_review'], true))
                                        @can('clinical-library.approve')
                                            <form method="POST" action="{{ route('clinical-library.governance.approve', ['drug', $d->id]) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-xs btn-success">Aprovar</button>
                                            </form>
                                        @endcan
                                    @else
                                        <span class="text-muted small">v{{ $d->version ?? 1 }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-3">Nenhum fármaco encontrado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- ABA 4: GOVERNANÇA & REVISÕES --}}
    @else
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-history mr-1"></i> Histórico Imutável de Revisões e Aprovações Clínicas</h3>
            </div>
            <div class="card-body table-responsive p-0">
                <table class="table table-sm table-striped mb-0">
                    <thead>
                        <tr>
                            <th>Data / Hora</th>
                            <th>Tipo</th>
                            <th>Versão</th>
                            <th>Status</th>
                            <th>Resumo / Parecer</th>
                            <th>Responsável</th>
                            <th>Fonte</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentRevisions as $rev)
                            <tr>
                                <td>{{ $rev->created_at?->format('d/m/Y H:i') }}</td>
                                <td><code>{{ class_basename($rev->revisable_type) }} #{{ $rev->revisable_id }}</code></td>
                                <td><span class="badge badge-light border">v{{ $rev->version }}</span></td>
                                <td><span class="badge {{ $statusBadge($rev->editorial_status) }}">{{ \App\Models\ClinicalLibraryEntry::STATUS_LABELS[$rev->editorial_status] ?? $rev->editorial_status }}</span></td>
                                <td>{{ $rev->change_summary }}</td>
                                <td>{{ $rev->author->name ?? '-' }} {{ $rev->author?->formatted_crmv ? '(' . $rev->author->formatted_crmv . ')' : '' }}</td>
                                <td><small class="text-muted">{{ $rev->bibliographic_source ?: '—' }}</small></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Nenhuma revisão registrada ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection

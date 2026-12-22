@extends('layouts.adminlte', ['title' => 'CRM & Carteira de Tutores'])

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:8px;">
    <div>
        <h4 class="mb-0 font-weight-bold text-dark">
            <i class="fas fa-chart-line text-success mr-2"></i>CRM & Carteira de Tutores
        </h4>
        <small class="text-muted">Indicadores comerciais, conta-corrente e segmentação (sem dados clínicos e sem disparo automático de mensagens).</small>
    </div>
    <div class="d-flex align-items-center" style="gap:8px;">
        <a href="{{ route('tutors.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-users mr-1"></i> Cadastro de Tutores
        </a>
        @can('crm.segments.manage')
        <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#crmSaveSegmentModal">
            <i class="fas fa-bookmark mr-1"></i> Salvar Segmento Atual
        </button>
        @endcan
    </div>
</div>

{{-- KPIs da Carteira --}}
<div class="row mb-3">
    <div class="col-lg-2 col-md-4 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Total de Tutores</div>
                <div class="h4 font-weight-bold mb-0">{{ number_format($kpis['total_tutors'], 0, ',', '.') }}</div>
                <div class="small text-success">{{ $kpis['whatsapp_opt_in_count'] }} com opt-in WhatsApp</div>
            </div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Recorrentes</div>
                <div class="h4 font-weight-bold text-success mb-0">{{ number_format($kpis['recurring_count'], 0, ',', '.') }}</div>
                <div class="small text-muted">2+ compras ativas</div>
            </div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Inativos (&gt; {{ $kpis['inactive_days_threshold'] }}d)</div>
                <div class="h4 font-weight-bold text-warning mb-0">{{ number_format($kpis['inactive_count'], 0, ',', '.') }}</div>
                <div class="small text-muted">Oportunidade de retorno</div>
            </div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Com Pendências</div>
                <div class="h4 font-weight-bold text-danger mb-0">{{ number_format($kpis['with_pending_count'], 0, ',', '.') }}</div>
                <div class="small text-danger">R$ {{ number_format($kpis['total_open_amount'], 2, ',', '.') }} em faturas</div>
            </div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Créditos em Conta</div>
                <div class="h4 font-weight-bold text-info mb-0">R$ {{ number_format($kpis['total_credit_balance'], 2, ',', '.') }}</div>
                <div class="small text-muted">Saldo antecipado</div>
            </div>
        </div>
    </div>
    <div class="col-lg-2 col-md-4 col-6 mb-2">
        <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Débitos em Conta</div>
                <div class="h4 font-weight-bold text-danger mb-0">R$ {{ number_format($kpis['total_debit_balance'], 2, ',', '.') }}</div>
                <div class="small text-muted">Autorizados a quitar</div>
            </div>
        </div>
    </div>
</div>

{{-- Segmentos Salvos --}}
@if($segments->count() > 0)
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center" style="gap:8px;">
        <span class="small font-weight-bold text-muted mr-1"><i class="fas fa-tags mr-1"></i>Segmentos:</span>
        <a href="{{ route('crm.index') }}" class="btn btn-xs {{ !$activeSegment ? 'btn-success' : 'btn-outline-secondary' }}">Todos</a>
        @foreach($segments as $seg)
            <div class="btn-group btn-group-xs">
                <a href="{{ route('crm.index', ['segment_id' => $seg->id]) }}"
                   class="btn btn-xs {{ $activeSegment && $activeSegment->id === $seg->id ? 'btn-success' : 'btn-outline-success' }}">
                    {{ $seg->name }}
                </a>
                @can('crm.segments.manage')
                <form method="POST" action="{{ route('crm.segments.destroy', $seg) }}" class="d-inline" onsubmit="return confirm('Remover este segmento?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-xs btn-outline-danger" title="Remover segmento">&times;</button>
                </form>
                @endcan
            </div>
        @endforeach
    </div>
</div>
@endif

{{-- Filtros Comerciais --}}
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('crm.index') }}">
            <div class="row">
                <div class="col-md-3 mb-2">
                    <label class="small font-weight-bold mb-1">Buscar tutor</label>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Nome, telefone ou e-mail...">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Situação comercial</label>
                    <select name="status" class="form-control form-control-sm">
                        <option value="all">Todas</option>
                        <option value="ativo_recorrente" {{ ($filters['status'] ?? '') === 'ativo_recorrente' ? 'selected' : '' }}>Recorrente</option>
                        <option value="ativo" {{ ($filters['status'] ?? '') === 'ativo' ? 'selected' : '' }}>Ativo</option>
                        <option value="em_risco" {{ ($filters['status'] ?? '') === 'em_risco' ? 'selected' : '' }}>Em atenção</option>
                        <option value="inativo" {{ ($filters['status'] ?? '') === 'inativo' ? 'selected' : '' }}>Inativo</option>
                        <option value="sem_compras" {{ ($filters['status'] ?? '') === 'sem_compras' ? 'selected' : '' }}>Sem compras</option>
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Inatividade (dias)</label>
                    <input type="number" name="inactive_days" min="1" max="1095" value="{{ $filters['inactive_days'] ?? 90 }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="small font-weight-bold mb-1">Gasto mínimo (R$)</label>
                    <input type="number" step="0.01" min="0" name="min_total_spent" value="{{ $filters['min_total_spent'] ?? '' }}" class="form-control form-control-sm" placeholder="0,00">
                </div>
                <div class="col-md-3 mb-2">
                    <label class="small font-weight-bold mb-1">Ordenar por</label>
                    <select name="sort" class="form-control form-control-sm">
                        <option value="total_spent_desc" {{ ($filters['sort'] ?? '') === 'total_spent_desc' ? 'selected' : '' }}>Maior gasto histórico</option>
                        <option value="last_purchase_desc" {{ ($filters['sort'] ?? '') === 'last_purchase_desc' ? 'selected' : '' }}>Compra mais recente</option>
                        <option value="open_desc" {{ ($filters['sort'] ?? '') === 'open_desc' ? 'selected' : '' }}>Maior pendência</option>
                        <option value="credit_desc" {{ ($filters['sort'] ?? '') === 'credit_desc' ? 'selected' : '' }}>Maior crédito em conta</option>
                        <option value="name_asc" {{ ($filters['sort'] ?? '') === 'name_asc' ? 'selected' : '' }}>Nome (A–Z)</option>
                    </select>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between mt-2" style="gap:10px;">
                <div class="d-flex flex-wrap align-items-center" style="gap:14px;">
                    <label class="small mb-0"><input type="checkbox" name="has_open_balance" value="1" {{ !empty($filters['has_open_balance']) ? 'checked' : '' }}> Com pendência</label>
                    <label class="small mb-0"><input type="checkbox" name="has_credit" value="1" {{ !empty($filters['has_credit']) ? 'checked' : '' }}> Com crédito em conta</label>
                    <label class="small mb-0"><input type="checkbox" name="only_whatsapp_opt_in" value="1" {{ !empty($filters['only_whatsapp_opt_in']) ? 'checked' : '' }}> Somente Opt-in WhatsApp</label>
                    <label class="small mb-0"><input type="checkbox" name="only_email_opt_in" value="1" {{ !empty($filters['only_email_opt_in']) ? 'checked' : '' }}> Somente Opt-in E-mail</label>
                    <label class="small mb-0"><input type="checkbox" name="only_marketing_opt_in" value="1" {{ !empty($filters['only_marketing_opt_in']) ? 'checked' : '' }}> Opt-in Marketing (LGPD)</label>
                </div>
                <div class="d-flex" style="gap:6px;">
                    <a href="{{ route('crm.index') }}" class="btn btn-sm btn-outline-secondary">Limpar</a>
                    <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-filter mr-1"></i> Filtrar ({{ $matchingCount }})</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Tabela da Carteira --}}
<div class="card border-0 shadow-sm">
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover table-sm mb-0">
            <thead class="thead-light">
                <tr>
                    <th>Tutor</th>
                    <th class="text-center">Pets</th>
                    <th class="text-right">Total Gasto</th>
                    <th class="text-right">Ticket Médio</th>
                    <th>Última Compra</th>
                    <th class="text-right">Pendências</th>
                    <th class="text-right">Conta-Corrente</th>
                    <th>Situação</th>
                    <th>LGPD / Canais</th>
                    <th class="text-right">Ações</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                <tr>
                    <td>
                        <a href="{{ route('tutors.show', $row['id']) }}" class="font-weight-bold text-dark">{{ $row['name'] }}</a>
                        <div class="small text-muted">{{ $row['phone'] ?: 'Sem telefone' }}</div>
                    </td>
                    <td class="text-center">{{ $row['pets_count'] }}</td>
                    <td class="text-right font-weight-bold">R$ {{ number_format($row['total_spent'], 2, ',', '.') }}</td>
                    <td class="text-right">R$ {{ number_format($row['average_ticket'], 2, ',', '.') }}</td>
                    <td>
                        @if($row['last_purchase_at'])
                            {{ $row['last_purchase_at']->format('d/m/Y') }}
                            <div class="small text-muted">{{ $row['days_since_last_purchase'] }}d atrás · {{ $row['purchases_count'] }}x</div>
                        @else
                            <span class="text-muted small">Sem compras</span>
                        @endif
                    </td>
                    <td class="text-right">
                        @if($row['open_invoices_amount'] > 0)
                            <span class="text-danger font-weight-bold">R$ {{ number_format($row['open_invoices_amount'], 2, ',', '.') }}</span>
                            <div class="small text-muted">{{ $row['open_invoices_count'] }} fat.</div>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td class="text-right">
                        @if($row['account_balance'] > 0)
                            <span class="badge badge-info">Crédito R$ {{ number_format($row['account_balance'], 2, ',', '.') }}</span>
                        @elseif($row['account_balance'] < 0)
                            <span class="badge badge-danger">Débito R$ {{ number_format(abs($row['account_balance']), 2, ',', '.') }}</span>
                        @else
                            <span class="text-muted small">R$ 0,00</span>
                        @endif
                    </td>
                    <td>
                        @php
                            $badgeMap = [
                                'ativo_recorrente' => 'badge-success',
                                'ativo' => 'badge-primary',
                                'em_risco' => 'badge-warning',
                                'inativo' => 'badge-secondary',
                                'sem_compras' => 'badge-light border',
                            ];
                        @endphp
                        <span class="badge {{ $badgeMap[$row['commercial_status']] ?? 'badge-secondary' }}">
                            {{ $row['commercial_status_label'] }}
                        </span>
                    </td>
                    <td>
                        <span class="badge {{ $row['whatsapp_opt_in'] ? 'badge-success' : 'badge-light border text-muted' }}" title="WhatsApp Opt-in">WA</span>
                        <span class="badge {{ $row['notify_email'] ? 'badge-info' : 'badge-light border text-muted' }}" title="E-mail">Email</span>
                        <span class="badge {{ $row['portal_notify_marketing'] ? 'badge-primary' : 'badge-light border text-muted' }}" title="Marketing LGPD">Mkt</span>
                    </td>
                    <td class="text-right text-nowrap">
                        <a href="{{ route('tutors.show', $row['id']) }}" class="btn btn-xs btn-outline-primary" title="Ficha do Tutor">
                            <i class="fas fa-user"></i>
                        </a>
                        <a href="{{ route('tutors.statement', $row['id']) }}" class="btn btn-xs btn-outline-success" title="Extrato e Conta-Corrente">
                            <i class="fas fa-wallet"></i>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">Nenhum tutor encontrado para os filtros aplicados.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($rows->hasPages())
    <div class="card-footer py-2">
        {{ $rows->links() }}
    </div>
    @endif
</div>

@can('crm.segments.manage')
<div class="modal fade" id="crmSaveSegmentModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('crm.segments.store') }}" class="modal-content">
            @csrf
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-bookmark mr-2"></i>Salvar Segmento Comercial</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Nome do Segmento *</label>
                    <input type="text" name="name" class="form-control" required maxlength="120" placeholder="Ex.: Inativos 90d com Opt-in WhatsApp">
                </div>
                <div class="form-group">
                    <label>Descrição</label>
                    <input type="text" name="description" class="form-control" maxlength="255" placeholder="Critério comercial do segmento">
                </div>
                @foreach($filters as $k => $v)
                    @if($v !== null && $v !== '')
                        <input type="hidden" name="filters[{{ $k }}]" value="{{ $v }}">
                    @endif
                @endforeach
                <div class="alert alert-light border small mb-0">
                    <i class="fas fa-shield-alt text-success mr-1"></i>
                    Segmentos utilizam apenas critérios comerciais e preferências LGPD — sem exposição de dados clínicos e sem disparo automático.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-save mr-1"></i>Salvar Segmento</button>
            </div>
        </form>
    </div>
</div>
@endcan
@endsection

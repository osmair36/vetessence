@extends('layouts.adminlte', ['title' => 'Políticas Comerciais & Gestão de Preços'])

@php
    $activeTab = request('tab', $bulkSimulation ? 'reajuste' : 'tabelas');
@endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:8px;">
    <div>
        <h4 class="mb-0 font-weight-bold text-dark">
            <i class="fas fa-tags text-success mr-2"></i>Políticas Comerciais & Gestão Avançada de Preços
        </h4>
        <small class="text-muted">Motor central único (PDV, Faturas, Loja Pública e Portal) · Precedência: Catálogo → Tabela (Convênio &gt; Grupo &gt; Filial &gt; Canal &gt; Geral) → Promoção → Desconto de Grupo.</small>
    </div>
    <div class="d-flex" style="gap:6px;">
        <a href="{{ route('services.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-cut mr-1"></i> Faixas de Serviços
        </a>
        <a href="{{ route('pdv.index') }}" class="btn btn-outline-success btn-sm">
            <i class="fas fa-cash-register mr-1"></i> Abrir PDV
        </a>
    </div>
</div>

{{-- Resumo Rápido --}}
<div class="row mb-3">
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm mb-0"><div class="card-body py-2 px-3">
            <div class="small text-muted">Tabelas de Preços</div>
            <div class="h4 font-weight-bold mb-0">{{ $priceTables->count() }}</div>
            <small class="text-success">{{ $priceTables->filter->isCurrentlyActive()->count() }} vigente(s)</small>
        </div></div>
    </div>
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm mb-0"><div class="card-body py-2 px-3">
            <div class="small text-muted">Promoções & Regras</div>
            <div class="h4 font-weight-bold mb-0">{{ $promotions->count() }}</div>
            <small class="text-info">{{ $promotions->filter->isCurrentlyActive()->count() }} vigente(s)</small>
        </div></div>
    </div>
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm mb-0"><div class="card-body py-2 px-3">
            <div class="small text-muted">Grupos de Clientes</div>
            <div class="h4 font-weight-bold mb-0">{{ $groups->count() }}</div>
            <small class="text-muted">{{ $groups->sum('tutors_count') }} vínculo(s)</small>
        </div></div>
    </div>
    <div class="col-md-3 col-6 mb-2">
        <div class="card border-0 shadow-sm mb-0"><div class="card-body py-2 px-3">
            <div class="small text-muted">Auditoria de Preços</div>
            <div class="h4 font-weight-bold mb-0">{{ $histories->count() }}</div>
            <small class="text-muted">{{ $discountAuths->count() }} alçada(s) de desconto</small>
        </div></div>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'tabelas' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabTabelas">
            <i class="fas fa-table mr-1"></i> Tabelas de Preços ({{ $priceTables->count() }})
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'promocoes' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabPromocoes">
            <i class="fas fa-percentage mr-1"></i> Promoções & Descontos ({{ $promotions->count() }})
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'grupos' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabGrupos">
            <i class="fas fa-users-cog mr-1"></i> Grupos de Clientes ({{ $groups->count() }})
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'reajuste' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabReajuste">
            <i class="fas fa-sliders-h mr-1"></i> Reajuste em Lote
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'historico' ? 'active font-weight-bold' : '' }}" data-toggle="tab" href="#tabHistorico">
            <i class="fas fa-history mr-1"></i> Histórico & Alçadas
        </a>
    </li>
</ul>

<div class="tab-content">
    {{-- ABA 1: TABELAS DE PREÇOS --}}
    <div class="tab-pane fade {{ $activeTab === 'tabelas' ? 'show active' : '' }}" id="tabTabelas">
        @can('pricing.manage')
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2"><strong class="small"><i class="fas fa-plus-circle text-success mr-1"></i> Nova Tabela de Preços</strong></div>
            <div class="card-body py-2">
                <form method="POST" action="{{ route('pricing.tables.store') }}">
                    @csrf
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <label class="small mb-0">Nome *</label>
                            <input type="text" name="name" class="form-control form-control-sm" required placeholder="Ex.: Tabela VIP 2026">
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Escopo *</label>
                            <select name="scope" class="form-control form-control-sm" required>
                                <option value="general">Geral</option>
                                <option value="branch">Filial</option>
                                <option value="customer_group">Grupo de Clientes</option>
                                <option value="convenio">Convênio</option>
                                <option value="channel">Canal</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Canal *</label>
                            <select name="channel" class="form-control form-control-sm" required>
                                <option value="all">Todos canais</option>
                                <option value="pdv">PDV</option>
                                <option value="public">Loja Pública</option>
                                <option value="portal">Portal do Tutor</option>
                                <option value="invoice">Faturas</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Grupo / Convênio</label>
                            <select name="customer_group_id" class="form-control form-control-sm">
                                <option value="">Grupo (opcional)</option>
                                @foreach($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="small mb-0">Vigência (Início / Fim)</label>
                            <div class="d-flex" style="gap:4px;">
                                <input type="date" name="starts_at" class="form-control form-control-sm">
                                <input type="date" name="ends_at" class="form-control form-control-sm">
                            </div>
                        </div>
                    </div>
                    <div class="text-right">
                        <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-save mr-1"></i> Criar Tabela</button>
                    </div>
                </form>
            </div>
        </div>
        @endcan

        @forelse($priceTables as $table)
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center" style="gap:6px;">
                <div>
                    <strong>{{ $table->name }}</strong>
                    <span class="badge badge-info ml-1">{{ $table->scopeLabel() }}</span>
                    <span class="badge badge-light border">Canal: {{ strtoupper($table->channel) }}</span>
                    <span class="badge {{ $table->isCurrentlyActive() ? 'badge-success' : 'badge-secondary' }}">
                        {{ $table->isCurrentlyActive() ? 'Vigente' : 'Inativa / Expirada' }}
                    </span>
                    @if($table->starts_at || $table->ends_at)
                        <small class="text-muted ml-1">
                            {{ $table->starts_at?->format('d/m/Y') ?? '∞' }} até {{ $table->ends_at?->format('d/m/Y') ?? '∞' }}
                        </small>
                    @endif
                </div>
                @can('pricing.manage')
                <form method="POST" action="{{ route('pricing.tables.destroy', $table) }}" onsubmit="return confirm('Excluir esta tabela e todos os seus preços?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
                </form>
                @endcan
            </div>
            <div class="card-body py-2">
                @can('pricing.manage')
                <form method="POST" action="{{ route('pricing.tables.items.store', $table) }}" class="mb-2 pb-2 border-bottom">
                    @csrf
                    <div class="row align-items-end">
                        <div class="col-md-2 mb-1">
                            <label class="small mb-0">Tipo</label>
                            <select name="item_type" class="form-control form-control-sm">
                                <option value="product">Produto</option>
                                <option value="service">Serviço</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-1">
                            <label class="small mb-0">Produto</label>
                            <select name="product_id" class="form-control form-control-sm">
                                <option value="">Selecione produto...</option>
                                @foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} (R$ {{ number_format($p->sale_price, 2, ',', '.') }})</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-1">
                            <label class="small mb-0">Serviço</label>
                            <select name="service_id" class="form-control form-control-sm">
                                <option value="">Selecione serviço...</option>
                                @foreach($services as $s)<option value="{{ $s->id }}">{{ $s->name }} (R$ {{ number_format($s->price, 2, ',', '.') }})</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-1 mb-1">
                            <label class="small mb-0">Qtd mín.</label>
                            <input type="number" step="0.01" min="1" name="min_quantity" value="1" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2 mb-1">
                            <label class="small mb-0">Preço Tabela (R$)</label>
                            <input type="number" step="0.01" min="0" name="price" class="form-control form-control-sm" required placeholder="0,00">
                        </div>
                        <div class="col-md-1 mb-1">
                            <button type="submit" class="btn btn-sm btn-success btn-block">+</button>
                        </div>
                    </div>
                </form>
                @endcan

                @if($table->items->count() > 0)
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Item</th>
                                <th>Espécie / Porte</th>
                                <th>Qtd Mín.</th>
                                <th class="text-right">Preço na Tabela</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($table->items as $it)
                            <tr>
                                <td class="small">{{ $it->item_type === 'product' ? ($it->product?->name ?? '#'.$it->product_id) : ($it->service?->name ?? '#'.$it->service_id) }}</td>
                                <td class="small text-muted">{{ $it->species ?: 'Todas' }} / {{ $it->size ?: 'Todos' }}</td>
                                <td class="small">{{ (float) $it->min_quantity }}</td>
                                <td class="text-right font-weight-bold text-success small">R$ {{ number_format((float) $it->price, 2, ',', '.') }}</td>
                                <td class="text-right">
                                    @can('pricing.manage')
                                    <form method="POST" action="{{ route('pricing.tables.items.destroy', $it) }}" class="d-inline">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-outline-danger">&times;</button>
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="small text-muted mb-0">Nenhum item cadastrado nesta tabela.</p>
                @endif
            </div>
        </div>
        @empty
        <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-4">Nenhuma tabela de preços cadastrada. O sistema utilizará os preços padrão do catálogo.</div></div>
        @endforelse
    </div>

    {{-- ABA 2: PROMOÇÕES E REGRAS DE DESCONTO --}}
    <div class="tab-pane fade {{ $activeTab === 'promocoes' ? 'show active' : '' }}" id="tabPromocoes">
        @can('pricing.manage')
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2"><strong class="small"><i class="fas fa-plus-circle text-success mr-1"></i> Nova Promoção / Regra de Desconto</strong></div>
            <div class="card-body py-2">
                <form method="POST" action="{{ route('pricing.promotions.store') }}">
                    @csrf
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <label class="small mb-0">Nome *</label>
                            <input type="text" name="name" class="form-control form-control-sm" required placeholder="Ex.: Semana da Ração -15%">
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Tipo de Regra *</label>
                            <select name="rule_type" class="form-control form-control-sm" required>
                                <option value="percent_discount">Desconto (%)</option>
                                <option value="fixed_discount">Desconto Fixo (R$)</option>
                                <option value="fixed_price">Preço Promocional Fixo (R$)</option>
                                <option value="quantity_tier">Desconto por Quantidade (%)</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Valor / % *</label>
                            <input type="number" step="0.01" min="0" name="value" class="form-control form-control-sm" required placeholder="10">
                        </div>
                        <div class="col-md-1 mb-2">
                            <label class="small mb-0">Qtd mín.</label>
                            <input type="number" step="0.01" min="1" name="min_quantity" value="1" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Canal *</label>
                            <select name="channel" class="form-control form-control-sm" required>
                                <option value="all">Todos</option>
                                <option value="pdv">PDV</option>
                                <option value="public">Loja Pública</option>
                                <option value="portal">Portal</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Categoria (opcional)</label>
                            <select name="category_id" class="form-control form-control-sm">
                                <option value="">Todas</option>
                                @foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row align-items-center">
                        <div class="col-md-3 mb-2">
                            <label class="small mb-0">Produto específico</label>
                            <select name="product_id" class="form-control form-control-sm">
                                <option value="">Qualquer</option>
                                @foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="small mb-0">Serviço específico</label>
                            <select name="service_id" class="form-control form-control-sm">
                                <option value="">Qualquer</option>
                                @foreach($services as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="small mb-0">Vigência (Início / Fim)</label>
                            <div class="d-flex" style="gap:4px;">
                                <input type="date" name="starts_at" class="form-control form-control-sm">
                                <input type="date" name="ends_at" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="col-md-3 mb-2 pt-3 d-flex justify-content-between align-items-center">
                            <label class="small mb-0"><input type="checkbox" name="stackable" value="1"> Acumulável</label>
                            <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-save mr-1"></i> Criar</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        @endcan

        <div class="card border-0 shadow-sm">
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Promoção</th>
                            <th>Regra</th>
                            <th>Alvo</th>
                            <th>Qtd Mín.</th>
                            <th>Vigência</th>
                            <th>Acumulável</th>
                            <th>Status</th>
                            <th class="text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($promotions as $promo)
                        <tr>
                            <td class="small font-weight-bold">{{ $promo->name }}</td>
                            <td class="small">
                                {{ $promo->ruleTypeLabel() }}:
                                <strong>
                                    @if(in_array($promo->rule_type, ['percent_discount', 'quantity_tier'], true))
                                        {{ number_format((float)$promo->value, 2, ',', '.') }}%
                                    @else
                                        R$ {{ number_format((float)$promo->value, 2, ',', '.') }}
                                    @endif
                                </strong>
                            </td>
                            <td class="small text-muted">
                                {{ $promo->product?->name ?? $promo->service?->name ?? $promo->category?->name ?? 'Todo catálogo' }}
                            </td>
                            <td class="small">{{ (float) $promo->min_quantity }}</td>
                            <td class="small text-muted">{{ $promo->starts_at?->format('d/m/Y') ?? '∞' }} – {{ $promo->ends_at?->format('d/m/Y') ?? '∞' }}</td>
                            <td><span class="badge {{ $promo->stackable ? 'badge-info' : 'badge-warning' }}">{{ $promo->stackable ? 'Sim' : 'Exclusiva' }}</span></td>
                            <td><span class="badge {{ $promo->isCurrentlyActive() ? 'badge-success' : 'badge-secondary' }}">{{ $promo->isCurrentlyActive() ? 'Vigente' : 'Inativa' }}</span></td>
                            <td class="text-right text-nowrap">
                                @can('pricing.manage')
                                <form method="POST" action="{{ route('pricing.promotions.toggle', $promo) }}" class="d-inline">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-xs btn-outline-secondary">{{ $promo->is_active ? 'Pausar' : 'Ativar' }}</button>
                                </form>
                                <form method="POST" action="{{ route('pricing.promotions.destroy', $promo) }}" class="d-inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-xs btn-outline-danger">&times;</button>
                                </form>
                                @endcan
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Nenhuma promoção comercial cadastrada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ABA 3: GRUPOS DE CLIENTES --}}
    <div class="tab-pane fade {{ $activeTab === 'grupos' ? 'show active' : '' }}" id="tabGrupos">
        @can('pricing.manage')
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2"><strong class="small"><i class="fas fa-plus-circle text-success mr-1"></i> Novo Grupo de Clientes</strong></div>
            <div class="card-body py-2">
                <form method="POST" action="{{ route('pricing.groups.store') }}">
                    @csrf
                    <div class="row align-items-end">
                        <div class="col-md-4 mb-2">
                            <label class="small mb-0">Nome *</label>
                            <input type="text" name="name" class="form-control form-control-sm" required placeholder="Ex.: Clientes VIP">
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Desconto Padrão (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="default_discount_percent" value="0" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4 mb-2">
                            <label class="small mb-0">Descrição</label>
                            <input type="text" name="description" class="form-control form-control-sm" placeholder="Critério comercial">
                        </div>
                        <div class="col-md-2 mb-2">
                            <button type="submit" class="btn btn-sm btn-success btn-block">Criar Grupo</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        @endcan

        @forelse($groups as $group)
        <div class="card border-0 shadow-sm mb-2">
            <div class="card-body py-2 px-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <strong>{{ $group->name }}</strong>
                        <span class="badge badge-success ml-1">Desconto padrão: {{ number_format((float)$group->default_discount_percent, 2, ',', '.') }}%</span>
                        <span class="badge badge-light border">{{ $group->tutors_count }} tutor(es)</span>
                    </div>
                    @can('pricing.manage')
                    <form method="POST" action="{{ route('pricing.groups.destroy', $group) }}" class="d-inline" onsubmit="return confirm('Remover este grupo?');">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-xs btn-outline-danger">&times;</button>
                    </form>
                    @endcan
                </div>
                @can('pricing.manage')
                <form method="POST" action="{{ route('pricing.groups.tutors.attach', $group) }}" class="form-inline mb-2" style="gap:6px;">
                    @csrf
                    <select name="tutor_id" class="form-control form-control-sm" required>
                        <option value="">Adicionar tutor ao grupo...</option>
                        @foreach($tutors as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                    </select>
                    <button type="submit" class="btn btn-xs btn-outline-success">Vincular</button>
                </form>
                @endcan
                <div class="d-flex flex-wrap" style="gap:6px;">
                    @foreach($group->tutors as $gt)
                        <span class="badge badge-light border py-1 px-2">
                            {{ $gt->name }}
                            @can('pricing.manage')
                            <form method="POST" action="{{ route('pricing.groups.tutors.detach', [$group, $gt]) }}" class="d-inline ml-1">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-link p-0 text-danger" style="font-size:11px;line-height:1;">&times;</button>
                            </form>
                            @endcan
                        </span>
                    @endforeach
                </div>
            </div>
        </div>
        @empty
        <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-4">Nenhum grupo de clientes cadastrado.</div></div>
        @endforelse
    </div>

    {{-- ABA 4: REAJUSTE EM LOTE COM SIMULAÇÃO PRÉVIA --}}
    <div class="tab-pane fade {{ $activeTab === 'reajuste' ? 'show active' : '' }}" id="tabReajuste">
        @can('pricing.bulk-adjust')
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2"><strong class="small"><i class="fas fa-calculator text-success mr-1"></i> Simular Reajuste em Lote (Sem alterar o banco)</strong></div>
            <div class="card-body py-3">
                <form method="POST" action="{{ route('pricing.bulk.simulate') }}">
                    @csrf
                    <div class="row">
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Alvo *</label>
                            <select name="target_type" class="form-control form-control-sm">
                                <option value="products" {{ ($bulkSimulation['criteria']['target_type'] ?? '') === 'products' ? 'selected' : '' }}>Produtos</option>
                                <option value="services" {{ ($bulkSimulation['criteria']['target_type'] ?? '') === 'services' ? 'selected' : '' }}>Serviços</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-2">
                            <label class="small mb-0">Categoria</label>
                            <select name="category_id" class="form-control form-control-sm">
                                <option value="">Todas as categorias</option>
                                @foreach($categories as $c)
                                    <option value="{{ $c->id }}" {{ (string)($bulkSimulation['criteria']['category_id'] ?? '') === (string)$c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Modo *</label>
                            <select name="adjustment_mode" class="form-control form-control-sm">
                                <option value="percent" {{ ($bulkSimulation['criteria']['adjustment_mode'] ?? '') === 'percent' ? 'selected' : '' }}>Percentual (%)</option>
                                <option value="fixed" {{ ($bulkSimulation['criteria']['adjustment_mode'] ?? '') === 'fixed' ? 'selected' : '' }}>Valor Fixo (R$)</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Valor (+ ou −) *</label>
                            <input type="number" step="0.01" name="adjustment_value" value="{{ $bulkSimulation['criteria']['adjustment_value'] ?? '5' }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small mb-0">Arredondamento</label>
                            <select name="rounding" class="form-control form-control-sm">
                                <option value="none">Exato (centavos)</option>
                                <option value="0.05" {{ ($bulkSimulation['criteria']['rounding'] ?? '') === '0.05' ? 'selected' : '' }}>Múltiplo de R$ 0,05</option>
                                <option value="0.10" {{ ($bulkSimulation['criteria']['rounding'] ?? '') === '0.10' ? 'selected' : '' }}>Múltiplo de R$ 0,10</option>
                                <option value="0.90" {{ ($bulkSimulation['criteria']['rounding'] ?? '') === '0.90' ? 'selected' : '' }}>Final ,90</option>
                                <option value="0.99" {{ ($bulkSimulation['criteria']['rounding'] ?? '') === '0.99' ? 'selected' : '' }}>Final ,99</option>
                            </select>
                        </div>
                        <div class="col-md-1 mb-2 pt-3">
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Simular</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if($bulkSimulation)
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                <strong class="small">Prévia do Reajuste: {{ $bulkSimulation['changed_items'] }} de {{ $bulkSimulation['total_items'] }} item(ns) serão alterados</strong>
            </div>
            <div class="card-body py-2">
                <form method="POST" action="{{ route('pricing.bulk.apply') }}" class="mb-3" onsubmit="return confirm('Confirmar aplicação do reajuste em lote com gravação de histórico imutável?');">
                    @csrf
                    @foreach($bulkSimulation['criteria'] as $k => $v)
                        @if($v !== null && $v !== '')
                            <input type="hidden" name="{{ $k }}" value="{{ is_bool($v) ? ($v ? '1' : '0') : $v }}">
                        @endif
                    @endforeach
                    <div class="input-group input-group-sm">
                        <input type="text" name="reason" class="form-control" required minlength="3" placeholder="Justificativa obrigatória para auditoria (ex.: Reajuste anual fornecedor)...">
                        <div class="input-group-append">
                            <button type="submit" class="btn btn-success font-weight-bold"><i class="fas fa-check mr-1"></i> Aplicar Reajuste em Lote</button>
                        </div>
                    </div>
                </form>
                <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Item</th>
                                <th>Categoria</th>
                                <th class="text-right">Preço Atual</th>
                                <th class="text-right">Novo Preço</th>
                                <th class="text-right">Variação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(array_slice($bulkSimulation['items'], 0, 100) as $row)
                            <tr>
                                <td class="small">{{ $row['name'] }}</td>
                                <td class="small text-muted">{{ $row['category'] }}</td>
                                <td class="text-right small">R$ {{ number_format($row['old_price'], 2, ',', '.') }}</td>
                                <td class="text-right small font-weight-bold text-success">R$ {{ number_format($row['new_price'], 2, ',', '.') }}</td>
                                <td class="text-right small {{ $row['delta_amount'] >= 0 ? 'text-primary' : 'text-danger' }}">
                                    {{ $row['delta_amount'] >= 0 ? '+' : '' }}R$ {{ number_format($row['delta_amount'], 2, ',', '.') }}
                                    @if($row['delta_percent'] !== null) ({{ $row['delta_percent'] }}%) @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif
        @else
        <div class="alert alert-warning small">Seu perfil não possui permissão <code>pricing.bulk-adjust</code> para reajuste em lote.</div>
        @endcan
    </div>

    {{-- ABA 5: HISTÓRICO IMUTÁVEL DE PREÇOS E ALÇADAS DE DESCONTO --}}
    <div class="tab-pane fade {{ $activeTab === 'historico' ? 'show active' : '' }}" id="tabHistorico">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2"><strong class="small"><i class="fas fa-history text-success mr-1"></i> Histórico Imutável de Alterações de Preço (Últimos 50)</strong></div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Data/Hora</th>
                            <th>Item</th>
                            <th class="text-right">Antes</th>
                            <th class="text-right">Depois</th>
                            <th>Motivo</th>
                            <th>Responsável</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($histories as $h)
                        <tr>
                            <td class="small text-nowrap">{{ $h->changed_at->format('d/m/Y H:i') }}</td>
                            <td class="small font-weight-bold">{{ $h->item_name ?: ($h->item_type . ' #' . $h->item_id) }}</td>
                            <td class="text-right small">R$ {{ number_format((float)$h->old_price, 2, ',', '.') }}</td>
                            <td class="text-right small font-weight-bold text-success">R$ {{ number_format((float)$h->new_price, 2, ',', '.') }}</td>
                            <td class="small">{{ $h->reason }}</td>
                            <td class="small text-muted">{{ $h->changedBy?->name ?? 'Sistema' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">Nenhuma alteração de preço registrada ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-2"><strong class="small"><i class="fas fa-user-shield text-info mr-1"></i> Auditoria de Alçadas e Autorizações de Desconto</strong></div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Data/Hora</th>
                            <th>Fatura</th>
                            <th class="text-right">Subtotal</th>
                            <th class="text-right">Desconto</th>
                            <th>Motivo</th>
                            <th>Autorizador</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($discountAuths as $da)
                        <tr>
                            <td class="small text-nowrap">{{ $da->authorized_at->format('d/m/Y H:i') }}</td>
                            <td class="small">{{ $da->invoice?->invoice_number ?? '—' }}</td>
                            <td class="text-right small">R$ {{ number_format((float)$da->subtotal, 2, ',', '.') }}</td>
                            <td class="text-right small text-danger font-weight-bold">R$ {{ number_format((float)$da->discount_amount, 2, ',', '.') }} ({{ number_format((float)$da->discount_percent, 1, ',', '.') }}%)</td>
                            <td class="small">{{ $da->reason }}</td>
                            <td class="small text-muted">{{ $da->authorizer?->name ?? $da->requester?->name ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">Nenhuma autorização de desconto registrada ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

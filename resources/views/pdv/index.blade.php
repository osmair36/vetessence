@extends('layouts.adminlte', ['title' => 'PDV — Frente de Caixa Expressa'])

@push('styles')
<style>
.pdv-shell { font-family: inherit; }
.pdv-topbar {
    background: #FFFFFF;
    border: 1px solid #DDE5DF;
    border-radius: 12px;
    padding: 10px 14px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 12px;
}
.pdv-badge-session {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
}
.pdv-badge-session.open { background: #DCF0E3; color: #164A32; }
.pdv-badge-session.closed { background: #FCE0E0; color: #7A1F1F; }
.pdv-card {
    background: #FFFFFF;
    border: 1px solid #DDE5DF;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(22, 48, 38, .05);
}
.pdv-catalog-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
    gap: 10px;
    max-height: 58vh;
    overflow-y: auto;
    padding: 4px 2px;
}
.pdv-item-card {
    border: 1px solid #DCE5DF;
    border-radius: 10px;
    padding: 10px;
    background: #FBFDFB;
    cursor: pointer;
    text-align: left;
    transition: transform .12s ease, border-color .12s ease, box-shadow .12s ease;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 6px;
    width: 100%;
}
.pdv-item-card:hover:not(:disabled) {
    border-color: #28634F;
    background: #F2F9F5;
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(22, 48, 38, .1);
}
.pdv-item-card:focus-visible { outline: 3px solid #173E35; outline-offset: 2px; }
.pdv-item-card:disabled { opacity: 0.55; cursor: not-allowed; background: #F7F7F7; }
.pdv-item-name { font-weight: 700; font-size: 13px; color: #1F3029; line-height: 1.25; }
.pdv-item-price { font-weight: 700; font-size: 15px; color: #1E5A44; }
.pdv-item-meta { font-size: 11.5px; color: #4F5E56; }
.pdv-pill {
    display: inline-block;
    padding: 2px 6px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
}
.pdv-pill.ok { background: #DCF0E3; color: #164A32; }
.pdv-pill.warn { background: #FCF1C9; color: #664D03; }
.pdv-pill.danger { background: #FCE0E0; color: #7A1F1F; }
.pdv-pill.info { background: #DDEEFB; color: #1B4965; }
.pdv-tab-btn.active { background: #28634F !important; color: #FFFFFF !important; border-color: #28634F !important; }
.pdv-cart-list { max-height: 290px; overflow-y: auto; }
.pdv-cart-row {
    border-bottom: 1px solid #E6EDE8;
    padding: 8px 4px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.pdv-shortcuts { font-size: 12px; color: #4F5E56; }
.pdv-shortcuts kbd { background: #EEF3F0; color: #1F3029; border: 1px solid #C9D8D0; padding: 1px 5px; border-radius: 4px; font-size: 11px; }
</style>
@endpush

@section('content')
<div class="pdv-shell" id="pdvApp">
    {{-- Barra de status do Caixa + Atalhos --}}
    <div class="pdv-topbar">
        <div class="d-flex flex-wrap align-items-center" style="gap: 10px;">
            @if($activeSession)
                <span class="pdv-badge-session open">
                    <i class="fas fa-lock-open"></i>
                    Caixa Aberto: {{ $activeSession->cashRegister->name ?? 'Caixa' }}
                    · Gaveta: R$ {{ number_format($sessionSummary['expected_cash_balance'] ?? 0, 2, ',', '.') }}
                </span>
                <a href="{{ route('cash-sessions.show', $activeSession) }}" class="btn btn-sm btn-outline-success">
                    <i class="fas fa-cash-register mr-1"></i> Gerenciar Turno
                </a>
                @if($canSupply)
                <button type="button" class="btn btn-sm btn-outline-info" data-toggle="modal" data-target="#pdvSupplyModal">
                    <i class="fas fa-plus-circle mr-1"></i> Suprimento
                </button>
                @endif
                @if($canBleed)
                <button type="button" class="btn btn-sm btn-outline-warning" data-toggle="modal" data-target="#pdvBleedModal">
                    <i class="fas fa-minus-circle mr-1"></i> Sangria
                </button>
                @endif
            @else
                <span class="pdv-badge-session closed">
                    <i class="fas fa-lock"></i> Nenhum caixa aberto para o seu usuário
                </span>
                @can('cash-register.open')
                <button type="button" class="btn btn-sm btn-success" data-toggle="modal" data-target="#pdvOpenCashModal">
                    <i class="fas fa-play mr-1"></i> Abrir Caixa
                </button>
                @endcan
                <a href="{{ route('cash-sessions.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-history mr-1"></i> Histórico de Caixas
                </a>
            @endif
        </div>
        <div class="pdv-shortcuts d-none d-lg-block">
            <kbd>F2</kbd> Buscar · <kbd>F4</kbd> Código de barras · <kbd>F8</kbd> Finalizar · <kbd>Esc</kbd> Limpar busca
        </div>
    </div>

    <div class="row">
        {{-- COLUNA ESQUERDA: CATÁLOGO + SCANNER + BUSCA --}}
        <div class="col-lg-7 mb-3">
            <div class="pdv-card p-3">
                <div class="row mb-2">
                    <div class="col-md-5 mb-2">
                        <label for="pdvBarcodeInput" class="small font-weight-bold text-muted mb-1">
                            <i class="fas fa-barcode mr-1"></i> Código de Barras / SKU (Enter adiciona)
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="pdvBarcodeInput" class="form-control" placeholder="Bipe ou digite o código..." autocomplete="off">
                            <div class="input-group-append">
                                <button type="button" id="pdvBarcodeBtn" class="btn btn-success" title="Localizar por código">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-2">
                        <label for="pdvSearchInput" class="small font-weight-bold text-muted mb-1">
                            <i class="fas fa-search mr-1"></i> Pesquisa Rápida (Produto ou Serviço)
                        </label>
                        <input type="search" id="pdvSearchInput" class="form-control form-control-sm" placeholder="Nome, SKU, código interno..." autocomplete="off">
                    </div>
                    <div class="col-md-3 mb-2">
                        <label for="pdvCategoryFilter" class="small font-weight-bold text-muted mb-1">Categoria</label>
                        <select id="pdvCategoryFilter" class="form-control form-control-sm">
                            <option value="">Todas</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between mb-2" style="gap: 6px;">
                    <div class="btn-group btn-group-sm" role="tablist" aria-label="Abas do catálogo PDV">
                        <button type="button" class="btn btn-outline-success pdv-tab-btn active" data-tab="favorites">
                            <i class="fas fa-star mr-1"></i> Mais Vendidos
                        </button>
                        <button type="button" class="btn btn-outline-success pdv-tab-btn" data-tab="products">
                            <i class="fas fa-box mr-1"></i> Produtos
                        </button>
                        <button type="button" class="btn btn-outline-success pdv-tab-btn" data-tab="services">
                            <i class="fas fa-stethoscope mr-1"></i> Serviços
                        </button>
                        <button type="button" class="btn btn-outline-success pdv-tab-btn" data-tab="all">
                            Todos
                        </button>
                    </div>
                    <small class="text-muted" id="pdvCatalogStatus">Carregando catálogo...</small>
                </div>

                <div id="pdvCatalogGrid" class="pdv-catalog-grid" aria-live="polite"></div>

                <div class="d-flex align-items-center justify-content-between mt-2 pt-2 border-top">
                    <small class="text-muted" id="pdvCatalogPagerInfo">Página 1 de 1</small>
                    <div class="btn-group btn-group-sm">
                        <button type="button" id="pdvPrevPage" class="btn btn-outline-secondary" disabled>‹ Anterior</button>
                        <button type="button" id="pdvNextPage" class="btn btn-outline-secondary" disabled>Próxima ›</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- COLUNA DIREITA: TUTOR + CARRINHO + PAGAMENTO DIVIDIDO --}}
        <div class="col-lg-5 mb-3">
            <div class="pdv-card p-3">
                {{-- Identificação Tutor e Pet (sem dados clínicos) --}}
                <div class="mb-3 pb-2 border-bottom">
                    <label for="pdvTutorSearch" class="small font-weight-bold text-muted mb-1">
                        <i class="fas fa-user mr-1"></i> Tutor (opcional para venda balcão)
                    </label>
                    <div class="input-group input-group-sm">
                        <input type="text" id="pdvTutorSearch" class="form-control" placeholder="Buscar por nome, telefone ou CPF..." autocomplete="off">
                        <div class="input-group-append">
                            <button type="button" id="pdvClearTutorBtn" class="btn btn-outline-secondary d-none" title="Remover tutor">&times;</button>
                        </div>
                    </div>
                    <div id="pdvTutorResults" class="list-group mt-1 d-none" style="max-height:150px;overflow-y:auto;"></div>
                    <div id="pdvSelectedTutorBox" class="mt-2 d-none">
                        <div class="d-flex align-items-center justify-content-between bg-light rounded px-2 py-1">
                            <div>
                                <strong id="pdvSelectedTutorName" class="small"></strong>
                                <small id="pdvSelectedTutorPhone" class="text-muted d-block"></small>
                            </div>
                            <select id="pdvPetSelect" class="form-control form-control-sm" style="max-width: 190px;">
                                <option value="">Sem pet específico</option>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Carrinho --}}
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h6 class="mb-0 font-weight-bold">
                        <i class="fas fa-shopping-cart mr-1 text-success"></i>
                        Carrinho <span id="pdvCartCount" class="badge badge-success">0</span>
                    </h6>
                    <button type="button" id="pdvClearCartBtn" class="btn btn-xs btn-outline-danger">
                        <i class="fas fa-trash-alt mr-1"></i> Limpar / Cancelar
                    </button>
                </div>

                <div id="pdvCartList" class="pdv-cart-list mb-2">
                    <div class="text-center text-muted py-4 small">
                        Selecione produtos/serviços ou leia um código de barras para iniciar.
                    </div>
                </div>

                {{-- Totais e Desconto --}}
                <div class="bg-light rounded p-2 mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Subtotal</span>
                        <strong id="pdvSubtotalText">R$ 0,00</strong>
                    </div>
                    @if($canDiscount)
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <label for="pdvDiscountInput" class="mb-0">Desconto (R$)</label>
                        <input type="number" id="pdvDiscountInput" class="form-control form-control-sm text-right" style="width:110px;" min="0" step="0.01" value="0.00">
                    </div>
                    <div id="pdvDiscountReasonWrap" class="mb-1 d-none">
                        <input type="text" id="pdvDiscountReason" class="form-control form-control-sm" placeholder="Motivo do desconto (auditoria)">
                    </div>
                    @endif
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top">
                        <span class="font-weight-bold">TOTAL A PAGAR</span>
                        <span id="pdvTotalText" class="h5 mb-0 font-weight-bold text-success">R$ 0,00</span>
                    </div>
                </div>

                {{-- Pagamento Único ou Dividido --}}
                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small font-weight-bold text-muted">
                            <i class="fas fa-money-bill-wave mr-1"></i> Pagamento (único ou dividido)
                        </span>
                        <button type="button" id="pdvAddPaymentBtn" class="btn btn-xs btn-outline-success">
                            <i class="fas fa-plus mr-1"></i> Dividir pagamento
                        </button>
                    </div>
                    <div id="pdvPaymentsContainer"></div>
                    <div class="d-flex justify-content-between small mt-1">
                        <span>Total alocado: <strong id="pdvAllocatedText">R$ 0,00</strong></span>
                        <span id="pdvRemainingBadge" class="font-weight-bold text-muted">Restante: R$ 0,00</span>
                    </div>
                </div>

                <div id="pdvFeedback" class="alert d-none py-2 px-3 small mb-2" role="alert"></div>

                <button type="button" id="pdvFinishBtn" class="btn btn-success btn-block font-weight-bold" disabled>
                    <i class="fas fa-check-circle mr-1"></i> Finalizar Venda (F8)
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Modal Abrir Caixa --}}
@can('cash-register.open')
<div class="modal fade" id="pdvOpenCashModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('cash-sessions.open') }}" class="modal-content">
            @csrf
            <input type="hidden" name="redirect_to" value="pdv">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-lock-open mr-2"></i>Abrir Turno de Caixa</h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Terminal de Caixa</label>
                    <select name="cash_register_id" class="form-control" required>
                        @foreach($registers as $reg)
                            <option value="{{ $reg->id }}">{{ $reg->name }} ({{ $reg->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Saldo Inicial em Dinheiro (Fundo de Troco — R$)</label>
                    <input type="number" name="opening_balance" class="form-control" min="0" step="0.01" value="0.00" required>
                </div>
                <div class="form-group mb-0">
                    <label>Observações (opcional)</label>
                    <textarea name="notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success">Abrir Caixa</button>
            </div>
        </form>
    </div>
</div>
@endcan

@if($activeSession)
    @if($canSupply)
    <div class="modal fade" id="pdvSupplyModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('cash-sessions.supply', $activeSession) }}" class="modal-content">
                @csrf
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle mr-2"></i>Suprimento de Caixa</h5>
                    <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Valor do Suprimento (R$)</label>
                        <input type="number" name="amount" class="form-control" min="0.01" step="0.01" required>
                    </div>
                    <div class="form-group mb-0">
                        <label>Justificativa obrigatória</label>
                        <textarea name="justification" class="form-control" rows="2" required placeholder="Ex: Reforço de troco em cédulas pequenas"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-info">Registrar Suprimento</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @if($canBleed)
    <div class="modal fade" id="pdvBleedModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('cash-sessions.bleed', $activeSession) }}" class="modal-content">
                @csrf
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="fas fa-minus-circle mr-2"></i>Sangria de Caixa</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small">
                        Saldo estimado em espécie na gaveta:
                        <strong>R$ {{ number_format($sessionSummary['expected_cash_balance'] ?? 0, 2, ',', '.') }}</strong>
                    </div>
                    <div class="form-group">
                        <label>Valor da Sangria (R$)</label>
                        <input type="number" name="amount" class="form-control" min="0.01" step="0.01" required>
                    </div>
                    <div class="form-group mb-0">
                        <label>Justificativa obrigatória</label>
                        <textarea name="justification" class="form-control" rows="2" required placeholder="Ex: Retirada para cofre / depósito bancário"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning font-weight-bold">Registrar Sangria</button>
                </div>
            </form>
        </div>
    </div>
    @endif
@endif
@endsection

@push('scripts')
<script>
(function () {
    const CATALOG_URL = @json(route('pdv.catalog'));
    const TUTOR_URL = @json(route('pdv.search'));
    const TIERS_BASE = @json(url('/pdv/service-tiers'));
    const CHECKOUT_URL = @json(route('pdv.checkout'));
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const ACTIVE_CASH_SESSION_ID = @json($activeSession?->id);
    const GATEWAYS = @json($gateways->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'provider' => $g->provider])->values());

    let state = {
        tab: 'favorites',
        q: '',
        categoryId: '',
        page: 1,
        lastPage: 1,
        cart: [],
        tutor: null,
        pet: null,
        payments: [{ method: 'dinheiro', amount: 0, amount_received: '', installments: 1, use_gateway: false, gateway_id: '', confirmed: true, nsu: '', card_brand: '' }],
        idempotencyKey: generateUuid(),
        submitting: false,
    };

    function generateUuid() {
        return 'pdv-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    }

    function fmtMoney(v) {
        return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function toCents(v) { return Math.round(Number(v || 0) * 100); }
    function fromCents(c) { return Math.round(c) / 100; }

    function showFeedback(type, msg) {
        const box = document.getElementById('pdvFeedback');
        box.className = 'alert alert-' + type + ' py-2 px-3 small mb-2';
        box.textContent = msg;
        box.classList.remove('d-none');
    }

    function clearFeedback() {
        document.getElementById('pdvFeedback').classList.add('d-none');
    }

    async function loadCatalog(barcode = '') {
        const params = new URLSearchParams({
            tab: state.tab,
            q: state.q,
            category_id: state.categoryId,
            page: String(state.page),
            per_page: '24',
        });
        if (barcode) params.set('barcode', barcode);

        document.getElementById('pdvCatalogStatus').textContent = 'Buscando...';
        try {
            const res = await fetch(CATALOG_URL + '?' + params.toString(), { headers: { 'Accept': 'application/json' } });
            const data = await res.json();

            if (barcode) {
                if (data.barcode_match) {
                    addItemToCart(data.barcode_match);
                    document.getElementById('pdvBarcodeInput').value = '';
                    clearFeedback();
                } else {
                    showFeedback('warning', 'Código "' + barcode + '" não encontrado no catálogo ativo.');
                }
            }

            renderCatalog(data.items || [], data.meta || { page: 1, last_page: 1, total: 0 });
        } catch (err) {
            document.getElementById('pdvCatalogStatus').textContent = 'Erro ao carregar catálogo.';
        }
    }

    function renderCatalog(items, meta) {
        const grid = document.getElementById('pdvCatalogGrid');
        state.page = meta.page || 1;
        state.lastPage = meta.last_page || 1;

        document.getElementById('pdvCatalogStatus').textContent = (meta.total || 0) + ' item(ns)';
        document.getElementById('pdvCatalogPagerInfo').textContent = 'Página ' + state.page + ' de ' + state.lastPage;
        document.getElementById('pdvPrevPage').disabled = state.page <= 1;
        document.getElementById('pdvNextPage').disabled = state.page >= state.lastPage;

        if (!items.length) {
            grid.innerHTML = '<div class="text-muted small py-4 text-center" style="grid-column:1/-1">Nenhum item encontrado para os filtros aplicados.</div>';
            return;
        }

        grid.innerHTML = '';
        items.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pdv-item-card';
            const disabled = (item.type === 'product' && (item.is_expired || Number(item.stock) <= 0));
            btn.disabled = disabled;

            let badgeHtml = '';
            if (item.type === 'product') {
                if (item.is_expired) {
                    badgeHtml = '<span class="pdv-pill danger">Vencido</span>';
                } else if (Number(item.stock) <= 0) {
                    badgeHtml = '<span class="pdv-pill danger">Sem estoque</span>';
                } else if (item.expiring_soon) {
                    badgeHtml = '<span class="pdv-pill warn">Val: ' + item.nearest_expiration + '</span>';
                } else {
                    badgeHtml = '<span class="pdv-pill ok">Est: ' + item.stock + ' ' + item.stock_unit + '</span>';
                }
            } else {
                badgeHtml = '<span class="pdv-pill info">Serviço</span>';
            }

            btn.innerHTML = `
                <div>
                    <div class="d-flex justify-content-between align-items-start" style="gap:4px;">
                        <span class="pdv-item-name">${escapeHtml(item.name)}</span>
                    </div>
                    <div class="pdv-item-meta">${escapeHtml(item.category || '')} · ${escapeHtml(item.code || '')}</div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-1">
                    <span class="pdv-item-price">${fmtMoney(item.price)}</span>
                    ${badgeHtml}
                </div>
            `;
            btn.addEventListener('click', () => addItemToCart(item));
            grid.appendChild(btn);
        });
    }

    function escapeHtml(s) {
        return String(s || '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    async function resolveServicePrice(item) {
        if (item.type !== 'service' || !state.pet) return { price: item.price, rule: 'Preço padrão de serviço' };
        try {
            const res = await fetch(TIERS_BASE + '/' + item.id, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            const tiers = data.tiers || [];
            const exact = tiers.find((t) => t.species === state.pet.species && t.size && t.size === state.pet.size);
            if (exact) return { price: Number(exact.price), rule: 'Tabela espécie + porte' };
            const bySp = tiers.find((t) => t.species === state.pet.species && !t.size);
            if (bySp) return { price: Number(bySp.price), rule: 'Tabela por espécie' };
            return { price: Number(data.base_price || item.price), rule: 'Preço padrão de serviço' };
        } catch (e) {
            return { price: item.price, rule: 'Preço padrão de serviço' };
        }
    }

    async function addItemToCart(item) {
        clearFeedback();
        if (item.type === 'product' && item.is_expired) {
            showFeedback('danger', 'Produto "' + item.name + '" está vencido e não pode ser vendido.');
            return;
        }
        const existing = state.cart.find((c) => c.type === item.type && c.id === item.id && c.pricing_mode === 'unit');
        if (existing) {
            if (item.type === 'product' && existing.qty + 1 > Number(item.stock)) {
                showFeedback('warning', 'Estoque máximo atingido para "' + item.name + '" (' + item.stock + ').');
                return;
            }
            existing.qty += 1;
        } else {
            let price = Number(item.price || 0);
            let rule = item.pricing_rule || 'Catálogo';
            if (item.type === 'service') {
                const resolved = await resolveServicePrice(item);
                price = resolved.price;
                rule = resolved.rule;
            }
            state.cart.push({
                type: item.type,
                id: item.id,
                name: item.name,
                qty: 1,
                price: price,
                stock: item.stock,
                pricing_mode: 'unit',
                rule: rule,
                has_batch_tracking: item.has_batch_tracking,
                nearest_expiration: item.nearest_expiration,
            });
        }
        syncSinglePaymentToTotal();
        renderCart();
    }

    function getSubtotalCents() {
        return state.cart.reduce((acc, item) => acc + Math.round(Number(item.price) * Number(item.qty) * 100), 0);
    }

    function getDiscountCents() {
        const inp = document.getElementById('pdvDiscountInput');
        if (!inp) return 0;
        return Math.max(0, toCents(inp.value));
    }

    function getTotalCents() {
        return Math.max(0, getSubtotalCents() - getDiscountCents());
    }

    function syncSinglePaymentToTotal() {
        if (state.payments.length === 1) {
            state.payments[0].amount = fromCents(getTotalCents());
        }
    }

    function renderCart() {
        const list = document.getElementById('pdvCartList');
        document.getElementById('pdvCartCount').textContent = String(state.cart.length);

        if (!state.cart.length) {
            list.innerHTML = '<div class="text-center text-muted py-4 small">Selecione produtos/serviços ou leia um código de barras para iniciar.</div>';
        } else {
            list.innerHTML = '';
            state.cart.forEach((item, idx) => {
                const row = document.createElement('div');
                row.className = 'pdv-cart-row';
                const lineTotal = fromCents(Math.round(Number(item.price) * Number(item.qty) * 100));
                row.innerHTML = `
                    <div style="min-width:0;flex:1;">
                        <div class="font-weight-bold small text-truncate">${escapeHtml(item.name)}</div>
                        <div class="text-muted" style="font-size:11px;">
                            ${fmtMoney(item.price)} · ${escapeHtml(item.rule)}
                            ${item.nearest_expiration ? ' · Val: ' + escapeHtml(item.nearest_expiration) : ''}
                        </div>
                    </div>
                    <div class="d-flex align-items-center" style="gap:4px;">
                        <button type="button" class="btn btn-xs btn-outline-secondary js-dec">−</button>
                        <input type="number" class="form-control form-control-sm text-center js-qty" style="width:58px;" min="1" step="1" value="${item.qty}">
                        <button type="button" class="btn btn-xs btn-outline-secondary js-inc">+</button>
                        <strong class="small text-nowrap ml-1" style="min-width:70px;text-align:right;">${fmtMoney(lineTotal)}</strong>
                        <button type="button" class="btn btn-xs btn-outline-danger js-rem" title="Remover">&times;</button>
                    </div>
                `;
                row.querySelector('.js-dec').addEventListener('click', () => {
                    if (item.qty > 1) item.qty -= 1; else state.cart.splice(idx, 1);
                    syncSinglePaymentToTotal(); renderCart();
                });
                row.querySelector('.js-inc').addEventListener('click', () => {
                    if (item.type === 'product' && item.qty + 1 > Number(item.stock)) {
                        showFeedback('warning', 'Estoque insuficiente para aumentar quantidade.');
                        return;
                    }
                    item.qty += 1;
                    syncSinglePaymentToTotal(); renderCart();
                });
                row.querySelector('.js-qty').addEventListener('change', (e) => {
                    const v = Math.max(1, Number(e.target.value || 1));
                    if (item.type === 'product' && v > Number(item.stock)) {
                        showFeedback('warning', 'Estoque disponível: ' + item.stock);
                        e.target.value = item.qty;
                        return;
                    }
                    item.qty = v;
                    syncSinglePaymentToTotal(); renderCart();
                });
                row.querySelector('.js-rem').addEventListener('click', () => {
                    state.cart.splice(idx, 1);
                    syncSinglePaymentToTotal(); renderCart();
                });
                list.appendChild(row);
            });
        }

        const subCents = getSubtotalCents();
        const discCents = getDiscountCents();
        const totCents = getTotalCents();

        document.getElementById('pdvSubtotalText').textContent = fmtMoney(fromCents(subCents));
        document.getElementById('pdvTotalText').textContent = fmtMoney(fromCents(totCents));

        const reasonWrap = document.getElementById('pdvDiscountReasonWrap');
        if (reasonWrap) {
            reasonWrap.classList.toggle('d-none', discCents <= 0);
        }

        renderPayments();
    }

    function renderPayments() {
        const container = document.getElementById('pdvPaymentsContainer');
        container.innerHTML = '';

        state.payments.forEach((p, idx) => {
            const card = document.createElement('div');
            card.className = 'border rounded p-2 mb-2 bg-white';
            const isCredit = p.method === 'cartao_credito';
            const isCash = p.method === 'dinheiro';
            const showGatewayOpt = GATEWAYS.length > 0 && (p.method === 'pix' || p.method === 'cartao_credito' || p.method === 'cartao_debito');

            let extraHtml = '';
            if (isCash) {
                const change = p.amount_received && Number(p.amount_received) >= Number(p.amount)
                    ? fromCents(toCents(p.amount_received) - toCents(p.amount))
                    : 0;
                extraHtml = `
                    <div class="row mt-1">
                        <div class="col-6">
                            <input type="number" class="form-control form-control-sm js-received" placeholder="Recebido (R$)" min="0" step="0.01" value="${p.amount_received}">
                        </div>
                        <div class="col-6 d-flex align-items-center">
                            <small class="text-success font-weight-bold">Troco: ${fmtMoney(change)}</small>
                        </div>
                    </div>
                `;
            } else if (isCredit) {
                let opts = '';
                for (let i = 1; i <= 12; i++) {
                    opts += `<option value="${i}" ${Number(p.installments) === i ? 'selected' : ''}>${i}x</option>`;
                }
                extraHtml = `
                    <div class="row mt-1">
                        <div class="col-4"><select class="form-control form-control-sm js-installments">${opts}</select></div>
                        <div class="col-8"><input type="text" class="form-control form-control-sm js-nsu" placeholder="NSU / Autorização (opcional)" value="${escapeHtml(p.nsu)}"></div>
                    </div>
                `;
            }

            if (showGatewayOpt) {
                const gwOptions = GATEWAYS.map((g) => `<option value="${g.id}" ${String(p.gateway_id) === String(g.id) ? 'selected' : ''}>${escapeHtml(g.name)}</option>`).join('');
                extraHtml += `
                    <div class="mt-1 d-flex align-items-center justify-content-between" style="gap:6px;">
                        <label class="small mb-0"><input type="checkbox" class="js-use-gw mr-1" ${p.use_gateway ? 'checked' : ''}> Cobrar via Gateway/SmartPOS</label>
                        ${p.use_gateway ? `<select class="form-control form-control-sm js-gw-select" style="max-width:170px;">${gwOptions}</select>` : ''}
                    </div>
                `;
            }

            card.innerHTML = `
                <div class="d-flex align-items-center" style="gap:6px;">
                    <select class="form-control form-control-sm js-method" style="flex:1;">
                        <option value="dinheiro" ${p.method === 'dinheiro' ? 'selected' : ''}>Dinheiro</option>
                        <option value="pix" ${p.method === 'pix' ? 'selected' : ''}>PIX</option>
                        <option value="cartao_debito" ${p.method === 'cartao_debito' ? 'selected' : ''}>Cartão de Débito</option>
                        <option value="cartao_credito" ${p.method === 'cartao_credito' ? 'selected' : ''}>Cartão de Crédito</option>
                        <option value="boleto" ${p.method === 'boleto' ? 'selected' : ''}>Boleto</option>
                        <option value="transferencia" ${p.method === 'transferencia' ? 'selected' : ''}>Transferência</option>
                        <option value="credito_tutor" ${p.method === 'credito_tutor' ? 'selected' : ''}>Crédito do Tutor (CC)</option>
                        <option value="conta_corrente" ${p.method === 'conta_corrente' ? 'selected' : ''}>Conta-Corrente (Débito)</option>
                    </select>
                    <input type="number" class="form-control form-control-sm text-right js-amount" style="width:110px;" min="0" step="0.01" value="${Number(p.amount || 0).toFixed(2)}">
                    ${state.payments.length > 1 ? '<button type="button" class="btn btn-xs btn-outline-danger js-rem-pay">&times;</button>' : ''}
                </div>
                ${extraHtml}
            `;

            card.querySelector('.js-method').addEventListener('change', (e) => {
                p.method = e.target.value;
                if (p.method !== 'cartao_credito') p.installments = 1;
                p.confirmed = p.method !== 'boleto' && !p.use_gateway;
                renderPayments();
            });
            card.querySelector('.js-amount').addEventListener('input', (e) => {
                p.amount = Number(e.target.value || 0);
                updatePaymentTotalsOnly();
            });
            const rec = card.querySelector('.js-received');
            if (rec) rec.addEventListener('input', (e) => { p.amount_received = e.target.value; renderPayments(); });
            const inst = card.querySelector('.js-installments');
            if (inst) inst.addEventListener('change', (e) => { p.installments = Number(e.target.value || 1); });
            const nsu = card.querySelector('.js-nsu');
            if (nsu) nsu.addEventListener('input', (e) => { p.nsu = e.target.value; });
            const useGw = card.querySelector('.js-use-gw');
            if (useGw) useGw.addEventListener('change', (e) => {
                p.use_gateway = e.target.checked;
                p.confirmed = !p.use_gateway && p.method !== 'boleto';
                if (p.use_gateway && !p.gateway_id && GATEWAYS[0]) p.gateway_id = GATEWAYS[0].id;
                renderPayments();
            });
            const gwSel = card.querySelector('.js-gw-select');
            if (gwSel) gwSel.addEventListener('change', (e) => { p.gateway_id = e.target.value; });
            const remBtn = card.querySelector('.js-rem-pay');
            if (remBtn) remBtn.addEventListener('click', () => {
                state.payments.splice(idx, 1);
                syncSinglePaymentToTotal();
                renderPayments();
            });

            container.appendChild(card);
        });

        updatePaymentTotalsOnly();
    }

    function updatePaymentTotalsOnly() {
        const totalCents = getTotalCents();
        const allocCents = state.payments.reduce((acc, p) => acc + toCents(p.amount), 0);
        const diffCents = totalCents - allocCents;

        document.getElementById('pdvAllocatedText').textContent = fmtMoney(fromCents(allocCents));
        const remEl = document.getElementById('pdvRemainingBadge');
        if (diffCents === 0) {
            remEl.className = 'font-weight-bold text-success';
            remEl.textContent = 'Fechado (R$ 0,00)';
        } else if (diffCents > 0) {
            remEl.className = 'font-weight-bold text-warning';
            remEl.textContent = 'Faltam: ' + fmtMoney(fromCents(diffCents));
        } else {
            remEl.className = 'font-weight-bold text-danger';
            remEl.textContent = 'Excedente: ' + fmtMoney(fromCents(Math.abs(diffCents)));
        }

        document.getElementById('pdvFinishBtn').disabled = state.submitting || state.cart.length === 0 || diffCents !== 0;
    }

    async function finishCheckout() {
        if (state.submitting || !state.cart.length) return;
        clearFeedback();
        state.submitting = true;
        updatePaymentTotalsOnly();

        const payload = {
            idempotency_key: state.idempotencyKey,
            cash_session_id: ACTIVE_CASH_SESSION_ID,
            tutor_id: state.tutor ? state.tutor.id : null,
            pet_id: state.pet ? state.pet.id : null,
            discount: fromCents(getDiscountCents()),
            discount_reason: document.getElementById('pdvDiscountReason')?.value || null,
            items: state.cart.map((i) => ({
                type: i.type,
                id: i.id,
                qty: i.qty,
                pricing_mode: i.pricing_mode,
            })),
            payments: state.payments.map((p) => ({
                method: p.method,
                amount: Number(p.amount || 0),
                amount_received: p.amount_received !== '' ? Number(p.amount_received) : null,
                installments: Number(p.installments || 1),
                use_gateway: Boolean(p.use_gateway),
                gateway_id: p.use_gateway && p.gateway_id ? Number(p.gateway_id) : null,
                confirmed: Boolean(p.confirmed),
                nsu: p.nsu || null,
                card_brand: p.card_brand || null,
            })),
        };

        try {
            const res = await fetch(CHECKOUT_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify(payload),
            });
            const data = await res.json();

            if (!res.ok || !data.success) {
                showFeedback('danger', data.message || 'Não foi possível concluir a venda.');
                state.submitting = false;
                updatePaymentTotalsOnly();
                return;
            }

            // Venda concluída: gera nova chave para próxima venda e oferece comprovante/fatura
            state.cart = [];
            state.payments = [{ method: 'dinheiro', amount: 0, amount_received: '', installments: 1, use_gateway: false, gateway_id: '', confirmed: true, nsu: '', card_brand: '' }];
            state.idempotencyKey = generateUuid();
            state.submitting = false;
            const discInput = document.getElementById('pdvDiscountInput');
            if (discInput) discInput.value = '0.00';
            renderCart();
            loadCatalog();

            const box = document.getElementById('pdvFeedback');
            box.className = 'alert alert-success py-2 px-3 small mb-2';
            box.innerHTML = `<strong>Venda ${escapeHtml(data.invoice_number)} registrada!</strong> Total: R$ ${escapeHtml(data.total)}. `
                + `<a href="${escapeHtml(data.invoice_url)}" class="alert-link ml-1">Ver fatura</a> · `
                + `<a href="${escapeHtml(data.print_url)}" target="_blank" class="alert-link">Imprimir recibo</a>`;
            box.classList.remove('d-none');
        } catch (err) {
            showFeedback('danger', 'Erro de comunicação ao finalizar venda. Tente novamente.');
            state.submitting = false;
            updatePaymentTotalsOnly();
        }
    }

    // Event bindings
    document.querySelectorAll('.pdv-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.pdv-tab-btn').forEach((b) => b.classList.remove('active'));
            btn.classList.add('active');
            state.tab = btn.dataset.tab;
            state.page = 1;
            loadCatalog();
        });
    });

    let searchTimer = null;
    document.getElementById('pdvSearchInput').addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.q = e.target.value;
            if (state.q.trim() !== '' && state.tab === 'favorites') {
                state.tab = 'all';
                document.querySelectorAll('.pdv-tab-btn').forEach((b) => b.classList.toggle('active', b.dataset.tab === 'all'));
            }
            state.page = 1;
            loadCatalog();
        }, 220);
    });

    document.getElementById('pdvCategoryFilter').addEventListener('change', (e) => {
        state.categoryId = e.target.value;
        if (state.categoryId && state.tab === 'services') state.tab = 'products';
        state.page = 1;
        loadCatalog();
    });

    document.getElementById('pdvBarcodeInput').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const code = e.target.value.trim();
            if (code) loadCatalog(code);
        }
    });
    document.getElementById('pdvBarcodeBtn').addEventListener('click', () => {
        const code = document.getElementById('pdvBarcodeInput').value.trim();
        if (code) loadCatalog(code);
    });

    document.getElementById('pdvPrevPage').addEventListener('click', () => { if (state.page > 1) { state.page--; loadCatalog(); } });
    document.getElementById('pdvNextPage').addEventListener('click', () => { if (state.page < state.lastPage) { state.page++; loadCatalog(); } });

    const discInp = document.getElementById('pdvDiscountInput');
    if (discInp) discInp.addEventListener('input', () => { syncSinglePaymentToTotal(); renderCart(); });

    document.getElementById('pdvAddPaymentBtn').addEventListener('click', () => {
        const totalCents = getTotalCents();
        const allocCents = state.payments.reduce((acc, p) => acc + toCents(p.amount), 0);
        const rem = Math.max(0, fromCents(totalCents - allocCents));
        state.payments.push({
            method: 'pix',
            amount: rem,
            amount_received: '',
            installments: 1,
            use_gateway: false,
            gateway_id: '',
            confirmed: true,
            nsu: '',
            card_brand: '',
        });
        renderPayments();
    });

    document.getElementById('pdvClearCartBtn').addEventListener('click', () => {
        state.cart = [];
        state.idempotencyKey = generateUuid();
        state.payments = [{ method: 'dinheiro', amount: 0, amount_received: '', installments: 1, use_gateway: false, gateway_id: '', confirmed: true, nsu: '', card_brand: '' }];
        clearFeedback();
        renderCart();
    });

    document.getElementById('pdvFinishBtn').addEventListener('click', finishCheckout);

    // Tutor search
    let tutorTimer = null;
    document.getElementById('pdvTutorSearch').addEventListener('input', (e) => {
        clearTimeout(tutorTimer);
        const q = e.target.value.trim();
        const resBox = document.getElementById('pdvTutorResults');
        if (q.length < 2) { resBox.classList.add('d-none'); return; }
        tutorTimer = setTimeout(async () => {
            const r = await fetch(TUTOR_URL + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
            const tutors = await r.json();
            resBox.innerHTML = '';
            if (!tutors.length) {
                resBox.innerHTML = '<div class="list-group-item small text-muted py-1">Nenhum tutor encontrado.</div>';
            } else {
                tutors.forEach((t) => {
                    const a = document.createElement('button');
                    a.type = 'button';
                    a.className = 'list-group-item list-group-item-action py-1 px-2 small';
                    a.textContent = t.name + (t.phone ? ' · ' + t.phone : '');
                    a.addEventListener('click', () => selectTutor(t));
                    resBox.appendChild(a);
                });
            }
            resBox.classList.remove('d-none');
        }, 200);
    });

    function selectTutor(tutor) {
        state.tutor = tutor;
        state.pet = null;
        document.getElementById('pdvTutorResults').classList.add('d-none');
        document.getElementById('pdvTutorSearch').value = tutor.name;
        document.getElementById('pdvClearTutorBtn').classList.remove('d-none');
        document.getElementById('pdvSelectedTutorBox').classList.remove('d-none');
        document.getElementById('pdvSelectedTutorName').textContent = tutor.name;
        const creditInfo = Number(tutor.available_credit || 0) > 0
            ? ' · Crédito CC: ' + fmtMoney(tutor.available_credit)
            : (Number(tutor.account_balance || 0) < 0 ? ' · Débito CC: ' + fmtMoney(Math.abs(tutor.account_balance)) : '');
        document.getElementById('pdvSelectedTutorPhone').textContent = (tutor.phone || 'Sem telefone') + creditInfo;

        const petSel = document.getElementById('pdvPetSelect');
        petSel.innerHTML = '<option value="">Sem pet específico</option>';
        (tutor.pets || []).forEach((p) => {
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent = p.name + (p.species ? ' (' + p.species + ')' : '');
            petSel.appendChild(opt);
        });
    }

    document.getElementById('pdvPetSelect').addEventListener('change', (e) => {
        const id = Number(e.target.value || 0);
        state.pet = state.tutor?.pets?.find((p) => Number(p.id) === id) || null;
    });

    document.getElementById('pdvClearTutorBtn').addEventListener('click', () => {
        state.tutor = null;
        state.pet = null;
        document.getElementById('pdvTutorSearch').value = '';
        document.getElementById('pdvClearTutorBtn').classList.add('d-none');
        document.getElementById('pdvSelectedTutorBox').classList.add('d-none');
    });

    // Atalhos de teclado
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F2') { e.preventDefault(); document.getElementById('pdvSearchInput').focus(); }
        if (e.key === 'F4') { e.preventDefault(); document.getElementById('pdvBarcodeInput').focus(); }
        if (e.key === 'F8') { e.preventDefault(); finishCheckout(); }
        if (e.key === 'Escape') {
            document.getElementById('pdvTutorResults').classList.add('d-none');
        }
    });

    loadCatalog();
    renderCart();
})();
</script>
@endpush

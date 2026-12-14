@extends('layouts.adminlte', ['title' => 'Pedidos Online (WhatsApp)'])

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: 8px;">
    <div>
        <h4 class="mb-0"><i class="fab fa-whatsapp text-success mr-1"></i> Pedidos Online via WhatsApp</h4>
        <small class="text-muted">Atualização automática ativa a cada 20s • Última verificação: <span id="pollClock">{{ now()->format('H:i:s') }}</span></small>
    </div>
    <div class="d-flex flex-wrap" style="gap: 6px;">
        <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#generateLinkModal">
            <i class="fas fa-link mr-1"></i> Gerar Link para Tutor
        </button>
        @can('configuracoes')
        <a href="{{ route('online-orders.settings') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-cog mr-1"></i> Configurações
        </a>
        @endcan
    </div>
</div>

@if(!$dynamicGateway)
<div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap">
    <div>
        <i class="fas fa-exclamation-triangle mr-1"></i>
        <strong>Gateway PIX Dinâmico não configurado:</strong> cadastre e ative um gateway <code>PIX Dinâmico (PSP Externo)</code> para gerar cobranças PIX automáticas nos pedidos online.
    </div>
    @can('gateway-pagamento')
    <a href="{{ route('payment-gateways.create') }}" class="btn btn-sm btn-dark mt-2 mt-md-0">
        <i class="fas fa-plus mr-1"></i> Configurar Gateway PIX
    </a>
    @endcan
</div>
@endif

@if(session('generated_online_link'))
<div class="alert alert-success">
    <strong><i class="fab fa-whatsapp mr-1"></i> Link seguro gerado para {{ session('generated_online_tutor') }}:</strong>
    <div class="input-group input-group-sm mt-2">
        <input type="text" id="generatedLinkInput" class="form-control" readonly value="{{ session('generated_online_link') }}">
        <div class="input-group-append">
            <button type="button" class="btn btn-dark" onclick="navigator.clipboard.writeText(document.getElementById('generatedLinkInput').value); this.textContent='Copiado!';">
                Copiar link
            </button>
            <a href="{{ session('generated_online_link') }}" target="_blank" class="btn btn-outline-dark">Abrir</a>
        </div>
    </div>
</div>
@endif

{{-- Cards de Resumo --}}
<div class="row">
    <div class="col-lg-3 col-6">
        <div class="small-box bg-warning">
            <div class="inner">
                <h3 id="sumDeliveryReview">{{ $summary['awaiting_delivery_review'] }}</h3>
                <p>Entregas p/ Conferir</p>
            </div>
            <div class="icon"><i class="fas fa-map-marked-alt"></i></div>
            <a href="{{ route('online-orders.index', ['status' => \App\Models\OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW]) }}" class="small-box-footer">Filtrar <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-info">
            <div class="inner">
                <h3 id="sumAwaitingPix">{{ $summary['awaiting_payment'] }}</h3>
                <p>Aguardando PIX</p>
            </div>
            <div class="icon"><i class="fas fa-qrcode"></i></div>
            <a href="{{ route('online-orders.index', ['status' => \App\Models\OnlineOrder::STATUS_AWAITING_PAYMENT]) }}" class="small-box-footer">Filtrar <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box bg-success">
            <div class="inner">
                <h3 id="sumActiveOp">{{ $summary['active_operation'] }}</h3>
                <p>Pagos / Em Andamento</p>
            </div>
            <div class="icon"><i class="fas fa-box-open"></i></div>
            <a href="{{ route('online-orders.index', ['status' => \App\Models\OnlineOrder::STATUS_PAID]) }}" class="small-box-footer">Ver pagos <i class="fas fa-arrow-circle-right"></i></a>
        </div>
    </div>
    <div class="col-lg-3 col-6">
        <div class="small-box {{ $summary['paid_late'] > 0 ? 'bg-danger' : 'bg-teal' }}">
            <div class="inner">
                <h3 id="sumTodayTotal">R$ {{ number_format($summary['today_paid_total'], 2, ',', '.') }}</h3>
                <p>
                    Vendas Online Hoje
                    @if($summary['paid_late'] > 0)
                        <span class="badge badge-light text-danger ml-1">{{ $summary['paid_late'] }} atrasado(s)</span>
                    @endif
                </p>
            </div>
            <div class="icon"><i class="fas fa-dollar-sign"></i></div>
            <a href="{{ $summary['paid_late'] > 0 ? route('online-orders.index', ['status' => \App\Models\OnlineOrder::STATUS_PAID_LATE]) : route('invoices.index') }}" class="small-box-footer">
                {{ $summary['paid_late'] > 0 ? 'Ver pagamentos atrasados' : 'Ver faturas' }} <i class="fas fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
</div>

{{-- Filtros --}}
<div class="card card-outline card-primary">
    <div class="card-body py-2">
        <form method="GET" action="{{ route('online-orders.index') }}" class="row align-items-end">
            <div class="col-md-2 form-group mb-2">
                <label class="small mb-1">Data Início</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}">
            </div>
            <div class="col-md-2 form-group mb-2">
                <label class="small mb-1">Data Fim</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}">
            </div>
            <div class="col-md-2 form-group mb-2">
                <label class="small mb-1">Status</label>
                <select name="status" class="form-control form-control-sm">
                    <option value="">Todos</option>
                    @foreach($statusLabels as $key => $label)
                        <option value="{{ $key }}" {{ request('status') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 form-group mb-2">
                <label class="small mb-1">Modalidade</label>
                <select name="fulfillment_type" class="form-control form-control-sm">
                    <option value="">Todas</option>
                    <option value="pickup" {{ request('fulfillment_type') === 'pickup' ? 'selected' : '' }}>Retirada</option>
                    <option value="delivery" {{ request('fulfillment_type') === 'delivery' ? 'selected' : '' }}>Entrega</option>
                </select>
            </div>
            @if($branches->count() > 1)
            <div class="col-md-2 form-group mb-2">
                <label class="small mb-1">Unidade</label>
                <select name="branch_id" class="form-control form-control-sm">
                    <option value="">Todas</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string)request('branch_id') === (string)$b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="col-md-2 form-group mb-2">
                <label class="small mb-1">Tutor / Nº Pedido</label>
                <input type="text" name="tutor" class="form-control form-control-sm" value="{{ request('tutor') }}" placeholder="Nome, telefone ou WA-...">
            </div>
            <div class="col-md-12 text-right mb-1">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter mr-1"></i> Filtrar</button>
                <a href="{{ route('online-orders.index') }}" class="btn btn-outline-secondary btn-sm">Limpar</a>
            </div>
        </form>
    </div>
</div>

{{-- Tabela de Pedidos --}}
<div class="card">
    <div class="card-body table-responsive p-0">
        <table class="table table-hover table-sm mb-0">
            <thead class="thead-light">
                <tr>
                    <th>Pedido</th>
                    <th>Tutor / Contato</th>
                    <th>Itens &amp; Agendamentos</th>
                    <th>Modalidade / Endereço</th>
                    <th>Total</th>
                    <th>Pagamento</th>
                    <th>Status Operacional</th>
                    <th>Data</th>
                    <th class="text-right">Ações</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                <tr>
                    <td>
                        <strong>#{{ $order->order_number }}</strong>
                        @if($order->branch)
                            <div class="small text-muted">{{ $order->branch->name }}</div>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $order->tutor?->name ?? '-' }}</strong>
                        <div class="small text-muted">{{ $order->tutor?->phone ?? '-' }}</div>
                        @if($order->pet)
                            <span class="badge badge-light border"><i class="fas fa-paw mr-1"></i>{{ $order->pet->name }}</span>
                        @endif
                    </td>
                    <td>
                        @foreach($order->items as $item)
                            <div class="small">
                                @if($item->item_type === 'service')
                                    <i class="fas fa-calendar-check text-info"></i>
                                    {{ $item->description }}
                                    <span class="text-muted">({{ $item->scheduled_date?->format('d/m') }} {{ $item->scheduled_time }})</span>
                                @else
                                    <i class="fas fa-box text-success"></i>
                                    {{ rtrim(rtrim(number_format((float)$item->quantity, 3, ',', '.'), '0'), ',') }}× {{ $item->description }}
                                @endif
                            </div>
                        @endforeach
                    </td>
                    <td>
                        <span class="badge badge-{{ $order->fulfillment_type === 'delivery' ? 'info' : 'secondary' }}">
                            {{ $order->fulfillmentLabel() }}
                        </span>
                        @if($order->delivery_address)
                            <div class="small text-muted" style="max-width:200px; white-space:normal;">{{ \Illuminate\Support\Str::limit($order->delivery_address, 65) }}</div>
                        @endif
                    </td>
                    <td class="font-weight-bold">
                        R$ {{ number_format((float)$order->total, 2, ',', '.') }}
                        @if((float)$order->delivery_fee > 0)
                            <div class="small text-muted font-weight-normal">Entrega: R$ {{ number_format((float)$order->delivery_fee, 2, ',', '.') }}</div>
                        @endif
                    </td>
                    <td>
                        @if($order->invoice)
                            <span class="badge badge-{{ $order->invoice->status === 'paid' ? 'success' : ($order->invoice->status === 'cancelled' ? 'secondary' : 'warning') }}">
                                {{ $order->invoice->status === 'paid' ? 'Pago PIX' : ($order->invoice->status === 'cancelled' ? 'Cancelada' : 'Pendente') }}
                            </span>
                        @else
                            <span class="badge badge-light border">Aguardando liberação</span>
                        @endif
                    </td>
                    <td>
                        <span class="badge badge-{{ $order->statusBadge() }}">{{ $order->statusLabel() }}</span>
                    </td>
                    <td class="small text-muted">
                        {{ $order->created_at->format('d/m/Y H:i') }}
                    </td>
                    <td class="text-right">
                        <a href="{{ route('online-orders.show', $order) }}" class="btn btn-xs btn-primary">
                            <i class="fas fa-eye mr-1"></i> Detalhes
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">
                        Nenhum pedido online encontrado com os filtros informados.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($orders->hasPages())
    <div class="card-footer">
        {{ $orders->links() }}
    </div>
    @endif
</div>

{{-- Modal Gerar Link Seguro para Tutor --}}
<div class="modal fade" id="generateLinkModal" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ route('online-orders.generate-link') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title"><i class="fab fa-whatsapp text-success mr-1"></i> Gerar Link Seguro da Loja Online</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="generateLinkTutorSelect">Tutor *</label>
                    <select id="generateLinkTutorSelect" name="tutor_id" class="form-control" required data-no-autocomplete="1" data-no-tomselect="1" placeholder="Digite parte do nome, telefone ou CPF do tutor...">
                        <option value="">Digite para buscar o tutor...</option>
                        @foreach($tutors as $t)
                            <option value="{{ $t->id }}">{{ $t->name }} {{ $t->phone ? '— ' . $t->phone : '' }}</option>
                        @endforeach
                    </select>
                    <small class="form-text text-muted">Digite as iniciais ou qualquer parte do nome/telefone para localizar entre todos os tutores cadastrados.</small>
                </div>
                @if($branches->count() > 1)
                <div class="form-group">
                    <label>Unidade</label>
                    <select name="branch_id" class="form-control">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="form-group mb-0">
                    <label>Validade do link (dias)</label>
                    <input type="number" name="ttl_days" class="form-control" value="7" min="1" max="30">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-link mr-1"></i> Gerar Link</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function() {
    let lastSig = null;
    const pollUrl = @json(route('online-orders.poll'));

    setInterval(async () => {
        try {
            const resp = await fetch(pollUrl, { headers: { 'Accept': 'application/json' } });
            if (!resp.ok) return;
            const data = await resp.json();
            document.getElementById('pollClock').textContent = data.server_time || '';
            if (data.summary) {
                document.getElementById('sumDeliveryReview').textContent = data.summary.awaiting_delivery_review;
                document.getElementById('sumAwaitingPix').textContent = data.summary.awaiting_payment;
                document.getElementById('sumActiveOp').textContent = data.summary.active_operation;
            }
            const sig = `${data.latest_id || ''}|${data.latest_updated_at || ''}`;
            if (lastSig !== null && sig !== lastSig) {
                window.location.reload();
            }
            lastSig = sig;
        } catch (e) {}
    }, 20000);

    // Busca digitável de tutores no modal "Gerar Link para Tutor"
    const tutorSelectEl = document.getElementById('generateLinkTutorSelect');
    const searchTutorsUrl = @json(route('online-orders.search-tutors'));
    let tutorTomSelect = null;

    function initTutorSearchSelect() {
        if (!tutorSelectEl || typeof TomSelect === 'undefined') return;
        if (tutorSelectEl.tomselect) {
            tutorSelectEl.tomselect.destroy();
        }
        tutorTomSelect = new TomSelect(tutorSelectEl, {
            valueField: 'id',
            labelField: 'text',
            searchField: ['text', 'name', 'phone'],
            maxOptions: 50,
            loadThrottle: 220,
            openOnFocus: true,
            preload: 'focus',
            placeholder: 'Digite parte do nome, telefone ou CPF...',
            render: {
                no_results: function(data, escape) {
                    return '<div class="no-results p-2 text-muted small">Nenhum tutor encontrado para "' + escape(data.input) + '"</div>';
                },
                loading: function() {
                    return '<div class="p-2 text-muted small"><i class="fas fa-spinner fa-spin mr-1"></i> Buscando tutores...</div>';
                }
            },
            shouldLoad: function(query) {
                return true;
            },
            load: function(query, callback) {
                fetch(searchTutorsUrl + '?q=' + encodeURIComponent(query || ''), {
                    headers: { 'Accept': 'application/json' }
                })
                .then(r => r.json())
                .then(json => callback(json.results || []))
                .catch(() => callback());
            }
        });
    }

    if (typeof jQuery !== 'undefined') {
        jQuery('#generateLinkModal').on('shown.bs.modal', function() {
            if (!tutorTomSelect) {
                initTutorSearchSelect();
            }
            if (tutorTomSelect) {
                tutorTomSelect.focus();
            }
        });
    } else {
        initTutorSearchSelect();
    }
})();
</script>
<style>
    #generateLinkModal .ts-wrapper { width: 100%; }
    #generateLinkModal .ts-dropdown { z-index: 1080 !important; }
    #generateLinkModal .ts-control input { min-width: 140px !important; }
</style>
@endpush

@extends('layouts.online-store', ['title' => 'Catálogo Online'])

@section('header_right')
<button type="button" class="ab-btn ab-btn-sm" style="background:rgba(255,255,255,.18);color:#fff;" onclick="openCartModal()">
    <i class="fas fa-shopping-cart"></i>
    <span id="headerCartCount">0</span>
</button>
@endsection

@push('styles')
<style>
    .ab-tabs { display: flex; gap: 8px; margin-bottom: 14px; }
    .ab-tab {
        flex: 1; text-align: center; padding: 10px 12px; border-radius: 10px;
        border: 1.5px solid var(--ab-border); background: #fff; font-weight: 600;
        cursor: pointer; color: var(--ab-text);
    }
    .ab-tab.active { background: var(--ab-primary); border-color: var(--ab-primary); color: #fff; }
    .ab-item-card {
        background: #fff; border: 1px solid var(--ab-border); border-radius: 12px;
        padding: 14px; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;
    }
    .ab-floating-cart {
        position: fixed; left: 0; right: 0; bottom: 0; z-index: 45;
        background: #fff; border-top: 1px solid var(--ab-border);
        padding: 10px 16px; box-shadow: 0 -4px 16px rgba(0,0,0,.08);
        display: none;
    }
    .ab-floating-cart-inner {
        max-width: 960px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 12px;
    }
    .ab-modal-backdrop {
        position: fixed; inset: 0; background: rgba(0,0,0,.55); z-index: 60;
        display: none; align-items: flex-end; justify-content: center;
    }
    .ab-modal-backdrop.open { display: flex; }
    .ab-modal {
        background: #fff; width: 100%; max-width: 640px; max-height: 92vh; overflow-y: auto;
        border-radius: 18px 18px 0 0; padding: 18px;
    }
    @media (min-width: 720px) {
        .ab-modal-backdrop { align-items: center; padding: 16px; }
        .ab-modal { border-radius: 16px; }
    }
    .ab-slot-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(84px, 1fr)); gap: 8px; margin-top: 8px; }
    .ab-slot-btn {
        border: 1.5px solid #d1d5db; background: #fff; border-radius: 8px; padding: 8px 6px;
        text-align: center; font-weight: 600; font-size: 0.86rem; cursor: pointer;
    }
    .ab-slot-btn.selected { background: var(--ab-primary); color: #fff; border-color: var(--ab-primary); }
</style>
@endpush

@section('content')
{{-- Boas-vindas + Seleção de Pet e Unidade --}}
<div class="ab-card">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
        <div>
            <div style="font-weight:700; font-size:1.05rem;">Olá, {{ $tutor->name }}! 🐾</div>
            <div class="ab-muted">Escolha produtos e agende serviços no mesmo pedido com pagamento via PIX.</div>
        </div>
        @if($recentOrders->isNotEmpty())
            <a href="#meus-pedidos" class="ab-btn ab-btn-secondary ab-btn-sm">
                <i class="fas fa-receipt"></i> Meus pedidos ({{ $recentOrders->count() }})
            </a>
        @endif
    </div>

    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:10px; margin-top:12px;">
        <div>
            <label class="ab-label" for="selectedPetId">Pet selecionado</label>
            @php
                $speciesLabels = config('species', [
                    'canine' => 'Canino', 'feline' => 'Felino', 'avian' => 'Ave',
                    'rodent' => 'Roedor', 'reptile' => 'Réptil', 'equine' => 'Equino', 'other' => 'Outro',
                ]);
                $sizeLabels = [
                    'mini' => 'Mini', 'small' => 'Pequeno', 'medium' => 'Médio', 'large' => 'Grande', 'giant' => 'Gigante',
                ];
            @endphp
            <select id="selectedPetId" class="ab-select" onchange="onPetChanged()">
                @forelse($pets as $pet)
                    @php
                        $spPt = $speciesLabels[strtolower((string)($pet->species ?? ''))] ?? ucfirst((string)($pet->species ?? 'Pet'));
                        $szPt = $pet->size ? ($sizeLabels[strtolower((string)$pet->size)] ?? ucfirst((string)$pet->size)) : null;
                    @endphp
                    <option value="{{ $pet->id }}" {{ ($selectedPet && $selectedPet->id === $pet->id) ? 'selected' : '' }}>
                        {{ $pet->name }} ({{ $spPt }}{{ $szPt ? ' - ' . $szPt : '' }})
                    </option>
                @empty
                    <option value="">Nenhum pet cadastrado</option>
                @endforelse
            </select>
        </div>

        @if($branches->count() > 1)
        <div>
            <label class="ab-label" for="selectedBranchId">Unidade</label>
            <select id="selectedBranchId" class="ab-select">
                @foreach($branches as $b)
                    <option value="{{ $b->id }}" {{ (int)$defaultBranchId === (int)$b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                @endforeach
            </select>
        </div>
        @else
            <input type="hidden" id="selectedBranchId" value="{{ $defaultBranchId }}">
        @endif

        <div>
            <label class="ab-label" for="catalogSearch">Buscar no catálogo (clique para ver todos)</label>
            <div style="position:relative;">
                <input type="search" id="catalogSearch" class="ab-input" style="padding-right:38px; cursor:pointer;"
                       placeholder="Clique para listar ou busque produtos e serviços..."
                       onclick="openCatalogPicker()"
                       onfocus="openCatalogPicker()"
                       oninput="syncPickerFromMainSearch(this.value)">
                <button type="button" onclick="openCatalogPicker()" title="Abrir lista completa do catálogo"
                        style="position:absolute; right:8px; top:50%; transform:translateY(-50%); border:none; background:transparent; color:var(--ab-primary); cursor:pointer; font-size:1rem;">
                    <i class="fas fa-search"></i>
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Abas Produtos / Serviços --}}
<div class="ab-tabs">
    <button type="button" class="ab-tab active" id="tabBtnProducts" onclick="switchTab('products')">
        <i class="fas fa-box-open"></i> Produtos (<span id="countProducts">{{ $products->count() }}</span>)
    </button>
    <button type="button" class="ab-tab" id="tabBtnServices" onclick="switchTab('services')">
        <i class="fas fa-calendar-check"></i> Serviços (<span id="countServices">{{ $services->count() }}</span>)
    </button>
</div>

{{-- Lista de Produtos --}}
<section id="panelProducts">
    <div id="productsGrid" class="ab-grid"></div>
    <div id="productsEmpty" class="ab-card" style="display:none; text-align:center;">
        <p class="ab-muted" style="margin:0;">Nenhum produto disponível no catálogo online no momento.</p>
    </div>
</section>

{{-- Lista de Serviços --}}
<section id="panelServices" style="display:none;">
    <div id="servicesGrid" class="ab-grid"></div>
    <div id="servicesEmpty" class="ab-card" style="display:none; text-align:center;">
        <p class="ab-muted" style="margin:0;">Nenhum serviço disponível para agendamento online no momento.</p>
    </div>
</section>

{{-- Pedidos Recentes do Tutor --}}
@if($recentOrders->isNotEmpty())
<div class="ab-card" id="meus-pedidos" style="margin-top:20px;">
    <h2 style="margin:0 0 10px; font-size:1rem;"><i class="fas fa-history"></i> Seus pedidos recentes</h2>
    @foreach($recentOrders as $ord)
        <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-top:1px solid var(--ab-border); gap:8px; flex-wrap:wrap;">
            <div>
                <strong>#{{ $ord->order_number }}</strong>
                <span class="ab-muted">• {{ $ord->created_at->format('d/m/Y H:i') }} • R$ {{ number_format((float)$ord->total, 2, ',', '.') }}</span>
                <div><span class="ab-badge ab-badge-{{ $ord->statusBadge() }}">{{ $ord->statusLabel() }}</span></div>
            </div>
            <a href="{{ route('online-store.order.show', ['orderToken' => $ord->public_token]) }}" class="ab-btn ab-btn-outline ab-btn-sm">
                Acompanhar
            </a>
        </div>
    @endforeach
</div>
@endif

{{-- Barra flutuante do Carrinho --}}
<div id="floatingCartBar" class="ab-floating-cart">
    <div class="ab-floating-cart-inner">
        <div>
            <div style="font-size:0.8rem; color:var(--ab-muted);"><span id="barItemCount">0</span> item(ns) no carrinho</div>
            <div class="ab-price" id="barSubtotal">R$ 0,00</div>
        </div>
        <button type="button" class="ab-btn ab-btn-primary" onclick="openCartModal()">
            <i class="fas fa-shopping-bag"></i> Revisar Pedido
        </button>
    </div>
</div>

{{-- Modal de Seleção Completa do Catálogo (Produtos e Serviços) --}}
<div id="catalogPickerBackdrop" class="ab-modal-backdrop" onclick="if(event.target===this) closeCatalogPicker()">
    <div class="ab-modal" style="max-width: 720px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
            <h3 style="margin:0; font-size:1.08rem;">
                <i class="fas fa-store" style="color:var(--ab-primary);"></i> Catálogo Completo — Produtos e Serviços
            </h3>
            <button type="button" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="closeCatalogPicker()">Fechar</button>
        </div>

        <div style="margin-bottom:10px;">
            <input type="search" id="pickerSearchInput" class="ab-input"
                   placeholder="Digite parte do nome do produto, serviço ou categoria..."
                   oninput="renderCatalogPicker()">
        </div>

        <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px;">
            <button type="button" id="pickerFilterAll" class="ab-btn ab-btn-primary ab-btn-sm" onclick="setPickerFilter('all')">
                Todos (<span id="pickerCountAll">0</span>)
            </button>
            <button type="button" id="pickerFilterProducts" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="setPickerFilter('products')">
                <i class="fas fa-box-open"></i> Produtos (<span id="pickerCountProducts">0</span>)
            </button>
            <button type="button" id="pickerFilterServices" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="setPickerFilter('services')">
                <i class="fas fa-calendar-check"></i> Serviços (<span id="pickerCountServices">0</span>)
            </button>
        </div>

        <div id="catalogPickerList" style="max-height: 55vh; overflow-y: auto; border-top: 1px solid var(--ab-border);"></div>

        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:12px; padding-top:10px; border-top:1px solid var(--ab-border);">
            <span class="ab-muted" id="pickerCartHint">Selecione os itens desejados acima.</span>
            <button type="button" class="ab-btn ab-btn-primary ab-btn-sm" onclick="closeCatalogPicker(); openCartModal();">
                <i class="fas fa-shopping-bag"></i> Revisar Carrinho (<span id="pickerCartCount">0</span>)
            </button>
        </div>
    </div>
</div>

{{-- Modal de Agendamento de Serviço --}}
<div id="serviceModalBackdrop" class="ab-modal-backdrop" onclick="if(event.target===this) closeServiceModal()">
    <div class="ab-modal">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <h3 style="margin:0; font-size:1.08rem;" id="svcModalTitle">Agendar Serviço</h3>
            <button type="button" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="closeServiceModal()">Fechar</button>
        </div>
        <p class="ab-muted" id="svcModalPriceInfo" style="margin-top:0;"></p>

        <div style="margin-bottom:12px;">
            <label class="ab-label" for="svcPetId">Para qual pet?</label>
            <select id="svcPetId" class="ab-select">
                @foreach($pets as $pet)
                    <option value="{{ $pet->id }}">{{ $pet->name }}</option>
                @endforeach
            </select>
        </div>

        <div style="margin-bottom:12px;">
            <label class="ab-label" for="svcDate">Data desejada *</label>
            <input type="date" id="svcDate" class="ab-input" min="{{ now()->toDateString() }}" max="2100-12-31" value="{{ now()->toDateString() }}" oninput="scheduleLoadServiceSlots(false)" onchange="scheduleLoadServiceSlots(true)" onblur="scheduleLoadServiceSlots(true)">
        </div>

        <div style="margin-bottom:14px;">
            <label class="ab-label">Horários disponíveis *</label>
            <div id="svcSlotsContainer" class="ab-muted">Carregando horários...</div>
        </div>

        <button type="button" id="svcConfirmBtn" class="ab-btn ab-btn-primary ab-btn-block" disabled onclick="confirmAddService()">
            <i class="fas fa-plus-circle"></i> Adicionar Agendamento ao Carrinho
        </button>
    </div>
</div>

{{-- Modal de Revisão do Carrinho & Checkout --}}
<div id="cartModalBackdrop" class="ab-modal-backdrop" onclick="if(event.target===this) closeCartModal()">
    <div class="ab-modal">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3 style="margin:0; font-size:1.1rem;"><i class="fas fa-shopping-cart"></i> Revisar Pedido</h3>
            <button type="button" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="closeCartModal()">Fechar</button>
        </div>

        <div id="cartErrorBox" class="ab-alert ab-alert-danger" style="display:none;"></div>
        <div id="cartItemsList"></div>

        <hr style="border:none; border-top:1px solid var(--ab-border); margin:14px 0;">

        <div style="margin-bottom:12px;">
            <label class="ab-label">Modalidade de recebimento *</label>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                @if($config['pickup_enabled'])
                <label style="flex:1; min-width:140px; border:1.5px solid var(--ab-border); border-radius:10px; padding:10px; cursor:pointer; display:flex; align-items:center; gap:8px;">
                    <input type="radio" name="fulfillment_type" value="pickup" checked onchange="onFulfillmentChange()">
                    <span><strong>Retirada</strong><br><small class="ab-muted">Grátis • PIX imediato</small></span>
                </label>
                @endif
                @if($config['delivery_enabled'])
                <label style="flex:1; min-width:140px; border:1.5px solid var(--ab-border); border-radius:10px; padding:10px; cursor:pointer; display:flex; align-items:center; gap:8px;">
                    <input type="radio" name="fulfillment_type" value="delivery" {{ !$config['pickup_enabled'] ? 'checked' : '' }} onchange="onFulfillmentChange()">
                    <span><strong>Entrega</strong><br><small class="ab-muted">Taxa fixa R$ {{ number_format((float)$config['delivery_fee'], 2, ',', '.') }}</small></span>
                </label>
                @endif
            </div>
        </div>

        <div id="deliveryFieldsBox" style="display:none; margin-bottom:12px;">
            <div class="ab-alert ab-alert-info" style="font-size:0.84rem;">
                <i class="fas fa-map-marker-alt"></i>
                <strong>Conferência manual de entrega:</strong> após enviar o pedido, nossa equipe confirma o endereço e libera o QR Code PIX (com a taxa fixa) pelo WhatsApp.
            </div>
            <label class="ab-label" for="deliveryAddress">Endereço completo de entrega *</label>
            <textarea id="deliveryAddress" class="ab-textarea" rows="2" placeholder="Rua, número, bairro, complemento e referência">{{ $savedAddress }}</textarea>
            <label class="ab-label" for="deliveryNotes" style="margin-top:8px;">Observações de entrega (opcional)</label>
            <input type="text" id="deliveryNotes" class="ab-input" placeholder="Ex.: Portão azul, interfone 12">
        </div>

        <div style="margin-bottom:12px;">
            <label class="ab-label" for="orderNotes">Observações do pedido (opcional)</label>
            <input type="text" id="orderNotes" class="ab-input" placeholder="Alguma informação importante para a clínica?">
        </div>

        <div style="background:#f9fafb; border-radius:10px; padding:12px; margin-bottom:14px;">
            <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                <span>Subtotal dos itens</span>
                <strong id="summarySubtotal">R$ 0,00</strong>
            </div>
            <div id="summaryDeliveryRow" style="display:none; justify-content:space-between; margin-bottom:4px;">
                <span>Taxa fixa de entrega</span>
                <strong id="summaryDeliveryFee">R$ {{ number_format((float)$config['delivery_fee'], 2, ',', '.') }}</strong>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:1.1rem; border-top:1px solid var(--ab-border); padding-top:6px; margin-top:6px;">
                <strong>Total estimado</strong>
                <strong class="ab-price" id="summaryTotal">R$ 0,00</strong>
            </div>
        </div>

        <button type="button" id="checkoutBtn" class="ab-btn ab-btn-primary ab-btn-block" onclick="submitCheckout()">
            <i class="fas fa-check-circle"></i> <span id="checkoutBtnLabel">Finalizar Pedido e Gerar PIX</span>
        </button>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const TOKEN = @json($accessToken->token);
    const URL_CATALOG = @json(route('online-store.catalog', ['token' => $accessToken->token]));
    const URL_SLOTS = @json(route('online-store.slots', ['token' => $accessToken->token]));
    const URL_CHECKOUT = @json(route('online-store.checkout', ['token' => $accessToken->token]));
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const DELIVERY_FEE = {{ (float) $config['delivery_fee'] }};
    const PETS = @json($pets->map(fn($p) => ['id' => $p->id, 'name' => $p->name])->values());

    let PRODUCTS = @json($products->values());
    let SERVICES = @json($services->values());
    let CART = [];
    let ACTIVE_SERVICE = null;
    let SELECTED_SLOT = null;

    function fmtBRL(v) {
        return 'R$ ' + Number(v || 0).toFixed(2).replace('.', ',');
    }

    function switchTab(tab) {
        document.getElementById('panelProducts').style.display = tab === 'products' ? 'block' : 'none';
        document.getElementById('panelServices').style.display = tab === 'services' ? 'block' : 'none';
        document.getElementById('tabBtnProducts').classList.toggle('active', tab === 'products');
        document.getElementById('tabBtnServices').classList.toggle('active', tab === 'services');
    }

    function filterCatalog() {
        renderProducts();
        renderServices();
    }

    function renderProducts() {
        const q = (document.getElementById('catalogSearch').value || '').trim().toLowerCase();
        const filtered = PRODUCTS.filter(p => !q || (p.name + ' ' + (p.description || '') + ' ' + (p.category_name || '')).toLowerCase().includes(q));
        document.getElementById('countProducts').textContent = filtered.length;
        const grid = document.getElementById('productsGrid');
        const empty = document.getElementById('productsEmpty');
        if (!filtered.length) {
            grid.innerHTML = '';
            empty.style.display = 'block';
            return;
        }
        empty.style.display = 'none';
        grid.innerHTML = filtered.map(p => `
            <div class="ab-item-card">
                <div>
                    <span class="ab-badge ab-badge-secondary" style="margin-bottom:6px;">${escapeHtml(p.category_name)}</span>
                    <div style="font-weight:700; font-size:0.98rem;">${escapeHtml(p.name)}</div>
                    ${p.description ? `<div class="ab-muted" style="margin-top:4px;">${escapeHtml(p.description.slice(0, 110))}</div>` : ''}
                    <div class="ab-muted" style="margin-top:6px;">Disponível: <strong>${p.available_stock}</strong> ${escapeHtml(p.unit)}</div>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:6px;">
                    <div class="ab-price">${fmtBRL(p.unit_price)}</div>
                    <button type="button" class="ab-btn ab-btn-primary ab-btn-sm" onclick="addProductToCart(${p.id})">
                        <i class="fas fa-plus"></i> Adicionar
                    </button>
                </div>
            </div>
        `).join('');
    }

    function renderServices() {
        const q = (document.getElementById('catalogSearch').value || '').trim().toLowerCase();
        const filtered = SERVICES.filter(s => !q || (s.name + ' ' + (s.description || '') + ' ' + (s.category_name || '')).toLowerCase().includes(q));
        document.getElementById('countServices').textContent = filtered.length;
        const grid = document.getElementById('servicesGrid');
        const empty = document.getElementById('servicesEmpty');
        if (!filtered.length) {
            grid.innerHTML = '';
            empty.style.display = 'block';
            return;
        }
        empty.style.display = 'none';
        grid.innerHTML = filtered.map(s => `
            <div class="ab-item-card">
                <div>
                    <span class="ab-badge ab-badge-info" style="margin-bottom:6px;">${escapeHtml(s.category_name)} • ${s.duration_minutes} min</span>
                    <div style="font-weight:700; font-size:0.98rem;">${escapeHtml(s.name)}</div>
                    ${s.description ? `<div class="ab-muted" style="margin-top:4px;">${escapeHtml(s.description.slice(0, 110))}</div>` : ''}
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:6px;">
                    <div class="ab-price">${fmtBRL(s.unit_price)}</div>
                    <button type="button" class="ab-btn ab-btn-primary ab-btn-sm" onclick="openServiceModal(${s.id})" ${PETS.length === 0 ? 'disabled title="Cadastre um pet na clínica para agendar"' : ''}>
                        <i class="fas fa-clock"></i> Agendar
                    </button>
                </div>
            </div>
        `).join('');
    }

    async function onPetChanged() {
        const petId = document.getElementById('selectedPetId').value;
        try {
            const resp = await fetch(`${URL_CATALOG}?pet_id=${encodeURIComponent(petId)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await resp.json();
            if (data.success) {
                PRODUCTS = data.products || [];
                SERVICES = data.services || [];
                filterCatalog();
            }
        } catch (e) {}
    }

    function addProductToCart(productId) {
        const product = PRODUCTS.find(p => p.id === productId);
        if (!product) return;
        const existing = CART.find(i => i.item_type === 'product' && i.product_id === productId);
        const currentQty = existing ? existing.quantity : 0;
        if (currentQty + 1 > product.available_stock) {
            alert(`Quantidade máxima disponível para "${product.name}" é ${product.available_stock}.`);
            return;
        }
        if (existing) {
            existing.quantity += 1;
        } else {
            CART.push({
                key: 'prod_' + productId,
                item_type: 'product',
                product_id: productId,
                name: product.name,
                unit: product.unit,
                unit_price: product.unit_price,
                max_stock: product.available_stock,
                quantity: 1,
                pricing_mode: 'unit'
            });
        }
        updateCartUI();
    }

    function openServiceModal(serviceId) {
        ACTIVE_SERVICE = SERVICES.find(s => s.id === serviceId);
        if (!ACTIVE_SERVICE) return;
        SELECTED_SLOT = null;
        document.getElementById('svcModalTitle').textContent = ACTIVE_SERVICE.name;
        document.getElementById('svcModalPriceInfo').textContent = `${fmtBRL(ACTIVE_SERVICE.unit_price)} • Duração estimada: ${ACTIVE_SERVICE.duration_minutes} min (pago via PIX na confirmação)`;
        const mainPet = document.getElementById('selectedPetId').value;
        if (mainPet) document.getElementById('svcPetId').value = mainPet;
        document.getElementById('svcConfirmBtn').disabled = true;
        document.getElementById('serviceModalBackdrop').classList.add('open');
        loadServiceSlots();
    }

    function closeServiceModal() {
        document.getElementById('serviceModalBackdrop').classList.remove('open');
    }

    let SLOTS_DEBOUNCE_TIMER = null;
    let SLOTS_ABORT_CTRL = null;
    let SLOTS_REQ_SEQ = 0;

    function scheduleLoadServiceSlots(immediate = false) {
        if (SLOTS_DEBOUNCE_TIMER) {
            clearTimeout(SLOTS_DEBOUNCE_TIMER);
            SLOTS_DEBOUNCE_TIMER = null;
        }
        const delay = immediate ? 120 : 380;
        SLOTS_DEBOUNCE_TIMER = setTimeout(() => {
            loadServiceSlots();
        }, delay);
    }

    async function loadServiceSlots() {
        if (!ACTIVE_SERVICE) return;
        const container = document.getElementById('svcSlotsContainer');
        const dateEl = document.getElementById('svcDate');
        const date = (dateEl.value || '').trim();
        const minDate = dateEl.getAttribute('min') || '';
        const branchId = document.getElementById('selectedBranchId').value;

        SELECTED_SLOT = null;
        document.getElementById('svcConfirmBtn').disabled = true;

        // Enquanto o usuário ainda digita a data pelo teclado (ex.: ano incompleto 0002-12-15), aguarda sem exibir erro
        const dateMatch = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
        if (!dateMatch) {
            container.innerHTML = '<div class="ab-muted">Digite a data completa (dd/mm/aaaa) para consultar os horários disponíveis.</div>';
            return;
        }

        const yearNum = parseInt(dateMatch[1], 10);
        if (yearNum < 2000 || yearNum > 2100) {
            container.innerHTML = '<div class="ab-muted">Complete o ano com 4 dígitos (ex.: ' + (minDate ? minDate.slice(0, 4) : '2026') + ') para consultar os horários.</div>';
            return;
        }

        if (minDate && date < minDate) {
            container.innerHTML = '<div class="ab-alert ab-alert-warning" style="margin:0;">Escolha uma data igual ou posterior a hoje.</div>';
            return;
        }

        if (SLOTS_ABORT_CTRL) {
            try { SLOTS_ABORT_CTRL.abort(); } catch (e) {}
        }
        SLOTS_ABORT_CTRL = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const reqSeq = ++SLOTS_REQ_SEQ;

        container.innerHTML = 'Consultando agenda da clínica...';

        try {
            const resp = await fetch(`${URL_SLOTS}?service_id=${ACTIVE_SERVICE.id}&branch_id=${branchId}&date=${encodeURIComponent(date)}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: SLOTS_ABORT_CTRL ? SLOTS_ABORT_CTRL.signal : undefined
            });

            if (reqSeq !== SLOTS_REQ_SEQ) return;

            let data = null;
            try {
                data = await resp.json();
            } catch (parseErr) {
                container.innerHTML = '<div class="ab-alert ab-alert-danger" style="margin:0;">Erro ao consultar horários. Tente novamente.</div>';
                return;
            }

            if (!resp.ok || !data || !data.success) {
                const msg = (data && data.message) ? escapeHtml(data.message) : 'Nenhum horário disponível nesta data. Escolha outro dia.';
                container.innerHTML = `<div class="ab-alert ab-alert-warning" style="margin:0;">${msg}</div>`;
                return;
            }

            const slots = Array.isArray(data.slots) ? data.slots : [];
            if (!slots.length) {
                container.innerHTML = '<div class="ab-alert ab-alert-warning" style="margin:0;">Nenhum horário disponível nesta data. Escolha outro dia.</div>';
                return;
            }

            container.innerHTML = '<div class="ab-slot-grid">' + slots.map((s, idx) => `
                <button type="button" class="ab-slot-btn" data-slot-idx="${idx}" onclick='selectSlot(${JSON.stringify(s)}, this)'>
                    ${s.time}
                </button>
            `).join('') + '</div>';
        } catch (e) {
            if (e && e.name === 'AbortError') return;
            if (reqSeq !== SLOTS_REQ_SEQ) return;
            container.innerHTML = '<div class="ab-alert ab-alert-danger" style="margin:0;">Erro ao consultar horários. Tente novamente.</div>';
        }
    }

    function selectSlot(slot, btn) {
        SELECTED_SLOT = slot;
        document.querySelectorAll('.ab-slot-btn').forEach(b => b.classList.remove('selected'));
        btn.classList.add('selected');
        document.getElementById('svcConfirmBtn').disabled = false;
    }

    function confirmAddService() {
        if (!ACTIVE_SERVICE || !SELECTED_SLOT) return;
        const petId = parseInt(document.getElementById('svcPetId').value, 10);
        const pet = PETS.find(p => p.id === petId);
        const date = document.getElementById('svcDate').value;
        CART.push({
            key: `svc_${ACTIVE_SERVICE.id}_${petId}_${date}_${SELECTED_SLOT.time}_${Date.now()}`,
            item_type: 'service',
            service_id: ACTIVE_SERVICE.id,
            pet_id: petId,
            pet_name: pet ? pet.name : '',
            name: ACTIVE_SERVICE.name,
            unit_price: ACTIVE_SERVICE.unit_price,
            quantity: 1,
            scheduled_date: date,
            scheduled_time: SELECTED_SLOT.time,
            professional_id: SELECTED_SLOT.professional_id || null
        });
        closeServiceModal();
        updateCartUI();
    }

    function updateCartQty(idx, delta) {
        const item = CART[idx];
        if (!item) return;
        const next = item.quantity + delta;
        if (next <= 0) {
            CART.splice(idx, 1);
        } else if (item.item_type === 'product' && next > item.max_stock) {
            alert(`Estoque disponível: ${item.max_stock}`);
            return;
        } else {
            item.quantity = next;
        }
        updateCartUI();
        renderCartModalItems();
    }

    function removeCartItem(idx) {
        CART.splice(idx, 1);
        updateCartUI();
        renderCartModalItems();
    }

    function getCartSubtotal() {
        return CART.reduce((acc, i) => acc + (Number(i.unit_price) * Number(i.quantity)), 0);
    }

    function updateCartUI() {
        const count = CART.reduce((acc, i) => acc + (i.item_type === 'product' ? i.quantity : 1), 0);
        const subtotal = getCartSubtotal();
        document.getElementById('headerCartCount').textContent = count;
        document.getElementById('barItemCount').textContent = count;
        document.getElementById('barSubtotal').textContent = fmtBRL(subtotal);
        document.getElementById('floatingCartBar').style.display = CART.length > 0 ? 'block' : 'none';
    }

    function openCartModal() {
        document.getElementById('cartErrorBox').style.display = 'none';
        renderCartModalItems();
        onFulfillmentChange();
        document.getElementById('cartModalBackdrop').classList.add('open');
    }

    function closeCartModal() {
        document.getElementById('cartModalBackdrop').classList.remove('open');
    }

    function renderCartModalItems() {
        const list = document.getElementById('cartItemsList');
        if (!CART.length) {
            list.innerHTML = '<p class="ab-muted" style="text-align:center;">Seu carrinho está vazio.</p>';
            document.getElementById('checkoutBtn').disabled = true;
        } else {
            document.getElementById('checkoutBtn').disabled = false;
            list.innerHTML = CART.map((item, idx) => `
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 0; border-bottom:1px solid var(--ab-border);">
                    <div style="flex:1;">
                        <strong>${escapeHtml(item.name)}</strong>
                        ${item.item_type === 'service'
                            ? `<div class="ab-muted">Pet: ${escapeHtml(item.pet_name)} • ${item.scheduled_date.split('-').reverse().join('/')} às ${item.scheduled_time}</div>`
                            : `<div class="ab-muted">${fmtBRL(item.unit_price)} / ${escapeHtml(item.unit)}</div>`
                        }
                    </div>
                    <div style="display:flex; align-items:center; gap:6px;">
                        ${item.item_type === 'product' ? `
                            <button type="button" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="updateCartQty(${idx}, -1)">-</button>
                            <strong>${item.quantity}</strong>
                            <button type="button" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="updateCartQty(${idx}, 1)">+</button>
                        ` : `
                            <button type="button" class="ab-btn ab-btn-secondary ab-btn-sm" onclick="removeCartItem(${idx})"><i class="fas fa-trash"></i></button>
                        `}
                    </div>
                </div>
            `).join('');
        }
        recalcSummary();
    }

    function onFulfillmentChange() {
        const checked = document.querySelector('input[name="fulfillment_type"]:checked');
        const mode = checked ? checked.value : 'pickup';
        document.getElementById('deliveryFieldsBox').style.display = mode === 'delivery' ? 'block' : 'none';
        document.getElementById('summaryDeliveryRow').style.display = mode === 'delivery' ? 'flex' : 'none';
        document.getElementById('checkoutBtnLabel').textContent = mode === 'delivery'
            ? 'Enviar Pedido para Conferência de Entrega'
            : 'Finalizar Pedido e Gerar PIX';
        recalcSummary();
    }

    function recalcSummary() {
        const checked = document.querySelector('input[name="fulfillment_type"]:checked');
        const mode = checked ? checked.value : 'pickup';
        const sub = getCartSubtotal();
        const fee = mode === 'delivery' ? DELIVERY_FEE : 0;
        document.getElementById('summarySubtotal').textContent = fmtBRL(sub);
        document.getElementById('summaryDeliveryFee').textContent = fmtBRL(fee);
        document.getElementById('summaryTotal').textContent = fmtBRL(sub + fee);
    }

    async function submitCheckout() {
        if (!CART.length) return;
        const checked = document.querySelector('input[name="fulfillment_type"]:checked');
        const fulfillment = checked ? checked.value : 'pickup';
        const errBox = document.getElementById('cartErrorBox');
        errBox.style.display = 'none';

        const btn = document.getElementById('checkoutBtn');
        btn.disabled = true;

        const payload = {
            branch_id: parseInt(document.getElementById('selectedBranchId').value, 10),
            pet_id: document.getElementById('selectedPetId').value ? parseInt(document.getElementById('selectedPetId').value, 10) : null,
            fulfillment_type: fulfillment,
            delivery_address: fulfillment === 'delivery' ? document.getElementById('deliveryAddress').value : null,
            delivery_notes: fulfillment === 'delivery' ? document.getElementById('deliveryNotes').value : null,
            notes: document.getElementById('orderNotes').value,
            items: CART.map(i => ({
                item_type: i.item_type,
                product_id: i.product_id || null,
                service_id: i.service_id || null,
                pet_id: i.pet_id || null,
                quantity: i.quantity,
                pricing_mode: i.pricing_mode || 'unit',
                scheduled_date: i.scheduled_date || null,
                scheduled_time: i.scheduled_time || null,
                professional_id: i.professional_id || null
            }))
        };

        try {
            const resp = await fetch(URL_CHECKOUT, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN
                },
                body: JSON.stringify(payload)
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                errBox.textContent = data.message || 'Não foi possível concluir o pedido. Revise os itens e tente novamente.';
                errBox.style.display = 'block';
                btn.disabled = false;
                return;
            }
            window.location.href = data.redirect_url;
        } catch (e) {
            errBox.textContent = 'Erro de comunicação com o servidor. Tente novamente.';
            errBox.style.display = 'block';
            btn.disabled = false;
        }
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    // ===== Seletor Completo do Catálogo (Produtos + Serviços ao clicar em "Buscar no catálogo") =====
    let PICKER_FILTER = 'all';

    function openCatalogPicker() {
        const backdrop = document.getElementById('catalogPickerBackdrop');
        if (!backdrop) return;
        const mainInput = document.getElementById('catalogSearch');
        const pickerInput = document.getElementById('pickerSearchInput');
        if (mainInput && pickerInput && mainInput.value && !pickerInput.value) {
            pickerInput.value = mainInput.value;
        }
        backdrop.classList.add('open');
        renderCatalogPicker();
        setTimeout(() => {
            if (pickerInput) pickerInput.focus();
        }, 60);
    }

    function closeCatalogPicker() {
        const backdrop = document.getElementById('catalogPickerBackdrop');
        if (backdrop) backdrop.classList.remove('open');
        const mainInput = document.getElementById('catalogSearch');
        const pickerInput = document.getElementById('pickerSearchInput');
        if (mainInput && pickerInput) {
            mainInput.value = pickerInput.value;
            filterCatalog();
        }
    }

    function syncPickerFromMainSearch(val) {
        const pickerInput = document.getElementById('pickerSearchInput');
        if (pickerInput) pickerInput.value = val;
        filterCatalog();
        if (document.getElementById('catalogPickerBackdrop')?.classList.contains('open')) {
            renderCatalogPicker();
        }
    }

    function setPickerFilter(mode) {
        PICKER_FILTER = mode;
        ['all', 'products', 'services'].forEach(key => {
            const btn = document.getElementById(
                key === 'all' ? 'pickerFilterAll' : (key === 'products' ? 'pickerFilterProducts' : 'pickerFilterServices')
            );
            if (!btn) return;
            btn.className = 'ab-btn ab-btn-sm ' + (mode === key ? 'ab-btn-primary' : 'ab-btn-secondary');
        });
        renderCatalogPicker();
    }

    function pickerAddProduct(productId) {
        addProductToCart(productId);
        renderCatalogPicker();
    }

    function pickerScheduleService(serviceId) {
        closeCatalogPicker();
        openServiceModal(serviceId);
    }

    function renderCatalogPicker() {
        const q = (document.getElementById('pickerSearchInput')?.value || '').trim().toLowerCase();
        const matchedProducts = PRODUCTS.filter(p => !q || (p.name + ' ' + (p.description || '') + ' ' + (p.category_name || '')).toLowerCase().includes(q));
        const matchedServices = SERVICES.filter(s => !q || (s.name + ' ' + (s.description || '') + ' ' + (s.category_name || '')).toLowerCase().includes(q));

        document.getElementById('pickerCountProducts').textContent = matchedProducts.length;
        document.getElementById('pickerCountServices').textContent = matchedServices.length;
        document.getElementById('pickerCountAll').textContent = matchedProducts.length + matchedServices.length;

        const cartCount = CART.reduce((acc, i) => acc + (i.item_type === 'product' ? i.quantity : 1), 0);
        document.getElementById('pickerCartCount').textContent = cartCount;
        document.getElementById('pickerCartHint').textContent = cartCount > 0
            ? `${cartCount} item(ns) selecionado(s) — Subtotal ${fmtBRL(getCartSubtotal())}`
            : 'Clique em Adicionar ou Agendar para incluir no pedido.';

        const rows = [];
        if (PICKER_FILTER === 'all' || PICKER_FILTER === 'products') {
            matchedProducts.forEach(p => {
                const inCart = CART.find(i => i.item_type === 'product' && i.product_id === p.id);
                rows.push(`
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:10px 4px; border-bottom:1px solid var(--ab-border);">
                        <div style="flex:1; min-width:0;">
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <span class="ab-badge ab-badge-success">Produto</span>
                                <span class="ab-muted" style="font-size:0.78rem;">${escapeHtml(p.category_name)}</span>
                            </div>
                            <div style="font-weight:700; margin-top:2px;">${escapeHtml(p.name)}</div>
                            <div class="ab-muted" style="font-size:0.8rem;">
                                ${fmtBRL(p.unit_price)} • Disponível: ${p.available_stock} ${escapeHtml(p.unit)}
                                ${inCart ? ` • <strong style="color:var(--ab-primary);">No carrinho: ${inCart.quantity}</strong>` : ''}
                            </div>
                        </div>
                        <button type="button" class="ab-btn ab-btn-primary ab-btn-sm" onclick="pickerAddProduct(${p.id})">
                            <i class="fas fa-plus"></i> ${inCart ? 'Mais 1' : 'Adicionar'}
                        </button>
                    </div>
                `);
            });
        }

        if (PICKER_FILTER === 'all' || PICKER_FILTER === 'services') {
            matchedServices.forEach(s => {
                rows.push(`
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:10px 4px; border-bottom:1px solid var(--ab-border);">
                        <div style="flex:1; min-width:0;">
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <span class="ab-badge ab-badge-info">Serviço</span>
                                <span class="ab-muted" style="font-size:0.78rem;">${escapeHtml(s.category_name)} • ${s.duration_minutes} min</span>
                            </div>
                            <div style="font-weight:700; margin-top:2px;">${escapeHtml(s.name)}</div>
                            <div class="ab-muted" style="font-size:0.8rem;">${fmtBRL(s.unit_price)}</div>
                        </div>
                        <button type="button" class="ab-btn ab-btn-outline ab-btn-sm" onclick="pickerScheduleService(${s.id})" ${PETS.length === 0 ? 'disabled' : ''}>
                            <i class="fas fa-clock"></i> Agendar
                        </button>
                    </div>
                `);
            });
        }

        const listEl = document.getElementById('catalogPickerList');
        if (!rows.length) {
            listEl.innerHTML = '<div class="ab-muted" style="text-align:center; padding:24px 8px;">Nenhum produto ou serviço encontrado com esse filtro.</div>';
        } else {
            listEl.innerHTML = rows.join('');
        }
    }

    renderProducts();
    renderServices();
</script>
@endpush

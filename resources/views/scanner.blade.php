@extends('layouts.adminlte', ['title' => 'Scanner Operacional de Estoque'])

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: .5rem;">
        <div>
            <h4 class="mb-0 font-weight-bold text-dark">
                <i class="fas fa-qrcode text-success mr-1"></i> Scanner Operacional
            </h4>
            <small class="text-muted">Leitor USB (emulação de teclado), câmera nativa do navegador ou digitação manual para consulta de produtos, lotes e fracionados.</small>
        </div>
        <div class="d-flex flex-wrap" style="gap: .5rem;">
            @can('inventory-counts.view')
                <a href="{{ route('inventory-counts.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-clipboard-check mr-1"></i> Inventário Físico
                </a>
            @endcan
            @can('labels.print')
                <a href="{{ route('labels.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-barcode mr-1"></i> Etiquetas
                </a>
            @endcan
            <a href="{{ route('pdv.index') }}" class="btn btn-outline-success btn-sm">
                <i class="fas fa-cash-register mr-1"></i> Abrir PDV
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-5 mb-3">
            <div class="card card-outline card-success h-100">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-barcode mr-1"></i> Leitura / Busca Rápida</h3>
                </div>
                <div class="card-body">
                    <form id="scanner-form" autocomplete="off">
                        <div class="form-group">
                            <label for="scanner-code-input" class="font-weight-bold">Código de barras, SKU, Lote ou Recipiente</label>
                            <div class="input-group input-group-lg">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-white"><i class="fas fa-barcode text-success"></i></span>
                                </div>
                                <input
                                    type="text"
                                    id="scanner-code-input"
                                    class="form-control"
                                    placeholder="Bipe no leitor USB ou digite (ex: 789..., SKU, BATCH:1, CONT:1)"
                                    autofocus
                                >
                                <div class="input-group-append">
                                    <button type="submit" class="btn btn-success" id="scanner-submit-btn">
                                        <i class="fas fa-search"></i> Buscar
                                    </button>
                                </div>
                            </div>
                            <small class="form-text text-muted">
                                Leitores USB enviam o código + Enter automaticamente. Foque neste campo para leitura contínua.
                            </small>
                        </div>
                    </form>

                    <div class="border-top pt-3 mt-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="font-weight-bold text-muted small text-uppercase">Leitura por Câmera (Web API nativa)</span>
                            <button type="button" id="toggle-camera-btn" class="btn btn-outline-info btn-sm">
                                <i class="fas fa-camera mr-1"></i> Ativar Câmera
                            </button>
                        </div>
                        <div id="camera-container" class="d-none text-center bg-dark rounded p-2">
                            <video id="camera-video" playsinline muted style="width:100%;max-height:240px;border-radius:4px;"></video>
                            <div id="camera-status" class="small text-light mt-1">Aponte para o código de barras ou QR Code...</div>
                        </div>
                        <div id="camera-unsupported" class="alert alert-light border small text-muted mb-0 d-none">
                            <i class="fas fa-info-circle mr-1"></i> Este navegador não suporta a API nativa <code>BarcodeDetector</code>. Utilize leitor USB ou digitação manual acima.
                        </div>
                    </div>

                    <div class="border-top pt-3 mt-3">
                        <div class="font-weight-bold text-muted small text-uppercase mb-2">Últimas leituras nesta sessão</div>
                        <div id="scan-history" class="list-group list-group-flush small">
                            <div class="text-muted">Nenhuma leitura realizada ainda.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7 mb-3">
            <div class="card card-outline card-primary h-100">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-box-open mr-1"></i> Resultado da Consulta</h3>
                </div>
                <div class="card-body" id="scanner-result-panel">
                    <div class="text-center text-muted py-5">
                        <i class="fas fa-barcode fa-3x mb-3 opacity-50"></i>
                        <p class="mb-0">Escaneie ou digite um código ao lado para consultar saldo, preço vigente, validade, lotes e ações rápidas.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const lookupUrl = @json(route('scanner.lookup'));
    const form = document.getElementById('scanner-form');
    const input = document.getElementById('scanner-code-input');
    const panel = document.getElementById('scanner-result-panel');
    const historyBox = document.getElementById('scan-history');
    const toggleCameraBtn = document.getElementById('toggle-camera-btn');
    const cameraContainer = document.getElementById('camera-container');
    const cameraVideo = document.getElementById('camera-video');
    const cameraStatus = document.getElementById('camera-status');
    const cameraUnsupported = document.getElementById('camera-unsupported');

    const recentScans = [];
    let cameraStream = null;
    let cameraTimer = null;

    function esc(val) {
        return String(val ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function formatBRL(v) {
        return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function addHistory(code, status, label) {
        recentScans.unshift({ code, status, label, at: new Date().toLocaleTimeString('pt-BR') });
        if (recentScans.length > 6) recentScans.pop();

        historyBox.innerHTML = recentScans.map((item) => {
            const badge = item.status === 'found_exact'
                ? '<span class="badge badge-success">OK</span>'
                : (item.status === 'ambiguous'
                    ? '<span class="badge badge-warning">Duplicado</span>'
                    : '<span class="badge badge-danger">Não encontrado</span>');
            return `<button type="button" class="list-group-item list-group-item-action py-1 px-2 d-flex justify-content-between align-items-center" data-rescan="${esc(item.code)}">
                <span><code>${esc(item.code)}</code> — ${esc(item.label)}</span>
                <span>${badge} <small class="text-muted ml-1">${esc(item.at)}</small></span>
            </button>`;
        }).join('');

        historyBox.querySelectorAll('[data-rescan]').forEach((btn) => {
            btn.addEventListener('click', () => {
                input.value = btn.getAttribute('data-rescan');
                performLookup(input.value);
            });
        });
    }

    function renderProductCard(product, extra) {
        const stockBadge = product.stock <= product.min_stock
            ? `<span class="badge badge-danger">${esc(product.stock)} ${esc(product.stock_unit)} (Abaixo do mínimo)</span>`
            : `<span class="badge badge-success">${esc(product.stock)} ${esc(product.stock_unit)}</span>`;

        const expiryHtml = product.expiration_date
            ? (product.is_expired
                ? `<span class="badge badge-danger">Vencido em ${esc(product.expiration_date)}</span>`
                : `<span class="badge badge-info">Validade: ${esc(product.expiration_date)}</span>`)
            : '<span class="text-muted">Sem validade registrada</span>';

        let contextAlert = '';
        if (extra && extra.container) {
            contextAlert = `<div class="alert alert-info py-2 px-3 small">
                <strong><i class="fas fa-vial mr-1"></i> Recipiente Fracionado #${esc(extra.container.id)}</strong> —
                Restante: <strong>${esc(extra.container.remaining_quantity)}</strong>
                ${extra.container.expires_at ? ' · Validade após abertura: ' + esc(extra.container.expires_at) : ''}
            </div>`;
        } else if (extra && extra.batch) {
            contextAlert = `<div class="alert alert-info py-2 px-3 small">
                <strong><i class="fas fa-layer-group mr-1"></i> Lote ${esc(extra.batch.batch_number)}</strong> —
                Saldo do lote: <strong>${esc(extra.batch.remaining_quantity)}</strong>
                ${extra.batch.expiration_date ? ' · Vencimento: ' + esc(extra.batch.expiration_date) : ''}
            </div>`;
        }

        let batchesHtml = '';
        if (Array.isArray(product.batches) && product.batches.length > 0) {
            batchesHtml = `<div class="mt-3">
                <div class="small font-weight-bold text-uppercase text-muted mb-1">Lotes Ativos (FEFO)</div>
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>Lote</th><th>Validade</th><th class="text-right">Saldo</th></tr></thead>
                    <tbody>
                        ${product.batches.map((b) => `<tr>
                            <td><code>${esc(b.batch_number)}</code></td>
                            <td>${esc(b.expiration_date || '-')}</td>
                            <td class="text-right">${esc(b.remaining_quantity)}</td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </div>`;
        }

        return `
            ${contextAlert}
            <div class="d-flex flex-wrap justify-content-between align-items-start mb-2" style="gap:.5rem;">
                <div>
                    <h5 class="mb-1 font-weight-bold">${esc(product.name)}</h5>
                    <div class="small text-muted">
                        SKU: <code>${esc(product.sku || '-')}</code> ·
                        Barras: <code>${esc(product.barcode || '-')}</code>
                        ${product.category ? ' · ' + esc(product.category) : ''}
                    </div>
                </div>
                <div class="text-right">
                    <div class="h4 mb-0 text-success font-weight-bold">${formatBRL(product.sale_price)}</div>
                    <small class="text-muted">Regra: ${esc(product.pricing_rule_source || 'base')}</small>
                </div>
            </div>

            <div class="row border-top border-bottom py-2 my-2">
                <div class="col-sm-6 mb-1">
                    <div class="small text-muted">Estoque Atual</div>
                    <div>${stockBadge}</div>
                </div>
                <div class="col-sm-6 mb-1">
                    <div class="small text-muted">Validade / Fornecedor</div>
                    <div>${expiryHtml}${product.supplier ? ' · <small class="text-muted">' + esc(product.supplier) + '</small>' : ''}</div>
                </div>
            </div>

            <div class="d-flex flex-wrap mt-3" style="gap:.5rem;">
                <a href="${esc(product.urls.pdv)}" class="btn btn-success btn-sm"><i class="fas fa-cash-register mr-1"></i> Ir ao PDV</a>
                <a href="${esc(product.urls.stock_entry)}" class="btn btn-primary btn-sm"><i class="fas fa-plus-circle mr-1"></i> Entrada / Ajuste</a>
                <a href="${esc(product.urls.stock_transfer)}" class="btn btn-outline-primary btn-sm"><i class="fas fa-exchange-alt mr-1"></i> Transferir</a>
                <a href="${esc(product.urls.labels)}" class="btn btn-outline-dark btn-sm"><i class="fas fa-barcode mr-1"></i> Emitir Etiqueta</a>
                <a href="${esc(product.urls.products)}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-box mr-1"></i> Ver Cadastro</a>
            </div>
            ${batchesHtml}
        `;
    }

    async function performLookup(rawCode) {
        let code = String(rawCode || '').trim();
        if (!code) return;

        // Suporte a QR Code JSON gerado pelo próprio módulo de etiquetas
        if (code.startsWith('{') && code.endsWith('}')) {
            try {
                const parsed = JSON.parse(code);
                if (parsed && parsed.code) {
                    code = String(parsed.code);
                }
            } catch (e) {}
        }

        panel.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2 mb-0">Consultando código...</p></div>';

        try {
            const resp = await fetch(lookupUrl + '?code=' + encodeURIComponent(code), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await resp.json();

            if (data.status === 'found_exact') {
                panel.innerHTML = renderProductCard(data.product, data);
                addHistory(code, 'found_exact', data.product.name);
            } else if (data.status === 'ambiguous') {
                addHistory(code, 'ambiguous', data.candidates.length + ' itens');
                panel.innerHTML = `
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle mr-1"></i> <strong>Código ambíguo:</strong> ${esc(data.message)}
                    </div>
                    <div class="list-group">
                        ${data.candidates.map((cand, idx) => `
                            <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" data-pick-candidate="${idx}">
                                <div>
                                    <strong>${esc(cand.name)}</strong>
                                    <div class="small text-muted">SKU: ${esc(cand.sku || '-')} · Barras: ${esc(cand.barcode || '-')}</div>
                                </div>
                                <div class="text-right">
                                    <div class="font-weight-bold text-success">${formatBRL(cand.sale_price)}</div>
                                    <small class="text-muted">Estoque: ${esc(cand.stock)} ${esc(cand.stock_unit)}</small>
                                </div>
                            </button>
                        `).join('')}
                    </div>
                `;
                panel.querySelectorAll('[data-pick-candidate]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const idx = Number(btn.getAttribute('data-pick-candidate'));
                        panel.innerHTML = renderProductCard(data.candidates[idx], {});
                    });
                });
            } else {
                addHistory(code, 'not_found', 'Desconhecido');
                panel.innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-times-circle mr-1"></i> <strong>Código não localizado</strong><br>
                        ${esc(data.message || 'Nenhum registro corresponde ao código informado.')}
                    </div>
                    <div class="d-flex flex-wrap" style="gap:.5rem;">
                        <a href="${esc(data.register_url || @json(route('products.index')))}" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus mr-1"></i> Pesquisar / Cadastrar em Produtos
                        </a>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="retry-scan-btn">
                            <i class="fas fa-redo mr-1"></i> Nova Leitura
                        </button>
                    </div>
                `;
                document.getElementById('retry-scan-btn')?.addEventListener('click', () => {
                    input.value = '';
                    input.focus();
                });
            }
        } catch (err) {
            panel.innerHTML = '<div class="alert alert-danger">Falha ao consultar o código. Verifique a conexão e tente novamente.</div>';
        }

        input.select();
        input.focus();
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        performLookup(input.value);
    });

    function stopCamera() {
        if (cameraTimer) {
            clearInterval(cameraTimer);
            cameraTimer = null;
        }
        if (cameraStream) {
            cameraStream.getTracks().forEach((t) => t.stop());
            cameraStream = null;
        }
        cameraContainer.classList.add('d-none');
        toggleCameraBtn.innerHTML = '<i class="fas fa-camera mr-1"></i> Ativar Câmera';
    }

    toggleCameraBtn.addEventListener('click', async function () {
        if (cameraStream) {
            stopCamera();
            return;
        }
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            cameraUnsupported.classList.remove('d-none');
            return;
        }
        try {
            cameraUnsupported.classList.add('d-none');
            cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            cameraVideo.srcObject = cameraStream;
            await cameraVideo.play();
            cameraContainer.classList.remove('d-none');
            toggleCameraBtn.innerHTML = '<i class="fas fa-stop mr-1"></i> Parar Câmera';

            const detector = new window.BarcodeDetector({
                formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'qr_code', 'upc_a', 'upc_e']
            });

            cameraTimer = setInterval(async () => {
                if (!cameraVideo || cameraVideo.readyState < 2) return;
                try {
                    const barcodes = await detector.detect(cameraVideo);
                    if (barcodes.length > 0 && barcodes[0].rawValue) {
                        const detected = barcodes[0].rawValue;
                        cameraStatus.textContent = 'Lido: ' + detected;
                        input.value = detected;
                        stopCamera();
                        performLookup(detected);
                    }
                } catch (e) {}
            }, 450);
        } catch (err) {
            cameraUnsupported.classList.remove('d-none');
            cameraUnsupported.innerHTML = '<i class="fas fa-exclamation-circle mr-1"></i> Não foi possível acessar a câmera (' + esc(err.message) + '). Utilize leitor USB ou digitação manual.';
        }
    });
})();
</script>
@endpush

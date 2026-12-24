@extends('layouts.adminlte', ['title' => 'Dashboard'])

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dm-sans-dashboard.css') }}?v={{ filemtime(public_path('css/dm-sans-dashboard.css')) }}">
<link rel="stylesheet" href="{{ asset('css/dashboard-modernizado.css') }}?v={{ filemtime(public_path('css/dashboard-modernizado.css')) }}">
@endpush

@section('content')
@php
    $monthsPt = [1=>'jan.',2=>'fev.',3=>'mar.',4=>'abr.',5=>'mai.',6=>'jun.',7=>'jul.',8=>'ago.',9=>'set.',10=>'out.',11=>'nov.',12=>'dez.'];
    $todayLabel = 'Hoje, ' . now()->format('d') . ' ' . ($monthsPt[(int) now()->format('n')] ?? '') . ' ' . now()->format('Y');

    $hasExpiry = isset($expirySummary) && is_array($expirySummary);
    $expCount = $hasExpiry ? (int) ($expirySummary['expired_count'] ?? 0) : 0;
    $expiringCount = $hasExpiry ? (int) ($expirySummary['expiring_count'] ?? 0) : 0;
    $stages = $hasExpiry ? ($expirySummary['alert_days'] ?? []) : [];
    $stage1 = (int) ($stages['stage_1'] ?? 30);
    $stage2 = (int) ($stages['stage_2'] ?? 15);
    $stage3 = (int) ($stages['stage_3'] ?? 7);

    if ($expCount > 0 && $expiringCount > 0) {
        $expiryStatusText = $expCount . ' ' . ($expCount === 1 ? 'vencido' : 'vencidos') . ' e ' . $expiringCount . ' a vencer';
    } elseif ($expCount > 0) {
        $expiryStatusText = $expCount . ' ' . ($expCount === 1 ? 'vencido' : 'vencidos');
    } elseif ($expiringCount > 0) {
        $expiryStatusText = $expiringCount . ' a vencer';
    } else {
        $expiryStatusText = 'Nenhum lote em alerta';
    }

    $hasStats = isset($stats) && is_array($stats);
    $fmtInt = fn ($key) => ($hasStats && array_key_exists($key, $stats) && $stats[$key] !== null)
        ? number_format((int) $stats[$key], 0, ',', '.')
        : '—';
    $fmtMoney = fn ($key) => ($hasStats && array_key_exists($key, $stats) && $stats[$key] !== null)
        ? 'R$ ' . number_format((float) $stats[$key], 2, ',', '.')
        : '—';

    $kpiCards = [
        ['Consultas hoje', $fmtInt('todayAppointments'), 'green', route('appointments.index')],
        ['Total de pets', $fmtInt('totalPets'), 'peach', route('pets.index')],
        ['Receita do mês', $fmtMoney('monthRevenue'), 'lilac', route('invoices.index')],
        ['Estoque baixo', $fmtInt('lowStock'), 'rose', route('products.index')],
        ['Receita hoje', $fmtMoney('todayRevenue'), 'green', route('invoices.index')],
        ['Atendimentos hoje', $fmtInt('todayProcedures'), 'blue', route('medical-records.index')],
        ['Pets internados', $fmtInt('activeHospitalizations'), 'lilac', route('hospitalizations.index')],
        ['Parasitários atrasados', $fmtInt('overdueParasiteControls'), 'yellow', route('vaccinations.index', ['status' => 'overdue'])],
    ];

    $newAttendanceUrl = null;
    if (\Illuminate\Support\Facades\Gate::allows('prontuarios')) {
        $newAttendanceUrl = route('medical-records.create');
    } elseif (\Illuminate\Support\Facades\Gate::allows('atendimentos')) {
        $newAttendanceUrl = route('appointments.create');
    }
@endphp

<div class="dashboard-modernizado d3" id="dashboardModernizado">
    <script>
        (function(){
            var el = document.getElementById('dashboardModernizado');
            if (el && document.documentElement.dataset.k3d === 'off') {
                el.classList.remove('d3');
            }
        })();
    </script>

    {{-- FAIXA 1: ABERTURA (Saudação + Busca Global & Atalhos de Balcão + Data/Novo Atendimento) --}}
    <div class="r j dm-opening">
        <h1 class="dm-title">Um bom dia começa com cuidado.</h1>

        @include('dashboard._quick_search_bar')

        <div class="r dm-opening-right">
            @can('atendimentos')
            <a href="{{ route('appointments.index', ['date' => today()->toDateString()]) }}" class="btn blue dm-pill-action ab-interactive-3d ab-dashboard-card" title="Ver agenda de hoje">{{ $todayLabel }}</a>
            @else
            <span class="btn blue dm-pill-static dm-pill-action">{{ $todayLabel }}</span>
            @endcan
            @if($newAttendanceUrl)
            <a href="{{ $newAttendanceUrl }}" class="btn dark dm-pill-action ab-interactive-3d ab-dashboard-card">+ Novo atendimento</a>
            @endif
        </div>
    </div>

    {{-- FAIXA 2: AVISOS (40px, 3fr 2fr) --}}
    <div class="g dm-notices">
        @if(!$hasExpiry)
            <div class="tile rose" role="alert">
                <span class="dm-notice-text"><b>Validade dos produtos</b> · Erro ao consultar alertas</span>
                <b class="dm-notice-cta" aria-hidden="true">!</b>
            </div>
        @else
            <a href="{{ route('stock.expiring') }}" class="tile peach ab-interactive-3d ab-dashboard-card" title="Abrir controle de validade de produtos">
                <span class="dm-notice-text">
                    <b>Validade dos produtos</b> · {{ $expiryStatusText }} · <small>avisos {{ $stage1 }}, {{ $stage2 }} e {{ $stage3 }} dias</small>
                </span>
                <b class="dm-notice-cta" aria-hidden="true">→</b>
            </a>
        @endif

        @can('financeiro')
            @if(!$hasStats || !array_key_exists('onlineOrdersPending', $stats))
                <div class="tile rose" role="alert">
                    <span class="dm-notice-text"><b>Pedidos online</b> · Erro ao consultar</span>
                    <b class="dm-notice-cta" aria-hidden="true">!</b>
                </div>
            @else
                <a href="{{ route('online-orders.index') }}" class="tile lilac ab-interactive-3d ab-dashboard-card">
                    <span class="dm-notice-text">
                        <b>Pedidos online</b> · {{ number_format((int) $stats['onlineOrdersPending'], 0, ',', '.') }}
                        @if(($stats['onlineOrdersDeliveryReview'] ?? 0) > 0)
                            <small>· {{ (int) $stats['onlineOrdersDeliveryReview'] }} p/ conferir</small>
                        @endif
                    </span>
                    <b class="dm-notice-cta">Gerenciar pedidos →</b>
                </a>
            @endif
        @else
            <div class="tile dm-state-muted" aria-label="Pedidos online — sem permissão de acesso">
                <span class="dm-notice-text"><b>Pedidos online</b> · <small>Sem permissão</small></span>
            </div>
        @endcan
    </div>

    {{-- FAIXA 3: INDICADORES (2 linhas de 56px, 4 colunas) --}}
    <div class="g dm-kpis" aria-label="Indicadores principais">
        @foreach($kpiCards as [$label, $value, $color, $url])
        <a href="{{ $url }}" class="tile {{ $color }} ab-interactive-3d ab-dashboard-card">
            <b class="dm-kpi-label">{{ $label }}</b>
            <span class="dm-kpi-val-wrap">
                <b class="dm-kpi-val">{{ $value }}</b>
                <span class="dm-kpi-arrow" aria-hidden="true">↗</span>
            </span>
        </a>
        @endforeach
    </div>

    {{-- FAIXA 4: ÁREA DE TRABALHO (minmax(350px, 1fr), 3fr 2fr) --}}
    <div class="g dm-workspace">
        @include('dashboard._workspace_left')
        @include('dashboard._workspace_right')
    </div>
</div>
@endsection

@push('modals')
    @include('vaccination-center._modals')
@endpush

@push('scripts')
<script>
(function () {
    // 1. Alternância de abas principais (esquerda e direita) com persistência em sessionStorage
    function activateMainTab(group, targetId) {
        var matched = false;
        document.querySelectorAll('.js-dm-tab[data-tab-group="' + group + '"]').forEach(function (t) {
            var active = t.dataset.tabTarget === targetId;
            if (active) matched = true;
            t.setAttribute('aria-selected', active ? 'true' : 'false');
            t.classList.toggle('dark', active);
            t.classList.toggle('green', !active);
        });
        if (!matched) return;
        document.querySelectorAll('.dm-pane[data-pane-group="' + group + '"]').forEach(function (p) {
            p.classList.toggle('is-active', p.id === targetId);
        });
        try { sessionStorage.setItem('dm_tab_' + group, targetId); } catch (err) {}
    }

    document.addEventListener('click', function (e) {
        var tab = e.target.closest('.js-dm-tab');
        if (!tab) return;
        activateMainTab(tab.dataset.tabGroup, tab.dataset.tabTarget);
        closeAllMoreMenus();
    });

    // 2. Sub-abas de Banho e Tosa + clique nos 4 sub-indicadores
    function activateGroomSubtab(targetId) {
        var matched = false;
        document.querySelectorAll('.js-dm-subtab').forEach(function (b) {
            var active = b.dataset.subtabTarget === targetId;
            if (active) matched = true;
            b.classList.toggle('is-sub-active', active);
            b.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (!matched) return;
        document.querySelectorAll('.dm-subpane').forEach(function (p) {
            p.classList.toggle('is-active', p.id === targetId);
        });
        try { sessionStorage.setItem('dm_subtab_groom', targetId); } catch (err) {}
    }

    document.addEventListener('click', function (e) {
        var sub = e.target.closest('.js-dm-subtab, .js-dm-subtab-jump');
        if (!sub) return;
        activateGroomSubtab(sub.dataset.subtabTarget);
    });

    // Restaura a aba ativa após recarregamento (ex.: após registrar notificação manual)
    try {
        var savedLeft = sessionStorage.getItem('dm_tab_left');
        var savedRight = sessionStorage.getItem('dm_tab_right');
        var savedSub = sessionStorage.getItem('dm_subtab_groom');
        if (savedLeft) activateMainTab('left', savedLeft);
        if (savedRight) activateMainTab('right', savedRight);
        if (savedSub) activateGroomSubtab(savedSub);
    } catch (err) {}

    // 3. Menu "•••" de mais ações na tabela de Vacinações (posicionamento seguro contra clip)
    function closeAllMoreMenus() {
        document.querySelectorAll('.dm-more-menu.is-open').forEach(function (m) {
            m.classList.remove('is-open');
        });
        document.querySelectorAll('.js-dm-more-trigger[aria-expanded="true"]').forEach(function (b) {
            b.setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('.js-dm-more-trigger');
        if (trigger) {
            e.stopPropagation();
            var menu = document.getElementById(trigger.dataset.menuId);
            if (!menu) return;
            var wasOpen = menu.classList.contains('is-open');
            closeAllMoreMenus();
            if (!wasOpen) {
                var rect = trigger.getBoundingClientRect();
                menu.classList.add('is-open');
                var menuH = menu.offsetHeight || 160;
                var menuW = menu.offsetWidth || 210;
                var top = (rect.bottom + menuH + 8 > window.innerHeight) ? Math.max(8, rect.top - menuH - 6) : (rect.bottom + 6);
                var left = Math.max(8, Math.min(rect.right - menuW, window.innerWidth - menuW - 8));
                menu.style.top = top + 'px';
                menu.style.left = left + 'px';
                trigger.setAttribute('aria-expanded', 'true');
            }
            return;
        }
        if (!e.target.closest('.dm-more-menu')) {
            closeAllMoreMenus();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAllMoreMenus();
    });

    // 4. Pesquisa, ordenação e paginação na tabela de Vacinações
    (function initVacTable() {
        var tbody = document.getElementById('dmVacTbody');
        if (!tbody) return;
        var allRows = Array.from(tbody.querySelectorAll('tr[data-vac-row="1"]'));
        var searchInput = document.getElementById('dmVacSearch');
        var perPageSelect = document.getElementById('dmVacPerPage');
        var counterEl = document.getElementById('dmVacCounter');
        var pageInfoEl = document.getElementById('dmVacPageInfo');
        var prevBtn = document.getElementById('dmVacPrev');
        var nextBtn = document.getElementById('dmVacNext');

        var state = { query: '', perPage: 2, page: 1, sortKey: null, sortDir: 1 };

        function render() {
            var q = state.query.trim().toLowerCase();
            var filtered = allRows.filter(function (row) {
                return !q || (row.dataset.search || '').indexOf(q) !== -1;
            });

            if (state.sortKey) {
                filtered.sort(function (a, b) {
                    var av = (a.dataset[state.sortKey] || '');
                    var bv = (b.dataset[state.sortKey] || '');
                    return av.localeCompare(bv, 'pt-BR') * state.sortDir;
                });
                filtered.forEach(function (row) { tbody.appendChild(row); });
            }

            var total = filtered.length;
            var per = state.perPage === 'all' ? Math.max(total, 1) : parseInt(state.perPage, 10) || 2;
            var totalPages = Math.max(1, Math.ceil(total / per));
            if (state.page > totalPages) state.page = totalPages;
            var start = (state.page - 1) * per;
            var end = start + per;

            allRows.forEach(function (r) { r.style.display = 'none'; });
            filtered.slice(start, end).forEach(function (r) { r.style.display = ''; });

            var shownStart = total === 0 ? 0 : start + 1;
            var shownEnd = Math.min(end, total);
            if (counterEl) {
                counterEl.textContent = total === 0
                    ? 'Nenhum registro encontrado'
                    : (shownStart === 1 && shownEnd === total
                        ? 'Mostrando ' + total + ' de ' + total + ' registro' + (total === 1 ? '' : 's')
                        : 'Mostrando ' + shownStart + '–' + shownEnd + ' de ' + total + ' registros');
            }
            if (pageInfoEl) pageInfoEl.textContent = state.page + '/' + totalPages;
            if (prevBtn) prevBtn.disabled = state.page <= 1;
            if (nextBtn) nextBtn.disabled = state.page >= totalPages;
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                state.query = this.value;
                state.page = 1;
                render();
            });
        }
        if (perPageSelect) {
            perPageSelect.addEventListener('change', function () {
                state.perPage = this.value;
                state.page = 1;
                render();
            });
        }
        if (prevBtn) prevBtn.addEventListener('click', function () { state.page = Math.max(1, state.page - 1); render(); });
        if (nextBtn) nextBtn.addEventListener('click', function () { state.page += 1; render(); });

        document.querySelectorAll('#dashboardVacTable th[data-vac-sort]').forEach(function (th) {
            function toggleSort() {
                var key = th.dataset.vacSort;
                if (state.sortKey === key) {
                    state.sortDir *= -1;
                } else {
                    state.sortKey = key;
                    state.sortDir = 1;
                }
                state.page = 1;
                render();
            }
            th.addEventListener('click', toggleSort);
            th.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    toggleSort();
                }
            });
        });

        render();
    })();

    // 5. Pesquisa e paginação na aba de Aniversariantes
    (function initBdayList() {
        var list = document.getElementById('dmBdayList');
        if (!list) return;
        var allItems = Array.from(list.querySelectorAll('[data-bday-row="1"]'));
        var searchInput = document.getElementById('dmBdaySearch');
        var pageInfoEl = document.getElementById('dmBdayPageInfo');
        var prevBtn = document.getElementById('dmBdayPrev');
        var nextBtn = document.getElementById('dmBdayNext');

        var state = { query: '', perPage: 3, page: 1 };

        function render() {
            var q = state.query.trim().toLowerCase();
            var filtered = allItems.filter(function (el) {
                return !q || (el.dataset.search || '').indexOf(q) !== -1;
            });
            var total = filtered.length;
            var totalPages = Math.max(1, Math.ceil(total / state.perPage));
            if (state.page > totalPages) state.page = totalPages;
            var start = (state.page - 1) * state.perPage;
            var end = start + state.perPage;

            allItems.forEach(function (el) { el.style.display = 'none'; });
            filtered.slice(start, end).forEach(function (el) { el.style.display = ''; });

            if (pageInfoEl) pageInfoEl.textContent = state.page + '/' + totalPages;
            if (prevBtn) prevBtn.disabled = state.page <= 1;
            if (nextBtn) nextBtn.disabled = state.page >= totalPages;
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                state.query = this.value;
                state.page = 1;
                render();
            });
        }
        if (prevBtn) prevBtn.addEventListener('click', function () { state.page = Math.max(1, state.page - 1); render(); });
        if (nextBtn) nextBtn.addEventListener('click', function () { state.page += 1; render(); });

        render();
    })();

    // 6. Preservação da ação rápida de avanço de status de Banho e Tosa
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-dash-groom-status');
        if (!btn) return;
        var id = btn.dataset.id;
        var status = btn.dataset.status;
        btn.disabled = true;
        fetch('/grooming-board/' + id + '/status', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            },
            body: JSON.stringify({ status: status })
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d && d.success) {
                location.reload();
            } else {
                btn.disabled = false;
            }
        })
        .catch(function () { btn.disabled = false; });
    });

    // 7. Busca Global + Atalhos de Balcão (Ctrl+F / Cmd+F + resultados em tempo real)
    (function initGlobalSearch() {
        var wrap = document.getElementById('dmGlobalSearch');
        var input = document.getElementById('dmGlobalSearchInput');
        var clearBtn = document.getElementById('dmGlobalSearchClear');
        var resultsBox = document.getElementById('dmGlobalSearchResults');
        if (!wrap || !input || !resultsBox) return;

        var searchUrl = wrap.dataset.searchUrl || '/dashboard/quick-search';
        var debounceTimer = null;
        var activeController = null;
        var activeIndex = -1;

        function closeResults() {
            resultsBox.hidden = true;
            resultsBox.innerHTML = '';
            input.setAttribute('aria-expanded', 'false');
            activeIndex = -1;
        }

        function syncClearBtn() {
            if (clearBtn) {
                clearBtn.hidden = input.value.trim() === '';
            }
        }

        function setActiveOption(nextIdx) {
            var options = Array.prototype.slice.call(resultsBox.querySelectorAll('a.dm-gs-item'));
            if (!options.length) {
                activeIndex = -1;
                return;
            }
            activeIndex = ((nextIdx % options.length) + options.length) % options.length;
            options.forEach(function (el, i) {
                el.classList.toggle('is-active', i === activeIndex);
                el.setAttribute('aria-selected', i === activeIndex ? 'true' : 'false');
            });
            options[activeIndex].scrollIntoView({ block: 'nearest' });
        }

        function renderGroup(title, iconClass, items) {
            if (!items || !items.length) return null;
            var section = document.createElement('div');
            section.className = 'dm-gs-group';

            var heading = document.createElement('div');
            heading.className = 'dm-gs-heading';
            heading.textContent = title;
            section.appendChild(heading);

            items.forEach(function (item) {
                var a = document.createElement('a');
                a.href = item.url;
                a.className = 'dm-gs-item';
                a.setAttribute('role', 'option');
                a.setAttribute('aria-selected', 'false');

                var ico = document.createElement('span');
                ico.className = 'dm-gs-ico';
                ico.innerHTML = '<i class="' + iconClass + '" aria-hidden="true"></i>';
                a.appendChild(ico);

                var meta = document.createElement('span');
                meta.className = 'dm-gs-meta';

                var nameEl = document.createElement('strong');
                nameEl.className = 'dm-gs-name';
                nameEl.textContent = item.name || '';
                meta.appendChild(nameEl);

                if (item.subtitle) {
                    var subEl = document.createElement('small');
                    subEl.className = 'dm-gs-sub';
                    subEl.textContent = item.subtitle;
                    meta.appendChild(subEl);
                }
                a.appendChild(meta);

                if (item.badge) {
                    var badge = document.createElement('span');
                    badge.className = 'dm-gs-badge';
                    badge.textContent = item.badge;
                    a.appendChild(badge);
                }

                section.appendChild(a);
            });

            return section;
        }

        function renderResults(data, query) {
            resultsBox.innerHTML = '';
            activeIndex = -1;

            var petsGroup = renderGroup('Pets', 'fas fa-paw', data.pets);
            var tutorsGroup = renderGroup('Tutores', 'fas fa-user', data.tutors);

            if (!petsGroup && !tutorsGroup) {
                var empty = document.createElement('div');
                empty.className = 'dm-gs-empty';
                empty.textContent = 'Nenhum pet ou tutor encontrado para "' + query + '".';
                resultsBox.appendChild(empty);
            } else {
                if (petsGroup) resultsBox.appendChild(petsGroup);
                if (tutorsGroup) resultsBox.appendChild(tutorsGroup);
            }

            resultsBox.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function runSearch(rawQuery) {
            var q = (rawQuery || '').trim();
            syncClearBtn();

            if (q.length < 2) {
                if (activeController) {
                    activeController.abort();
                    activeController = null;
                }
                closeResults();
                return;
            }

            if (activeController) activeController.abort();
            activeController = typeof AbortController !== 'undefined' ? new AbortController() : null;

            resultsBox.innerHTML = '<div class="dm-gs-loading"><i class="fas fa-spinner fa-spin mr-1" aria-hidden="true"></i> Buscando...</div>';
            resultsBox.hidden = false;
            input.setAttribute('aria-expanded', 'true');

            var fetchOpts = { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
            if (activeController) fetchOpts.signal = activeController.signal;

            fetch(searchUrl + '?q=' + encodeURIComponent(q), fetchOpts)
                .then(function (r) { return r.ok ? r.json() : { pets: [], tutors: [] }; })
                .then(function (data) {
                    if (input.value.trim() !== q) return;
                    renderResults(data || { pets: [], tutors: [] }, q);
                })
                .catch(function (err) {
                    if (err && err.name === 'AbortError') return;
                    closeResults();
                });
        }

        input.addEventListener('input', function () {
            syncClearBtn();
            clearTimeout(debounceTimer);
            var val = input.value;
            debounceTimer = setTimeout(function () { runSearch(val); }, 180);
        });

        input.addEventListener('focus', function () {
            if (input.value.trim().length >= 2 && resultsBox.hidden) {
                runSearch(input.value);
            }
        });

        input.addEventListener('keydown', function (e) {
            if (resultsBox.hidden) {
                if (e.key === 'Escape') {
                    input.value = '';
                    syncClearBtn();
                    input.blur();
                }
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActiveOption(activeIndex + 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActiveOption(activeIndex <= 0 ? -1 : activeIndex - 1);
            } else if (e.key === 'Enter') {
                var options = resultsBox.querySelectorAll('a.dm-gs-item');
                if (activeIndex >= 0 && options[activeIndex]) {
                    e.preventDefault();
                    window.location.href = options[activeIndex].href;
                } else if (options.length === 1) {
                    e.preventDefault();
                    window.location.href = options[0].href;
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeResults();
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                input.value = '';
                syncClearBtn();
                closeResults();
                input.focus();
            });
        }

        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) {
                closeResults();
            }
        });

        // Atalho de teclado Ctrl+F / Cmd+F (e "/" fora de campos de texto) para focar a Busca Global
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 'f') {
                e.preventDefault();
                input.focus();
                input.select();
                return;
            }
            if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey) {
                var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
                var isEditable = tag === 'input' || tag === 'textarea' || tag === 'select' || (document.activeElement && document.activeElement.isContentEditable);
                if (!isEditable) {
                    e.preventDefault();
                    input.focus();
                    input.select();
                }
            }
        });
    })();
})();
</script>
@endpush

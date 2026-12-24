@php
    $hasUnread = $unreadCount > 0;
    $badgeDisplay = $unreadCount > 9 ? '9+' : (string) $unreadCount;
    $readUrl = route('notifications.grooming.read');
    $boardUrl = route('grooming-board.index');
    $dashGroomUrl = route('dashboard') . '#painel-banho-tosa';
@endphp

<li class="nav-item ab-bell-nav-item"
    id="abGroomingNotifRoot"
    data-read-url="{{ $readUrl }}"
    data-unread-count="{{ $unreadCount }}">
    <button type="button"
            id="abGroomingNotifBtn"
            class="nav-link dm-nav-btn yellow ab-bell-trigger {{ $hasUnread ? 'is-unread' : '' }}"
            aria-haspopup="true"
            aria-expanded="false"
            aria-controls="abGroomingNotifDropdown"
            title="Lembretes de Banho e Tosa"
            aria-label="Lembretes de Banho e Tosa ({{ $unreadCount }} não lidos)">
        {{-- Sino 3D Dourado à esquerda, próximo ao texto "Lembretes" --}}
        <span class="ab-bell-wrap {{ $hasUnread ? 'is-unread' : '' }}" id="abBellWrap" aria-hidden="true">
            <span class="ab-bell-glow"></span>
            <svg class="ab-bell-svg" viewBox="0 0 36 36" width="22" height="22" focusable="false">
                <defs>
                    <linearGradient id="abGoldBody" x1="18%" y1="8%" x2="86%" y2="92%">
                        <stop offset="0%" stop-color="#FFF7CC"/>
                        <stop offset="28%" stop-color="#FDE047"/>
                        <stop offset="65%" stop-color="#F59E0B"/>
                        <stop offset="100%" stop-color="#B45309"/>
                    </linearGradient>
                    <linearGradient id="abGoldRim" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#92400E"/>
                        <stop offset="35%" stop-color="#FBBF24"/>
                        <stop offset="65%" stop-color="#FEF08A"/>
                        <stop offset="100%" stop-color="#78350F"/>
                    </linearGradient>
                    <radialGradient id="abGoldShine" cx="34%" cy="28%" r="48%">
                        <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.92"/>
                        <stop offset="55%" stop-color="#FEF08A" stop-opacity="0.28"/>
                        <stop offset="100%" stop-color="#F59E0B" stop-opacity="0"/>
                    </radialGradient>
                    <radialGradient id="abClapper" cx="35%" cy="30%" r="65%">
                        <stop offset="0%" stop-color="#FEF08A"/>
                        <stop offset="55%" stop-color="#D97706"/>
                        <stop offset="100%" stop-color="#78350F"/>
                    </radialGradient>
                </defs>
                {{-- Argola superior --}}
                <circle cx="18" cy="5.2" r="2.6" fill="none" stroke="#B45309" stroke-width="1.8"/>
                {{-- Badalo 3D inferior --}}
                <circle cx="18" cy="29.4" r="3.4" fill="url(#abClapper)" stroke="#78350F" stroke-width="0.9"/>
                {{-- Corpo principal do sino 3D --}}
                <path d="M18 6.8 C12.4 6.8 9.2 10.6 9.2 16.4 C9.2 20.6 7.8 23.1 5.6 25.0 C4.9 25.6 5.3 26.8 6.3 26.8 L29.7 26.8 C30.7 26.8 31.1 25.6 30.4 25.0 C28.2 23.1 26.8 20.6 26.8 16.4 C26.8 10.6 23.6 6.8 18 6.8 Z"
                      fill="url(#abGoldBody)" stroke="#92400E" stroke-width="1.05" stroke-linejoin="round"/>
                {{-- Brilho especular 3D --}}
                <path d="M16.8 8.3 C13.2 8.9 11.0 11.7 10.8 16.4 C10.7 19.6 9.8 21.8 8.4 23.8 L15.5 23.8 C14.6 19.2 14.9 13.0 16.8 8.3 Z"
                      fill="url(#abGoldShine)"/>
                {{-- Borda inferior com volume --}}
                <rect x="5.4" y="25.0" width="25.2" height="2.4" rx="1.2" fill="url(#abGoldRim)"/>
            </svg>

            {{-- Badge vermelho vibrante com onda pulsante (somente quando count > 0) --}}
            <span id="abBellBadge" class="ab-bell-badge" {{ $hasUnread ? '' : 'hidden' }}>
                <span class="ab-bell-badge-ping"></span>
                <span class="ab-bell-badge-num" id="abBellBadgeNum">{{ $badgeDisplay }}</span>
            </span>
        </span>

        <span>Lembretes<span class="sr-only"> de Banho e Tosa</span></span>
    </button>

    {{-- Dropdown interativo de notificações de Banho e Tosa --}}
    <div id="abGroomingNotifDropdown"
         class="ab-bell-dropdown menu-3d"
         role="region"
         aria-label="Notificações de Banho e Tosa"
         hidden>
        <div class="ab-bell-dd-header">
            <div class="ab-bell-dd-title">
                <i class="fas fa-bath text-teal mr-1" aria-hidden="true"></i>
                <span>Banho &amp; Tosa</span>
                <span id="abBellHeaderPill" class="ab-bell-header-pill" {{ $hasUnread ? '' : 'hidden' }}>
                    <span id="abBellHeaderCount">{{ $unreadCount }}</span> {{ $unreadCount === 1 ? 'não lido' : 'não lidos' }}
                </span>
            </div>
            <button type="button"
                    id="abBellMarkAllBtn"
                    class="ab-bell-mark-all-btn"
                    {{ $hasUnread ? '' : 'hidden' }}>
                <i class="fas fa-check-double mr-1" aria-hidden="true"></i>Marcar todos como lidos
            </button>
        </div>

        <div class="ab-bell-dd-summary">
            <a href="{{ $dashGroomUrl }}" class="ab-bell-summary-chip">
                <i class="fas fa-clock text-danger mr-1" aria-hidden="true"></i>
                <strong>{{ $todayCount }}</strong> hoje
            </a>
            <a href="{{ $dashGroomUrl }}" class="ab-bell-summary-chip">
                <i class="fas fa-calendar-day text-info mr-1" aria-hidden="true"></i>
                <strong>{{ $tomorrowCount }}</strong> amanhã
            </a>
        </div>

        <div id="abBellList" class="ab-bell-dd-list">
            @forelse($items as $item)
                <div class="ab-bell-item" data-appointment-id="{{ $item['id'] }}">
                    <a href="{{ $item['url'] }}" class="ab-bell-item-main js-ab-bell-open" data-id="{{ $item['id'] }}">
                        <div class="ab-bell-item-top">
                            <strong class="ab-bell-pet">{{ $item['pet_name'] }}</strong>
                            <span class="ab-bell-breed">{{ $item['breed'] }}</span>
                            <span class="ab-bell-time">{{ $item['day_label'] }} · {{ $item['time'] }}</span>
                        </div>
                        <div class="ab-bell-item-sub">
                            {{ $item['service'] }} · Tutor: {{ $item['tutor_name'] }}
                        </div>
                    </a>
                    <button type="button"
                            class="ab-bell-read-one-btn js-ab-bell-read-one"
                            data-id="{{ $item['id'] }}"
                            title="Marcar este agendamento como lido">
                        <i class="fas fa-check mr-1" aria-hidden="true"></i>Marcar como lido
                    </button>
                </div>
            @empty
                <div class="ab-bell-empty" id="abBellEmptyState">
                    <i class="fas fa-check-circle text-success mb-1" aria-hidden="true"></i>
                    <div>Todos os lembretes de Banho &amp; Tosa foram lidos.</div>
                </div>
            @endforelse
        </div>

        <div class="ab-bell-dd-footer">
            <a href="{{ $boardUrl }}" class="ab-bell-footer-link">
                Abrir Quadro Banho &amp; Tosa →
            </a>
        </div>
    </div>
</li>

<script>
(function () {
    if (window.__abGroomingNotifBound) return;
    window.__abGroomingNotifBound = true;

    function initBell() {
        var root = document.getElementById('abGroomingNotifRoot');
        var btn = document.getElementById('abGroomingNotifBtn');
        var wrap = document.getElementById('abBellWrap');
        var badge = document.getElementById('abBellBadge');
        var badgeNum = document.getElementById('abBellBadgeNum');
        var dropdown = document.getElementById('abGroomingNotifDropdown');
        var headerPill = document.getElementById('abBellHeaderPill');
        var headerCount = document.getElementById('abBellHeaderCount');
        var markAllBtn = document.getElementById('abBellMarkAllBtn');
        var listEl = document.getElementById('abBellList');

        if (!root || !btn || !dropdown || btn.dataset.bellBound) return;
        btn.dataset.bellBound = '1';

        var readUrl = root.dataset.readUrl;
        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        function renderEmptyState() {
            if (!listEl) return;
            listEl.innerHTML = '<div class="ab-bell-empty" id="abBellEmptyState">' +
                '<i class="fas fa-check-circle text-success mb-1" aria-hidden="true"></i>' +
                '<div>Todos os lembretes de Banho &amp; Tosa foram lidos.</div>' +
                '</div>';
        }

        function applyUnreadCount(count) {
            var n = Math.max(0, parseInt(count, 10) || 0);
            var has = n > 0;
            root.dataset.unreadCount = String(n);
            btn.classList.toggle('is-unread', has);
            if (wrap) wrap.classList.toggle('is-unread', has);
            btn.setAttribute('aria-label', 'Lembretes de Banho e Tosa (' + n + ' não lidos)');

            if (badge) badge.hidden = !has;
            if (badgeNum) badgeNum.textContent = n > 9 ? '9+' : String(n);
            if (headerPill) {
                headerPill.hidden = !has;
                if (headerCount) {
                    headerPill.innerHTML = '<span id="abBellHeaderCount">' + n + '</span> ' + (n === 1 ? 'não lido' : 'não lidos');
                    headerCount = document.getElementById('abBellHeaderCount');
                }
            }
            if (markAllBtn) markAllBtn.hidden = !has;

            if (!has && listEl && !listEl.querySelector('.ab-bell-item')) {
                renderEmptyState();
            }
        }

        function setOpen(open) {
            dropdown.hidden = !open;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        function sendMarkRead(appointmentId) {
            var body = appointmentId ? { appointment_id: Number(appointmentId) } : {};
            return fetch(readUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            }).then(function (r) {
                return r.ok ? r.json() : null;
            });
        }

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            setOpen(dropdown.hidden);
        });

        if (markAllBtn) {
            markAllBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                markAllBtn.disabled = true;
                sendMarkRead(null).then(function (data) {
                    markAllBtn.disabled = false;
                    if (data && data.success) {
                        renderEmptyState();
                        applyUnreadCount(data.unread_count ?? 0);
                    }
                }).catch(function () {
                    markAllBtn.disabled = false;
                });
            });
        }

        dropdown.addEventListener('click', function (e) {
            var readOneBtn = e.target.closest('.js-ab-bell-read-one');
            if (readOneBtn) {
                e.preventDefault();
                e.stopPropagation();
                var id = readOneBtn.dataset.id;
                readOneBtn.disabled = true;
                sendMarkRead(id).then(function (data) {
                    if (data && data.success) {
                        var row = readOneBtn.closest('.ab-bell-item');
                        if (row) row.remove();
                        if (listEl && !listEl.querySelector('.ab-bell-item')) {
                            renderEmptyState();
                        }
                        applyUnreadCount(data.unread_count ?? 0);
                    } else {
                        readOneBtn.disabled = false;
                    }
                }).catch(function () {
                    readOneBtn.disabled = false;
                });
                return;
            }

            var openLink = e.target.closest('.js-ab-bell-open');
            if (openLink) {
                var targetHref = openLink.href;
                var openId = openLink.dataset.id;
                if (openId && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
                    e.preventDefault();
                    sendMarkRead(openId).finally(function () {
                        window.location.href = targetHref;
                    });
                }
            }
        });

        document.addEventListener('click', function (e) {
            if (!dropdown.hidden && !root.contains(e.target)) {
                setOpen(false);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !dropdown.hidden) {
                setOpen(false);
                btn.focus();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBell);
    } else {
        initBell();
    }
    document.addEventListener('livewire:navigated', initBell);
})();
</script>

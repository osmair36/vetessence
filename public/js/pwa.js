/* ==========================================================================
   AMIGO BICHO — PWA CONTROLLER (FASE 5)
   - Registro e atualização controlada do Service Worker (sem interromper forms)
   - Instalação contextual (beforeinstallprompt + iOS Safari honesto + 14d dismiss)
   - Monitoramento online/offline + proteção contra envio de mutações offline
   - Limpeza de estado pós-logout sem armazenar dados sensíveis no navegador
   ========================================================================== */
(function () {
  'use strict';

  const DISMISS_KEY = 'ab_pwa_install_dismissed_at';
  const DISMISS_TTL_MS = 14 * 24 * 60 * 60 * 1000; // 14 dias
  let deferredInstallPrompt = null;
  let waitingWorker = null;
  let isFormDirty = false;
  let reloadingForUpdate = false;
  let updateRequestedByUser = false;

  function isStandaloneMode() {
    return (
      (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
      window.navigator.standalone === true
    );
  }

  function isIosSafari() {
    const ua = window.navigator.userAgent || '';
    const isIos = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
    return isIos && isSafari;
  }

  function wasInstallDismissedRecently() {
    try {
      const raw = window.localStorage.getItem(DISMISS_KEY);
      if (!raw) return false;
      const ts = parseInt(raw, 10);
      return Number.isFinite(ts) && Date.now() - ts < DISMISS_TTL_MS;
    } catch (e) {
      return false;
    }
  }

  function markInstallDismissed() {
    try {
      window.localStorage.setItem(DISMISS_KEY, String(Date.now()));
    } catch (e) {
      // Storage indisponível (ex.: modo privado restrito)
    }
  }

  function ensureUiContainer() {
    let stack = document.getElementById('ab-pwa-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'ab-pwa-stack';
      stack.className = 'ab-pwa-stack';
      document.body.appendChild(stack);
    }
    return stack;
  }

  function ensureOfflineRibbon() {
    let ribbon = document.getElementById('ab-offline-ribbon');
    if (!ribbon) {
      ribbon = document.createElement('div');
      ribbon.id = 'ab-offline-ribbon';
      ribbon.className = 'ab-offline-ribbon';
      ribbon.setAttribute('role', 'status');
      ribbon.setAttribute('aria-live', 'polite');
      ribbon.hidden = true;
      ribbon.innerHTML =
        '<span>Você está sem conexão. Consultas, agendamentos, exames e pagamentos exigem internet.</span>' +
        '<a href="/offline">Ver orientações offline</a>';
      const skipLink = document.querySelector('.ab-skip-link');
      if (skipLink) {
        skipLink.insertAdjacentElement('afterend', ribbon);
      } else {
        document.body.insertBefore(ribbon, document.body.firstChild);
      }
    }
    return ribbon;
  }

  function showToast(id, options) {
    const stack = ensureUiContainer();
    let el = document.getElementById(id);
    if (!el) {
      el = document.createElement('div');
      el.id = id;
      stack.appendChild(el);
    }
    el.className = 'ab-pwa-toast ' + (options.variant || '');
    el.setAttribute('role', options.role || 'status');
    el.setAttribute('aria-atomic', 'true');
    el.hidden = false;
    el.innerHTML =
      '<div class="ab-pwa-toast-icon" aria-hidden="true">' + (options.icon || '✦') + '</div>' +
      '<div class="ab-pwa-toast-body">' +
      '<p class="ab-pwa-toast-title"></p>' +
      '<p class="ab-pwa-toast-text"></p>' +
      '<div class="ab-pwa-toast-actions"></div>' +
      '</div>';

    el.querySelector('.ab-pwa-toast-title').textContent = options.title || '';
    el.querySelector('.ab-pwa-toast-text').textContent = options.text || '';

    const actionsEl = el.querySelector('.ab-pwa-toast-actions');
    (options.actions || []).forEach(function (act) {
      const btn = document.createElement(act.href ? 'a' : 'button');
      btn.className = 'ab-pwa-btn ' + (act.className || 'ab-pwa-btn--ghost');
      btn.textContent = act.label;
      if (act.href) {
        btn.href = act.href;
      } else {
        btn.type = 'button';
        btn.addEventListener('click', act.onClick);
      }
      actionsEl.appendChild(btn);
    });

    return el;
  }

  function hideToast(id) {
    const el = document.getElementById(id);
    if (el) el.hidden = true;
  }

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    ['ab-pwa-install-toast', 'ab-pwa-online-toast', 'ab-pwa-update-toast'].forEach(function (id) {
      const el = document.getElementById(id);
      if (el && !el.hidden) {
        el.hidden = true;
      }
    });
  });

  function updateInstallPageState() {
    const nativeBtn = document.getElementById('pwa-install-native-btn');
    const statusBox = document.getElementById('pwa-install-status');
    const iosTip = document.getElementById('pwa-ios-callout');

    if (isStandaloneMode()) {
      if (nativeBtn) nativeBtn.hidden = true;
      if (statusBox) {
        statusBox.hidden = false;
        statusBox.textContent = 'O aplicativo Amigo Bicho já está instalado e em execução neste dispositivo.';
      }
      return;
    }

    if (nativeBtn) {
      nativeBtn.hidden = !deferredInstallPrompt;
    }

    if (iosTip) {
      iosTip.hidden = !isIosSafari();
    }
  }

  async function triggerNativeInstall() {
    if (!deferredInstallPrompt) return;
    const promptEvent = deferredInstallPrompt;
    deferredInstallPrompt = null;
    updateInstallPageState();
    hideToast('ab-pwa-install-toast');

    try {
      await promptEvent.prompt();
      const choice = await promptEvent.userChoice;
      if (choice && choice.outcome !== 'accepted') {
        markInstallDismissed();
      }
    } catch (e) {
      // Prompt cancelado ou indisponível
    }
  }

  function maybeShowInstallInvite() {
    if (isStandaloneMode() || wasInstallDismissedRecently()) {
      return;
    }

    if (deferredInstallPrompt && window.location.pathname !== '/instalar-app') {
      showToast('ab-pwa-install-toast', {
        variant: 'ab-pwa-toast--light',
        icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
        title: 'Instalar o app Amigo Bicho',
        text: 'Tenha acesso rápido ao Portal do Tutor e à Loja direto da tela inicial.',
        actions: [
          {
            label: 'Instalar agora',
            className: 'ab-pwa-btn--forest',
            onClick: triggerNativeInstall,
          },
          {
            label: 'Agora não',
            className: 'ab-pwa-btn--ghost',
            onClick: function () {
              markInstallDismissed();
              hideToast('ab-pwa-install-toast');
            },
          },
        ],
      });
      return;
    }

    if (isIosSafari() && window.location.pathname !== '/instalar-app') {
      showToast('ab-pwa-install-toast', {
        variant: 'ab-pwa-toast--light',
        icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg>',
        title: 'Adicionar à Tela de Início (iOS)',
        text: 'No Safari, toque em Compartilhar e depois em "Adicionar à Tela de Início".',
        actions: [
          {
            label: 'Ver passo a passo',
            className: 'ab-pwa-btn--forest',
            href: '/instalar-app',
          },
          {
            label: 'Dispensar',
            className: 'ab-pwa-btn--ghost',
            onClick: function () {
              markInstallDismissed();
              hideToast('ab-pwa-install-toast');
            },
          },
        ],
      });
    }
  }

  function showUpdateAvailableBanner() {
    showToast('ab-pwa-update-toast', {
      variant: '',
      icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>',
      title: 'Nova versão do Amigo Bicho disponível',
      text: isFormDirty
        ? 'Finalize o preenchimento atual antes de atualizar para não perder alterações.'
        : 'Atualize para carregar as melhorias mais recentes de segurança e interface.',
      actions: [
        {
          label: 'Atualizar agora',
          className: 'ab-pwa-btn--primary',
          onClick: function () {
            if (isFormDirty && !window.confirm('Você tem alterações em preenchimento nesta página. Deseja atualizar mesmo assim?')) {
              return;
            }
            if (waitingWorker) {
              updateRequestedByUser = true;
              waitingWorker.postMessage({ type: 'SKIP_WAITING' });
            } else {
              window.location.reload();
            }
          },
        },
        {
          label: 'Depois',
          className: 'ab-pwa-btn--ghost',
          onClick: function () {
            hideToast('ab-pwa-update-toast');
          },
        },
      ],
    });
  }

  function clearPrivateClientState() {
    try {
      window.sessionStorage.clear();
    } catch (e) {
      // ignore
    }

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.ready
        .then(function (reg) {
          if (reg && reg.active) {
            reg.active.postMessage({ type: 'CLEAR_PRIVATE_STATE' });
          }
        })
        .catch(function () {});
    }
  }

  async function verifyConnectivityOnRecovery() {
    const ribbon = ensureOfflineRibbon();
    try {
      const res = await fetch('/pwa/health', { cache: 'no-store', credentials: 'omit' });
      if (res.ok) {
        ribbon.hidden = true;
        showToast('ab-pwa-online-toast', {
          variant: 'ab-pwa-toast--success',
          icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
          title: 'Conexão restabelecida',
          text: 'Você voltou a ficar online. Caso alguma ação tenha sido interrompida, tente novamente com segurança.',
          actions: [
            {
              label: 'Fechar',
              className: 'ab-pwa-btn--ghost',
              onClick: function () {
                hideToast('ab-pwa-online-toast');
              },
            },
          ],
        });
        window.setTimeout(function () {
          hideToast('ab-pwa-online-toast');
        }, 6500);
      }
    } catch (e) {
      ribbon.hidden = false;
    }
  }

  function handleConnectionChange() {
    const ribbon = ensureOfflineRibbon();
    if (!navigator.onLine) {
      ribbon.hidden = false;
      hideToast('ab-pwa-online-toast');
    } else {
      verifyConnectivityOnRecovery();
    }
  }

  function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;

    const hadControllerAtBoot = Boolean(navigator.serviceWorker.controller);

    window.addEventListener('load', function () {
      navigator.serviceWorker
        .register('/sw.js', { scope: '/' })
        .then(function (registration) {
          if (registration.waiting) {
            waitingWorker = registration.waiting;
            showUpdateAvailableBanner();
          }

          registration.addEventListener('updatefound', function () {
            const installing = registration.installing;
            if (!installing) return;
            installing.addEventListener('statechange', function () {
              if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                waitingWorker = installing;
                showUpdateAvailableBanner();
              }
            });
          });
        })
        .catch(function () {
          // Falha silenciosa em ambientes sem HTTPS ou com SW desabilitado
        });

      navigator.serviceWorker.addEventListener('controllerchange', function () {
        // Na primeira visita sem controlador prévio, clients.claim() apenas anexa o SW sem recarregar a página.
        if (!hadControllerAtBoot && !updateRequestedByUser) {
          return;
        }
        if (reloadingForUpdate) return;
        reloadingForUpdate = true;
        window.location.reload();
      });
    });
  }

  function bindFormProtections() {
    document.addEventListener('input', function (event) {
      const target = event.target;
      if (target && target.form && target.form.method && target.form.method.toLowerCase() !== 'get') {
        isFormDirty = true;
      }
    });

    // Bloqueio honesto de envios mutáveis enquanto offline (nunca simula conclusão e nunca enfileira pagamentos/agendamentos)
    document.addEventListener('submit', function (event) {
      const form = event.target;
      if (!form) return;
      const method = (form.getAttribute('method') || 'get').toLowerCase();
      if (method === 'get') return;

      if (!navigator.onLine) {
        event.preventDefault();
        event.stopImmediatePropagation();
        showToast('ab-pwa-offline-block', {
          variant: 'ab-pwa-toast--warning',
          role: 'alert',
          icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="1" y1="1" x2="23" y2="23"/><path d="M16.72 11.06A10.94 10.94 0 0 1 19 12.55"/><path d="M5 12.55a10.94 10.94 0 0 1 5.17-2.39"/><path d="M10.71 5.05A16 16 0 0 1 22.58 9"/><path d="M1.42 9a15.91 15.91 0 0 1 4.7-2.88"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>',
          title: 'Conexão necessária para concluir',
          text: 'Esta operação exige confirmação do servidor e não foi enviada. Reconecte-se à internet e tente novamente.',
          actions: [
            {
              label: 'Entendi',
              className: 'ab-pwa-btn--primary',
              onClick: function () {
                hideToast('ab-pwa-offline-block');
              },
            },
          ],
        });
        return;
      }

      isFormDirty = false;
    }, true);
  }

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredInstallPrompt = event;
    updateInstallPageState();
    maybeShowInstallInvite();
  });

  window.addEventListener('appinstalled', function () {
    deferredInstallPrompt = null;
    hideToast('ab-pwa-install-toast');
    updateInstallPageState();
    showToast('ab-pwa-installed-toast', {
      variant: 'ab-pwa-toast--success',
      icon: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
      title: 'Amigo Bicho instalado!',
      text: 'Agora você pode abrir o Amigo Bicho diretamente da tela inicial do seu dispositivo.',
      actions: [
        {
          label: 'OK',
          className: 'ab-pwa-btn--primary',
          onClick: function () {
            hideToast('ab-pwa-installed-toast');
          },
        },
      ],
    });
  });

  window.addEventListener('online', handleConnectionChange);
  window.addEventListener('offline', handleConnectionChange);

  document.addEventListener('DOMContentLoaded', function () {
    if (!navigator.onLine) {
      ensureOfflineRibbon().hidden = false;
    }

    if (document.body && document.body.dataset.portalLoggedOut === '1') {
      clearPrivateClientState();
    }

    const nativeBtn = document.getElementById('pwa-install-native-btn');
    if (nativeBtn) {
      nativeBtn.addEventListener('click', triggerNativeInstall);
    }

    updateInstallPageState();
    if (isIosSafari()) {
      maybeShowInstallInvite();
    }
  });

  registerServiceWorker();
  bindFormProtections();

  window.AmigoBichoPwa = {
    isStandalone: isStandaloneMode,
    triggerInstall: triggerNativeInstall,
    onLogout: clearPrivateClientState,
  };
})();

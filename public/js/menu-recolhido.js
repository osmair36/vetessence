/* Menu lateral recolhido com painel flutuante de subitens (AdminLTE 3.2 — Amigo Bicho).
   Incluído DEPOIS do adminlte.min.js, antes de </body> em resources/views/layouts/adminlte.blade.php. */
(function () {
  'use strict';

  var sidebar = document.querySelector('.main-sidebar');
  if (!sidebar) return;

  // Impede o AdminLTE 3 de expandir a sidebar ao passar o mouse em telas >= 992px
  sidebar.classList.add('sidebar-no-expand');

  var css = document.createElement('style');
  css.id = 'flyout-menu-styles';
  css.textContent = [
    '@media (min-width: 992px) {',
    '  body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar,',
    '  body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar:hover,',
    '  body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar:focus-within,',
    '  body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar.sidebar-focused {',
    '    width: 4.6rem !important;',
    '  }',
    '  body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .nav-sidebar .nav-treeview,',
    '  body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .nav-sidebar .nav-header,',
    '  body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .sidebar-quick-search {',
    '    display: none !important;',
    '  }',
    '}',
    '#flyout-menu {',
    '  position: fixed;',
    '  z-index: 2000;',
    '  width: 268px;',
    '  max-width: calc(100vw - 88px);',
    '  overflow-y: auto;',
    '  overscroll-behavior: contain;',
    '  max-height: calc(100vh - 16px);',
    '  background: #ffffff;',
    '  border: 1px solid rgba(20, 45, 55, 0.14);',
    '  border-radius: 14px;',
    '  box-shadow: 0 12px 32px rgba(15, 35, 30, 0.30);',
    '  padding: 6px;',
    '  scrollbar-width: thin;',
    '}',
    '#flyout-menu[hidden] { display: none !important; }',
    '#flyout-menu .flyout-title {',
    '  display: flex;',
    '  align-items: center;',
    '  gap: 10px;',
    '  padding: 9px 12px;',
    '  border-radius: 9px;',
    '  font-size: 14px;',
    '  font-weight: 700;',
    '  line-height: 1.25;',
    '  margin-bottom: 4px;',
    '  text-decoration: none;',
    '}',
    '#flyout-menu .flyout-title:last-child { margin-bottom: 0; }',
    '#flyout-menu a.flyout-title:hover,',
    '#flyout-menu a.flyout-title:focus {',
    '  filter: brightness(1.07);',
    '  outline: 2px solid #14251F;',
    '  outline-offset: 1px;',
    '}',
    '#flyout-menu a.flyout-item {',
    '  display: flex;',
    '  align-items: center;',
    '  gap: 10px;',
    '  padding: 8px 12px;',
    '  border-radius: 8px;',
    '  color: #1f3a2e;',
    '  font-size: 13.5px;',
    '  font-weight: 600;',
    '  line-height: 1.25;',
    '  text-decoration: none;',
    '  transition: background-color 0.12s ease;',
    '}',
    '#flyout-menu a.flyout-item i,',
    '#flyout-menu .flyout-title i {',
    '  width: 20px;',
    '  text-align: center;',
    '  flex-shrink: 0;',
    '}',
    '#flyout-menu a.flyout-item:hover,',
    '#flyout-menu a.flyout-item:focus {',
    '  background: #e3efe7;',
    '  color: #14251F;',
    '  outline: none;',
    '}',
    '#flyout-menu a.flyout-item:focus-visible {',
    '  outline: 2px solid #14251F;',
    '  outline-offset: -2px;',
    '}',
    '#flyout-menu a.flyout-item.active {',
    '  background: #cfe3d6;',
    '  color: #10261e;',
    '  font-weight: 700;',
    '  box-shadow: inset 4px 0 0 var(--flyout-accent, #2e9a62);',
    '}'
  ].join('\n');
  document.head.appendChild(css);

  var painel = document.createElement('div');
  painel.id = 'flyout-menu';
  painel.setAttribute('role', 'menu');
  painel.hidden = true;
  document.body.appendChild(painel);

  var atual = null;
  var timer = null;
  var suprimirProximoFoco = false;

  function recolhido() {
    return window.innerWidth >= 992 &&
      document.body.classList.contains('sidebar-collapse');
  }

  function fundoTranslucido(cor) {
    if (!cor || cor === 'transparent') return true;
    var m = cor.match(/rgba\(\s*\d+\s*,\s*\d+\s*,\s*\d+\s*,\s*([0-9.]+)\s*\)/i);
    return m ? parseFloat(m[1]) < 0.85 : false;
  }

  function linkPrincipal(alvo) {
    if (!alvo || !alvo.closest) return null;
    var link = alvo.closest('.nav-sidebar > .nav-item > .nav-link');
    return link && sidebar.contains(link) ? link : null;
  }

  function texto(link) {
    var copia = (link.querySelector('p') || link).cloneNode(true);
    copia.querySelectorAll('.right, .badge').forEach(function (e) { e.remove(); });
    return (copia.textContent || '').replace(/\s+/g, ' ').trim();
  }

  function sincronizarTitles() {
    var col = recolhido();
    sidebar.querySelectorAll('.nav-sidebar > .nav-item > .nav-link').forEach(function (link) {
      if (col) {
        var t = link.getAttribute('title');
        if (t) {
          link.dataset.flyoutTitle = t;
          link.removeAttribute('title');
        }
      } else if (link.dataset.flyoutTitle && !link.getAttribute('title')) {
        link.setAttribute('title', link.dataset.flyoutTitle);
      }
    });
  }

  function criarItem(original, nivel, isTitle) {
    var a = document.createElement('a');
    a.href = original.getAttribute('href') || '#';
    a.setAttribute('role', 'menuitem');
    if (original.target) a.target = original.target;

    if (isTitle) {
      a.className = 'flyout-title';
    } else {
      a.className = 'flyout-item';
      a.style.paddingLeft = (12 + nivel * 16) + 'px';
    }

    if (original.classList.contains('active')) {
      a.classList.add('active');
      a.setAttribute('aria-current', 'page');
    }

    var icone = original.querySelector('i:not(.right)');
    if (icone) {
      var i = icone.cloneNode(false);
      i.classList.remove('nav-icon');
      i.setAttribute('aria-hidden', 'true');
      a.appendChild(i);
    }

    var span = document.createElement('span');
    span.textContent = texto(original);
    a.appendChild(span);

    // Repassa o clique ao item original (mantém navegação, modais, handlers, logout etc.)
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      fechar();
      original.click();
    });
    return a;
  }

  function abrir(link) {
    clearTimeout(timer);
    if (!recolhido()) {
      fechar();
      return;
    }
    if (atual === link && !painel.hidden) return;
    if (atual && atual !== link) {
      atual.removeAttribute('aria-expanded');
    }
    atual = link;
    link.setAttribute('aria-expanded', 'true');
    painel.innerHTML = '';

    var itemPai = link.parentElement;
    var subitens = itemPai ? itemPai.querySelectorAll('.nav-treeview .nav-link') : [];
    var estilo = getComputedStyle(link);
    var estiloPai = itemPai ? getComputedStyle(itemPai) : estilo;
    var varTopo = estiloPai.getPropertyValue('--topo').trim();
    var varFundo = estiloPai.getPropertyValue('--fundo').trim();
    var varH = estiloPai.getPropertyValue('--h').trim();

    var bgTitulo = estilo.backgroundImage && estilo.backgroundImage !== 'none'
      ? estilo.backgroundImage
      : estilo.backgroundColor;

    if ((!estilo.backgroundImage || estilo.backgroundImage === 'none') && fundoTranslucido(estilo.backgroundColor)) {
      if (varTopo && varFundo) {
        bgTitulo = 'linear-gradient(180deg, ' + varTopo + ', ' + varFundo + ')';
      } else if (varH) {
        bgTitulo = varH;
      }
    }

    var accent = (!fundoTranslucido(estilo.backgroundColor) ? estilo.backgroundColor : '') || varFundo || varH || '#2e9a62';
    painel.style.setProperty('--flyout-accent', accent);

    var titulo;
    if (subitens.length) {
      titulo = document.createElement('div');
      titulo.className = 'flyout-title';
      var iconePai = link.querySelector('i:not(.right)');
      if (iconePai) {
        var iClone = iconePai.cloneNode(false);
        iClone.classList.remove('nav-icon');
        iClone.setAttribute('aria-hidden', 'true');
        titulo.appendChild(iClone);
      }
      var labelSpan = document.createElement('span');
      labelSpan.textContent = texto(link);
      titulo.appendChild(labelSpan);
    } else {
      titulo = criarItem(link, 0, true);
    }

    // Usa exatamente a mesma cor/gradiente sólido do botão principal do menu
    titulo.style.background = bgTitulo;
    titulo.style.color = estilo.color;
    if (estilo.textShadow && estilo.textShadow !== 'none') {
      titulo.style.textShadow = estilo.textShadow;
    }
    painel.appendChild(titulo);

    subitens.forEach(function (sub) {
      var nivel = 0;
      var lista = sub.closest('.nav-treeview');
      while (lista && lista.parentElement && lista.parentElement.closest('.nav-treeview')) {
        lista = lista.parentElement.closest('.nav-treeview');
        nivel++;
      }
      painel.appendChild(criarItem(sub, nivel, false));
    });

    painel.setAttribute('aria-label', texto(link));
    painel.scrollTop = 0;
    painel.hidden = false;

    var r = link.getBoundingClientRect();
    var topo = Math.min(r.top, window.innerHeight - painel.offsetHeight - 8);
    painel.style.top = Math.max(8, topo) + 'px';
    painel.style.left = (sidebar.getBoundingClientRect().right + 6) + 'px';
  }

  function fechar() {
    clearTimeout(timer);
    if (atual) {
      atual.removeAttribute('aria-expanded');
    }
    painel.hidden = true;
    atual = null;
  }

  function fecharDepois() {
    clearTimeout(timer);
    timer = setTimeout(fechar, 220);
  }

  // Hover no ícone principal abre o painel
  sidebar.addEventListener('mouseover', function (e) {
    var link = linkPrincipal(e.target);
    if (link && recolhido()) {
      abrir(link);
    }
  });

  sidebar.addEventListener('mouseleave', fecharDepois);
  painel.addEventListener('mouseenter', function () { clearTimeout(timer); });
  painel.addEventListener('mouseleave', fecharDepois);

  // Teclado: foco em um ícone principal recolhido abre o painel
  sidebar.addEventListener('focusin', function (e) {
    if (suprimirProximoFoco) {
      suprimirProximoFoco = false;
      return;
    }
    var link = linkPrincipal(e.target);
    if (link && recolhido()) {
      abrir(link);
    }
  });

  document.addEventListener('focusout', function () {
    if (!atual) return;
    setTimeout(function () {
      var active = document.activeElement;
      if (active && !sidebar.contains(active) && !painel.contains(active)) {
        fechar();
      }
    }, 0);
  });

  // Fase de captura: age antes do AdminLTE abrir o treeview embutido
  document.addEventListener('click', function (e) {
    var link = linkPrincipal(e.target);
    if (link && recolhido() && link.parentElement && link.parentElement.querySelector('.nav-treeview')) {
      e.preventDefault();
      e.stopPropagation();
      abrir(link);
      var primeiro = painel.querySelector('a');
      if (e.detail === 0 && primeiro) primeiro.focus();
      return;
    }
    if (!painel.contains(e.target) && !sidebar.contains(e.target)) {
      fechar();
    }
  }, true);

  // Navegação por teclado (Esc, Setas Cima/Baixo/Direita)
  document.addEventListener('keydown', function (e) {
    if (!atual || painel.hidden) return;

    if (e.key === 'Escape') {
      var voltar = atual;
      fechar();
      if (voltar && voltar.focus) {
        suprimirProximoFoco = true;
        voltar.focus();
        setTimeout(function () { suprimirProximoFoco = false; }, 0);
      }
      return;
    }

    var itens = Array.prototype.slice.call(painel.querySelectorAll('a'));
    if (!itens.length) return;

    if (e.key === 'ArrowRight' && document.activeElement === atual) {
      e.preventDefault();
      itens[0].focus();
      return;
    }

    if (painel.contains(document.activeElement)) {
      var idx = itens.indexOf(document.activeElement);
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        itens[(idx + 1) % itens.length].focus();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        itens[(idx - 1 + itens.length) % itens.length].focus();
      }
    }
  });

  // Fecha o painel ao redimensionar, rolar a sidebar ou alternar pushmenu
  window.addEventListener('resize', function () {
    sincronizarTitles();
    fechar();
  });

  var rolagem = sidebar.querySelector('.sidebar');
  if (rolagem) rolagem.addEventListener('scroll', fechar);

  if (typeof MutationObserver !== 'undefined') {
    new MutationObserver(function () {
      sincronizarTitles();
      if (!recolhido()) fechar();
    }).observe(document.body, { attributes: true, attributeFilter: ['class'] });
  }

  sincronizarTitles();
})();

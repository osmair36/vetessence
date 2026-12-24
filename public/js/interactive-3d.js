(function () {
  'use strict';

  function hydrateSidebarClasses() {
    document.querySelectorAll('.main-sidebar .nav-sidebar a.nav-link').forEach(function (link) {
      link.classList.add('ab-interactive-3d', 'ab-sidebar-item');
    });
  }

  function is3DEnabled() {
    if (document.documentElement.dataset.k3d === 'off') return false;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false;
    return true;
  }

  function initAmigoBicho3DEffects() {
    hydrateSidebarClasses();

    // Evita registrar múltiplos listeners caso o Livewire/SPA reinicialize scripts
    if (window.__ab3DEffectsInitialized) return;
    window.__ab3DEffectsInitialized = true;

    // Delegação global no document: funciona mesmo após atualizações do DOM pelo Livewire
    document.addEventListener('pointerdown', function (event) {
      if (!is3DEnabled()) return;

      var target = event.target.closest('.ab-interactive-3d');
      if (!target || target.disabled) return;

      // 1. Dispara micro-animação física de afundamento 3D
      target.classList.add('ab-clicking');
      setTimeout(function () { target.classList.remove('ab-clicking'); }, 160);

      // 2. Calcula a coordenada exata do clique para gerar a Onda 3D
      var rect = target.getBoundingClientRect();
      var x = event.clientX - rect.left;
      var y = event.clientY - rect.top;
      var maxDimension = Math.max(rect.width, rect.height);

      var existingWave = target.querySelector('.ab-ripple-wave');
      if (existingWave) existingWave.remove();

      var wave = document.createElement('span');
      wave.classList.add('ab-ripple-wave');
      wave.setAttribute('aria-hidden', 'true');
      wave.style.width = maxDimension + 'px';
      wave.style.height = maxDimension + 'px';
      wave.style.left = x + 'px';
      wave.style.top = y + 'px';

      target.appendChild(wave);

      wave.addEventListener('animationend', function () {
        wave.remove();
      });
      // Fallback de limpeza caso a animação seja interrompida
      setTimeout(function () {
        if (wave.parentNode) wave.remove();
      }, 750);
    });

    // Feedback visual imediato de seleção no menu lateral antes mesmo da página carregar
    document.addEventListener('click', function (event) {
      var sidebarItem = event.target.closest('.ab-sidebar-item');
      if (!sidebarItem) return;

      // Não sobrescreve a rota ativa ao clicar apenas para abrir/fechar um grupo accordion (#)
      var href = (sidebarItem.getAttribute('href') || '').trim();
      if (!href || href === '#') return;

      document.querySelectorAll('.ab-sidebar-item.active').forEach(function (item) {
        item.classList.remove('active');
      });
      sidebarItem.classList.add('active');
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAmigoBicho3DEffects);
  } else {
    initAmigoBicho3DEffects();
  }
  document.addEventListener('livewire:navigated', initAmigoBicho3DEffects);
})();

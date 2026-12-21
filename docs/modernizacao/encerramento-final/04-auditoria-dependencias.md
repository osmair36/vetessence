# 04 — Auditoria de Dependências

## Composer (`composer.lock`)
- **`composer validate --strict`:** `./composer.json is valid` — **APROVADO**.
- **`composer audit`:** `No security vulnerability advisories found.` — **0 vulnerabilidades** (**APROVADO**).
- Principais atualizações consolidadas (desde `a5619e3`):
  - `laravel/framework`: `13.9.0 → 13.48.0`
  - `livewire/livewire`: `3.8.0 → 3.8.15`
  - `dompdf/dompdf`: `3.1.5 → 3.1.6`
  - `mercadopago/dx-php`: `3.10.0 → 3.17.0`
  - `spatie/laravel-permission`: `7.4.1 → 7.4.2`
  - `phpunit/phpunit`: `11.5.55 → 11.5.58`
- A documentação antiga da Fase 7 que registrava 137 avisos foi **superada** pela atualização acima.

## npm (`package-lock.json`)
- **Versão raiz harmonizada:** `1.30.0 → 1.32.0`.
- **`npm audit --omit=dev`:** `found 0 vulnerabilities` — **APROVADO** (TinyMCE e Moment corrigidos em produção).
- **`npm audit` (incluindo `devDependencies`):** permanecem vulnerabilidades indiretas de build em `laravel-mix` (ex.: `websocket-driver`), cuja correção automática propõe downgrade incompatível (`laravel-mix@0.12.1`). **Não impactam runtime de produção**, pois o pipeline serve apenas os assets estáticos compilados. Registrado como risco residual P3 (planejar migração futura de Mix para Vite).

## CI permanente
O workflow `.github/workflows/phase1-ci.yml` executa `composer audit --no-interaction`, `npm ci --no-audit --no-fund`, `npm audit --omit=dev` e `npm run build:portal` em cada execução.

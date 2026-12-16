# Estratégia de Cache, Offline e Recuperação — Fase 5

- **Versão do Service Worker:** `v1.0.0` (`public/sw.js`)
- **Prefixo exclusivo de caches gerenciados:** `ab-pwa-` (`ab-pwa-static-v1.0.0` e `ab-pwa-public-v1.0.0`)

---

## 1. Matriz de Estratégias de Cache

| Categoria de Recurso | Rotas / Padrões | Estratégia | Cache Utilizado | Comportamento Offline |
|---|---|---|---|---|
| **Estáticos públicos versionáveis** | `/css/*`, `/js/*`, `/img/*`, `/manifest.webmanifest`, `/favicon.ico`, `/amigo-bicho.ico` | **Cache-First** (com validação `status 200`, `basic`, sem `no-store`/`private`/`attachment`) | `ab-pwa-static-v1.0.0` | Servidos diretamente do cache local. |
| **Páginas de suporte PWA** | `/offline`, `/instalar-app` | **Precache + Network-First** | `ab-pwa-static-v1.0.0` | Disponíveis integralmente sem internet (100% zero-CDN). |
| **Páginas institucionais públicas allowlisted** | `/`, `/loja`, `/loja/produto/{id}` | **Network-First** com fallback controlado | `ab-pwa-public-v1.0.0` | Se já visitadas, podem abrir do cache público com aviso de modo offline; senão, redirecionam para `/offline`. |
| **Portal do Tutor (autenticado e auth)** | `/portal`, `/portal/*` | **Network-Only Estrito** | **NENHUM** | Navegação redireciona **exclusivamente** para `/offline` estático e sem dados de usuário. Requisições de dados falham honestamente. |
| **APIs, Financeiro, Carrinho, Admin, Downloads** | `/api/*`, `/admin/*`, `/login`, `/logout`, `/livewire/*`, `/sanctum/*`, `/online-store/*`, `/loja/carrinho`, `/pwa/health`, `/r/*`, `/dashboard`, `/tutors`, `/pets`, `/invoices`, `/exams`, `/prescriptions`, etc. | **Network-Only Estrito** | **NENHUM** | Nunca entram no Cache Storage; navegação offline exibe apenas `/offline`. |
| **Mutações HTTP** | `POST`, `PUT`, `PATCH`, `DELETE` | **Bypass total** (não interceptadas pelo SW) | **NENHUM** | Bloqueadas honestamente na UI (`pwa.js`) com aviso claro; zero simulação e zero fila offline de operações sensíveis. |

---

## 2. Proteções Contra Cache Indevido

1. **Dupla camada (Servidor + Service Worker):**
   - Servidor: `App\Http\Middleware\PortalNoStoreHeaders` aplica `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`, `Pragma: no-cache` e `Expires: 0` em **todas** as respostas (incluindo `200`, `302`, `403`, `404`) sob `/portal/*` e `/loja/carrinho*`.
   - Service Worker: `isPrivateOrSensitivePath()` bloqueia por rota **e** `isCacheablePublicResponse()` recusa qualquer resposta com `no-store`, `private`, `Content-Disposition: attachment`, `redirected === true`, `type !== 'basic'` ou `status !== 200`.
2. **Limpeza Segura de Versões Antigas:**
   - No evento `activate`, apenas caches iniciados por `ab-pwa-` fora das versões ativas são removidos — jamais excluindo caches de outras aplicações.
3. **Limpeza Pós-Logout:**
   - Mensagem `{ type: 'CLEAR_PRIVATE_STATE' }` remove caches runtime (`ab-pwa-public-*`), preservando apenas o cache estático público (`ab-pwa-static-*`), e `sessionStorage.clear()` limpa estados temporários da aba.

---

## 3. Recuperação de Conexão

- Quando o navegador dispara `online`, `pwa.js` valida conectividade real via `GET /pwa/health` (`Cache-Control: no-store`).
- Confirmada a disponibilidade do servidor, remove a faixa offline e informa *"Conexão restabelecida"*.
- **Não há reenvio automático** de pagamentos PIX, pedidos, agendamentos ou cancelamentos — o usuário tenta novamente de forma consciente, eliminando qualquer risco de duplicidade financeira ou clínica.

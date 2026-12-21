# 07 — Homologação de Desempenho

Medições em **laboratório local** (Chrome headless, `php -S`, cache desativado, Slow 4G `150 ms / 1,6 Mbps`, CPU 4x, mediana de 3 execuções):

| Rota | Viewport | TTFB | FCP | LCP | CLS |
|---|---|---|---|---|---|
| `/` | mobile 390 | 486 ms | 1740 ms | 1740 ms | 0,0169 |
| `/loja` | mobile 390 | 507 ms | 1548 ms | 1856 ms | 0,0149 |
| `/portal/dashboard` | desktop 1280 | 512 ms | 2404 ms | 2720 ms | 0,0072 |
| `/portal/pets/1/saude` | desktop 1280 | 532 ms | 2416 ms | 2768 ms | 0,0006 |

- **CLS:** excelente em todas as rotas (máx. `0,0169`, bem abaixo de `0,1`).
- **LCP público/loja:** dentro de `≤ 2,5 s` sob Slow 4G + 4x CPU.
- **LCP portal autenticado:** `2,72 s` e `2,77 s` sob emulação Slow 4G + 4x CPU usando `php -S` single-threaded sem OPcache/Nginx. Com servidor de produção (PHP-FPM + OPcache + HTTP/2), o TTFB cai significativamente — **deve ser remedido em homologação real** (**PARCIAL**).
- **INP e dados de campo (CrUX):** **NÃO EXECUTADO** (exige tráfego real e HTTPS público).
- **SchemaCache:** `0` consultas de schema em cache quente (`/portal/pets/1/saude`: 43 frio / 23 quente; `/portal/documentos`: 28 frio / 14 quente).

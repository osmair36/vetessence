# Desempenho (laboratório local)

Servidor `php -S` local, Chrome headless, cache desativado, Slow 4G (150 ms, 1,6 Mbps) + CPU 4x, mediana de 3 execuções. **Não é dado de campo nem Lighthouse em HTTPS.**

| Rota | Viewport | TTFB | FCP | LCP | CLS |
|---|---|---|---|---|---|
| `/` | mobile 390 | 486 ms | 1740 ms | 1740 ms | 0,0169 |
| `/loja` | mobile 390 | 507 ms | 1548 ms | 1856 ms | 0,0149 |
| `/portal/dashboard` | desktop 1280 | 512 ms | 2404 ms | 2720 ms | 0,0072 |
| `/portal/pets/1/saude` | desktop 1280 | 532 ms | 2416 ms | 2768 ms | 0,0006 |

INP não foi medido.

## Consultas (SQLite, base de teste)
| Rota | frio (schema) | quente (schema) |
|---|---|---|
| `/portal/dashboard` | 24 (5) | 16 (0) |
| `/portal/pets/1/saude` | 43 (14) | 23 (0) |
| `/portal/documentos` | 28 (10) | 14 (0) |

`SchemaCache` elimina consultas de schema repetidas; ampliado para `Prescription`, `Vaccination`, `Tutor`, `ParasiteControl` e serviços do portal. Cada processo PHP-FPM tem o primeiro acesso "frio".

## Outras melhorias
Paginação em faturas (20), prontuários (20) e exames (15) do portal; preload e aspect-ratio na loja (CLS mobile 0,1265 → 0,0149); guarda contra reload espúrio na primeira ativação do Service Worker.

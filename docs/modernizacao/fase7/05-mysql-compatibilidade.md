# Compatibilidade MySQL 8.0 InnoDB

Ambiente: Docker `mysql:8.0` (8.0.46), `sql_mode` = ONLY_FULL_GROUP_BY, STRICT_TRANS_TABLES, NO_ZERO_IN_DATE, NO_ZERO_DATE, ERROR_FOR_DIVISION_BY_ZERO, NO_ENGINE_SUBSTITUTION.

- `migrate:fresh`: OK. `migrate:rollback --step=11` + `migrate`: OK.
- 136 tabelas, 0 não-InnoDB.
- PHPUnit estrito: 13 testes / 168 asserções OK (inclui concorrência real multiprocesso, NOT NULL de publicação, webhooks).
- CI (run #24) executa as suítes de Fase 1, 3, 4, 5 e 7 em MySQL 8.0: sucesso.

## EXPLAIN (base vazia)
Seis consultas críticas (produtos online, agenda por veterinário, prontuários/exames compartilhados, pedidos, notificações) usam índices (`idx_mr_pet_date`, `idx_per_pet_date`, `online_orders_tutor_id_created_at_index`, `tutor_notifications_inbox_idx` etc.). Com tabelas vazias (`rows=1`) o otimizador não é representativo: **repetir com volume realista em homologação.** Aparecem `Using filesort` em produtos, agenda, pedidos e notificações.

## Não validado
MariaDB (não faz parte do `.env`/CI atuais).

# Fluxos Funcionais Verificados

Cobertos por PHPUnit (SQLite local e CI) e navegação Playwright com dados semeados:

- Login OTP do tutor, sessão, logout e troca de tutor.
- Pets, saúde, prontuários, exames, receitas, vacinas, documentos (somente o publicado).
- Agendamento: disponibilidade, antecedência mínima, dupla reserva bloqueada, reagendamento e cancelamento dentro/fora do prazo.
- Loja pública e carrinho de visitante (mesclagem sem duplicar, sem perda silenciosa), carrinho e checkout do portal, pedidos online (retirada/entrega, PIX, expiração, estoque).
- Notificações do portal e preferências.
- Admin: login, dashboard, tutores, pets e produtos renderizam sem violações axe.

Não executado: testes manuais por perfis de funcionário/veterinário/financeiro ponta a ponta no navegador, além das telas admin acima.

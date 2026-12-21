# Limitações do Ambiente de Validação

- Execução em um único PC Windows com Chrome headless; sem dispositivos físicos ou leitores de tela.
- Sem HTTPS público; sem Lighthouse; métricas são de laboratório local.
- Sem credenciais de PSP PIX, Mercado Pago, WhatsApp Cloud API ou VAPID.
- MySQL testado em Docker 8.0.46; MariaDB ausente.
- Dados de teste pequenos: não representam carga de produção.
- `.env.testing` usa `DB_STRICT_MODE=false`; o CI usa modo estrito.
- Não foi feito teste de carga nem pentest.

# Autenticação OTP do Portal do Tutor

## Configuração antes da ativação

1. Configure e teste um provedor WhatsApp em **Configurações > Notificações**.
2. Para WhatsApp Cloud API, ative o envio de templates e cadastre na Meta um template de autenticação aprovado. O padrão esperado pelo código é `tutor_login_otp`, com um único parâmetro de corpo (`{{1}}`) para o código de seis dígitos.
3. Configure a opção `whatsapp_otp_template` com o nome exato do template aprovado. O idioma é obtido da configuração de idioma do provedor Cloud API.
4. Em produção, publique o portal exclusivamente por HTTPS e configure `SESSION_SECURE_COOKIE=true`.
5. Faça backup do SQLite e execute `php artisan migrate --force` durante a implantação.

Se a Cloud API estiver selecionada sem templates habilitados, o sistema não enviará o código em texto livre: o código será invalidado e o erro será registrado para diagnóstico. Isso evita tentar iniciar uma conversa empresarial fora da janela de atendimento com uma mensagem incompatível com as regras da Meta.

## Política aplicada

- Código numérico de seis dígitos, validade de cinco minutos e uso único.
- Hash do código armazenado no banco; o código em texto puro não é persistido nem registrado em log.
- Até cinco tentativas por código; limite de solicitações e verificações por IP/telefone.
- Intervalo mínimo de 60 segundos entre emissões para o mesmo tutor.
- Resposta pública genérica para não revelar se um telefone está cadastrado.
- O telefone é normalizado e precisa continuar associado ao cadastro do tutor na validação.
- Números associados a mais de um cadastro não recebem código automaticamente.
- Sessão persistente do Portal com token aleatório, hash no SQLite, revogação no logout e expiração absoluta de 30 dias.
- A autenticação por senha de tutores é recusada no login geral; o acesso de funcionários permanece por senha.
- Sessões de tutor e equipe são isoladas quando ocorre troca de perfil no mesmo navegador.

## Verificações de implantação

- Executar `php artisan migrate --force`.
- Executar `php artisan test --filter=PortalAuthTest`.
- Confirmar recebimento de template aprovado em telefone de teste.
- Confirmar que código incorreto, expirado, reutilizado ou com telefone alterado não autentica.
- Confirmar que o cookie `tutor_portal_session` é `HttpOnly`, `Secure` em HTTPS e expira em 30 dias.
- Confirmar que logout revoga o token e que a sessão expirada exige novo OTP.
- Confirmar que o login de equipe e seus controles de sessão continuam funcionando.

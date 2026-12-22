# Manual do Usuário

Guia prático para utilização do Amigo Bicho no dia a dia da clínica.

## Índice de Módulos

| # | Módulo | Descrição |
|---|--------|-----------|
| 01 | [Prontuários](01-prontuarios) | SOAP, planos de tratamento, aprovação de orçamento, dietas, consentimento, anexos |
| 02 | [Prescrições](02-prescricoes) | Receitas digitais, dosagem, verificação QR code, impressão PDF |
| 03 | [Vacinas](03-vacinas) | Aplicação, protocolos, certificado CFMV, lembretes, previsão vencimento, recall |
| 04 | [Exames](04-exames) | Solicitação, coleta, resultado, laudo |
| 05 | [Cirurgias](05-cirurgias) | Checklist, avaliação pré-anestésica, trans e pós-operatório |
| 06 | [Internações](06-internacoes) | Evolução clínica, prescrição diária, resumo de alta, mapa de execução |
| 07 | [Farmácia](07-farmacia) | Produtos, lotes, fornecedores, calculadora de dosagem, alerta vencimento |
| 08 | [Estoque](08-estoque) | Movimentações, pedidos de compra, substâncias controladas, scanner, transferências |
| 09 | [Financeiro](09-financeiro) | Faturas, NFSe, NFC-e, NF-e (transferências), comissões, conciliação bancária, auto-faturamento, fluxo de caixa, DRE |
| 10 | [Agendamento](10-agendamento) | Calendário visual (FullCalendar), agendamento online, escala de veterinários e plantões, lembretes, cancelamento automático |
| 11 | [Tutores e Pets](11-tutores-pets) | Cadastro, microchip/RG, timeline, óbito/cremação, múltiplos tutores, portal |
| 12 | [Convênios](12-convenios) | Planos, tabela procedimentos, guias, claims, CVI, glosas |
| 13 | [Usuários e Permissões](13-usuarios-e-permissoes) | 12 funções, 180+ permissões, controle de acesso |
| 14 | [Multi-Filiais](14-multi-filiais) | Estrutura, corporate dashboard, transferências, isolamento de dados |
| 15 | [Relatórios](15-relatorios) | Clínicos, estoque, financeiros, comissões, exportação PDF/Excel |
| 16 | [Auditoria e LGPD](16-auditoria-lgpd) | Logs, direitos do titular, consentimento, política de retenção |
| 17 | [Notificações](17-notificacoes) | WhatsApp, SMS, e-mail, preferências do tutor, campanhas |
| 18 | [Chat](18-chat) | Comunicação tutor-clínica, mensagens, anexos, notificações |
| 19 | [Configurações](19-configuracoes) | Sistema, notificações, integrações (NFSe, Gateway, Lab), rebranding, auto-update |
| 20 | [Emergências](20-emergencias) | Protocolos de emergência, busca por espécie/categoria/gravidade |
| 21 | [Mobile e Acessibilidade](21-mobile-acessibilidade) | Interface responsiva, modo mobile /m, atalhos, acessibilidade |
| 22 | [Triagem](22-triagem) | Painel Livewire, classificação Manchester, avaliação pré-anestésica |
| 23 | [Hospedagem](23-hospedagem) | Boarding, check-in/out, tarefas diárias, banho e tosa, diárias |
| 24 | [Odontologia](24-odontologia) | Odontograma, procedimentos, classificação periodontal |
| 25 | [Zoonoses](25-zoonoses) | Cadastro, notificação compulsória, relatórios epidemiológicos |
| 26 | [Pacotes Petshop](26-pacotes-petshop) | Pacotes de banho & tosa/hotel, assinaturas, consumo com economia |
| 27 | [PDV e Controle de Caixa](27-pdv-e-caixa) | Frente de caixa expressa, pagamento misto, turnos de caixa, suprimento, sangria, fechamento e estornos |
| 28 | [CRM e Conta-Corrente do Tutor](28-crm-e-conta-corrente) | Extrato consolidado, conta-corrente imutável, uso de crédito no PDV, indicadores comerciais, segmentos e contatos CRM |
| 29 | [Políticas Comerciais e Preços](29-politicas-de-precos) | Motor central único de precificação, tabelas nomeadas, promoções com vigência, grupos de clientes, alçadas de desconto e reajuste em lote |
| 30 | [Estoque Operacional, Etiquetas e Scanner](30-estoque-etiquetas-scanner) | Scanner operacional USB/câmera/manual, etiquetas 1D Code128 + QR Code (A4 e térmica) com auditoria imutável, inventário físico com aprovação segregada e reposição automatizada |
| 31 | [Agenda Consolidada, Recursos e Lista de Espera](31-agenda-consolidada-recursos) | Visão simultânea de equipe e salas/equipamentos, travas reais de concorrência, bloqueios de manutenção, encaixes autorizados, lista de espera priorizada e painel operacional |
| 32 | [Biblioteca Clínica, SOAP e Farmacologia](32-biblioteca-clinica-farmacologia) | Biblioteca clínica com governança editorial/CRMV e revisões imutáveis, modelos SOAP no prontuário, farmacologia/interações em tempo real na prescrição e evolução ponderal com gráfico e alertas |

---

## Acesso Rápido

- **Prontuários**: Clínico > Prontuários
- **Vacinas**: Clínico > Vacinas  
- **Exames**: Clínico > Exames
- **Agenda**: Agenda > Calendário · Atendimento > Agenda Consolidada (`/agenda-consolidada`), Salas e Recursos (`/recursos`), Lista de Espera (`/lista-espera`)
- **Estoque**: Estoque > Produtos
- **Inventário Físico / Etiquetas / Scanner**: Estoque > Inventário Físico (`/inventario`), Etiquetas (`/etiquetas`), Scanner (`/scanner`)
- **PDV (Frente de Caixa)**: Financeiro > PDV (`/pdv`)
- **Caixa / Turnos**: Financeiro > Caixa / Turnos (`/caixa`)
- **Financeiro**: Financeiro > Contas a Receber
- **NFSe**: Financeiro > NFSe
- **NFC-e**: Financeiro > NFC-e
- **Config. NF**: Financeiro > Config. NF (ou Conf. Sistema > Config. NF)
- **Portal do Tutor**: `/portal`

---

## Diagrama do Processo

![Macro-Fluxo do Sistema](../diagrams/macro-fluxo-sistema.svg)
*Clique na imagem para ampliar. Diagrama de Atividades UML com raias — retângulos = atividades, losangos = decisão, setas = fluxo entre atividades, raias = atores.*

---

## Matriz de Perfis RACI

![Matriz de Perfis RACI](../diagrams/matriz-perfis.svg)
*Clique na imagem para ampliar. Diagrama de Atividades UML com raias — retângulos = atividades, losangos = decisão, setas = fluxo entre atividades, raias = atores.*

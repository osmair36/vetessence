@extends('layouts.adminlte', ['title' => 'Assistente de Configuração Inicial'])

@section('content')
{{-- Barra de Progresso Geral --}}
<div class="card card-outline {{ $progress['is_complete'] ? 'card-success' : 'card-warning' }}">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
            <div>
                <h4 class="mb-1">
                    <i class="fas fa-magic mr-1 {{ $progress['is_complete'] ? 'text-success' : 'text-warning' }}"></i>
                    Assistente de Configuração Inicial
                    <span class="badge {{ $progress['badge_class'] }} ml-2">{{ $progress['percent'] }}% concluído</span>
                </h4>
                <p class="text-muted mb-0">
                    @if($progress['mode'] === 'terminal')
                        Modo ativo: <strong><i class="fas fa-desktop mr-1"></i>Terminal de Rede</strong>
                    @elseif($progress['mode'] === 'server')
                        Modo ativo: <strong><i class="fas fa-server mr-1"></i>Servidor Principal</strong>
                    @else
                        Escolha abaixo se esta máquina é o <strong>Servidor Principal</strong> ou um <strong>Terminal de Rede</strong> para iniciar.
                    @endif
                    — {{ $progress['completed_count'] }} de {{ $progress['total_count'] }} etapa(s) concluída(s).
                </p>
            </div>
            <div>
                @if($progress['is_complete'])
                    <span class="badge badge-success p-2" style="font-size: 0.9rem;">
                        <i class="fas fa-check-circle mr-1"></i> Sistema 100% Configurado!
                    </span>
                @else
                    <span class="badge badge-warning p-2" style="font-size: 0.9rem;">
                        <i class="fas fa-exclamation-circle mr-1"></i> {{ $progress['pending_count'] }} etapa(s) pendente(s)
                    </span>
                @endif
            </div>
        </div>

        <div class="progress mt-3" style="height: 22px; border-radius: 10px;">
            <div class="progress-bar {{ $progress['is_complete'] ? 'bg-success' : 'bg-warning' }} progress-bar-striped {{ $progress['is_complete'] ? '' : 'progress-bar-animated' }}"
                 role="progressbar"
                 style="width: {{ max(5, $progress['percent']) }}%; font-weight: 700;">
                {{ $progress['percent'] }}%
            </div>
        </div>

        {{-- Lembrete automático de etapas pendentes sempre que abrir o assistente --}}
        @if(!$progress['is_complete'] && !empty($progress['pending_steps']))
        <div class="alert alert-warning mt-3 mb-0">
            <strong><i class="fas fa-bell mr-1"></i> Lembrete — Ainda falta configurar:</strong>
            <ul class="mb-0 mt-1 pl-3">
                @foreach($progress['pending_steps'] as $pending)
                    <li>
                        <a href="{{ route('setup-wizard.index', ['step' => $pending['key']]) }}" class="text-dark font-weight-bold">
                            Passo {{ $pending['number'] }} — {{ $pending['title'] }}:
                        </a>
                        {{ $pending['summary'] }}
                    </li>
                @endforeach
            </ul>
        </div>
        @elseif($progress['is_complete'])
        <div class="alert alert-success mt-3 mb-0">
            <i class="fas fa-check-double mr-1"></i>
            <strong>Parabéns!</strong> Todas as configurações iniciais obrigatórias foram concluídas. Você pode revisar ou alterar qualquer passo abaixo sempre que desejar.
        </div>
        @endif
    </div>
</div>

<div class="row">
    {{-- Navegação lateral de Passos --}}
    <div class="col-lg-4 mb-3">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-list-ol mr-1"></i> Etapas da Configuração</h3>
            </div>
            <div class="list-group list-group-flush">
                @foreach($progress['steps'] as $step)
                    <a href="{{ route('setup-wizard.index', ['step' => $step['key']]) }}"
                       class="list-group-item list-group-item-action d-flex justify-content-between align-items-center {{ $activeStep === $step['key'] ? 'active' : '' }}">
                        <div>
                            <i class="{{ $step['icon'] }} mr-2"></i>
                            <strong>{{ $step['number'] }}.</strong> {{ $step['short'] }}
                        </div>
                        @if($step['completed'])
                            <span class="badge badge-success"><i class="fas fa-check"></i> OK</span>
                        @else
                            <span class="badge badge-warning">Pendente</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Conteúdo da Etapa Selecionada --}}
    <div class="col-lg-8">

        {{-- ETAPA 1: AMBIENTE (SERVIDOR OU TERMINAL) & DADOS DA CLÍNICA --}}
        @if($activeStep === 'environment')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-hospital mr-1"></i> Passo 1 — Servidor ou Terminal de Rede &amp; Dados da Clínica</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.save-environment') }}">
                @csrf
                <div class="card-body">
                    <p class="text-muted">Informe onde esta configuração inicial está sendo realizada:</p>

                    <div class="row mb-3">
                        <div class="col-md-6 mb-2">
                            <label class="border rounded p-3 d-block h-100 {{ ($progress['mode'] ?? 'server') === 'server' ? 'border-success bg-light' : '' }}" style="cursor:pointer;">
                                <div class="custom-control custom-radio">
                                    <input type="radio" id="mode_server" name="environment_mode" value="server" class="custom-control-input" {{ ($progress['mode'] ?? 'server') === 'server' ? 'checked' : '' }} onchange="toggleModeFields()">
                                    <label class="custom-control-label font-weight-bold" for="mode_server">
                                        <i class="fas fa-server text-success mr-1"></i> Servidor Principal
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-1">
                                    Computador principal da clínica onde ficam o banco de dados, rotinas agendadas (vacinas/WhatsApp) e configurações centrais.
                                </small>
                            </label>
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="border rounded p-3 d-block h-100 {{ $progress['mode'] === 'terminal' ? 'border-info bg-light' : '' }}" style="cursor:pointer;">
                                <div class="custom-control custom-radio">
                                    <input type="radio" id="mode_terminal" name="environment_mode" value="terminal" class="custom-control-input" {{ $progress['mode'] === 'terminal' ? 'checked' : '' }} onchange="toggleModeFields()">
                                    <label class="custom-control-label font-weight-bold" for="mode_terminal">
                                        <i class="fas fa-desktop text-info mr-1"></i> Terminal de Rede
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-1">
                                    Computador auxiliar (recepção, consultório, banho &amp; tosa) que acessa o Servidor Principal pela rede local.
                                </small>
                            </label>
                        </div>
                    </div>

                    <div id="serverClinicFields">
                        <hr>
                        <h6 class="font-weight-bold"><i class="fas fa-clinic-medical mr-1"></i> Identificação da Clínica e Unidade Principal</h6>
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>Nome da Clínica (cabeçalhos, receituários e loja) *</label>
                                <input type="text" name="clinic_name" class="form-control" value="{{ branding('clinic_name', 'Amigo Bicho') }}" placeholder="Ex.: Amigo Bicho - Clínica Veterinária">
                            </div>
                            <div class="form-group col-md-6">
                                <label>Nome da Unidade Principal</label>
                                <input type="text" name="branch_name" class="form-control" value="{{ $mainBranch?->name ?? 'Unidade Matriz' }}">
                            </div>
                            <div class="form-group col-md-6">
                                <label>CNPJ da Clínica *</label>
                                <input type="text" name="branch_cnpj" class="form-control" value="{{ $mainBranch?->cnpj ?? '14.961.720/0001-28' }}" placeholder="00.000.000/0001-00">
                            </div>
                            <div class="form-group col-md-6">
                                <label>Telefone / WhatsApp da Clínica</label>
                                <input type="text" name="branch_phone" class="form-control" value="{{ $mainBranch?->phone ?? '' }}" placeholder="(44) 99999-9999">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <a href="{{ route('configuracoes.branding.index') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-palette mr-1"></i> Personalizar Logo e Cores
                    </a>
                    <button type="submit" class="btn btn-primary">
                        Salvar e Continuar <i class="fas fa-arrow-right ml-1"></i>
                    </button>
                </div>
            </form>
        </div>

        {{-- ETAPA 2 (SERVIDOR): EQUIPE, USUÁRIOS E VETERINÁRIOS (CRMV) --}}
        @elseif($activeStep === 'team')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-user-md mr-1"></i> Passo 2 — Usuários &amp; Veterinários (CRMV)</h3>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    Confirme abaixo os médicos veterinários ativos e seus respectivos números de <strong>CRMV</strong> (utilizados em receituários, atestados de viagem e certificados sanitários).
                </p>
                <table class="table table-sm table-bordered">
                    <thead class="thead-light">
                        <tr>
                            <th>Profissional</th>
                            <th>Login (E-mail)</th>
                            <th>CRMV</th>
                            <th>Situação</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($vets as $vet)
                        <tr>
                            <td><strong>{{ $vet->name }}</strong></td>
                            <td>{{ $vet->email }}</td>
                            <td>
                                @if($vet->crmv && strlen(trim($vet->crmv)) >= 3)
                                    <span class="badge badge-success">{{ $vet->crmv }}</span>
                                @else
                                    <span class="badge badge-danger">Falta preencher CRMV</span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('users.edit', $vet) }}" class="btn btn-xs btn-outline-primary">Editar</a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="4" class="text-center text-muted">Nenhum veterinário marcado como ativo. Cadastre em Usuários.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('users.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-users mr-1"></i> Gerenciar Usuários e Perfis
                </a>
                <a href="{{ route('setup-wizard.index', ['step' => 'windows_scheduler']) }}" class="btn btn-primary">
                    Próximo Passo <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
        </div>

        {{-- ETAPA 3 (SERVIDOR): AUTOMAÇÃO INTERNA (AGENDADOR INTEGRADO — ZERO TELA PRETA) --}}
        @elseif($activeStep === 'windows_scheduler')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-clock mr-1"></i> Passo 3 — Automação Interna (Rotina de Vacinas e Pedidos)</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.install-scheduler') }}">
                @csrf
                <div class="card-body">
                    <div class="alert {{ $schedulerStatus['installed'] ? 'alert-success' : 'alert-warning' }}">
                        <strong><i class="fas {{ $schedulerStatus['installed'] ? 'fa-check-circle' : 'fa-exclamation-triangle' }} mr-1"></i> Status do Agendador Interno:</strong>
                        {{ $schedulerStatus['details'] }}
                    </div>

                    @if(!empty($schedulerStatus['legacy_tasks']))
                        <div class="alert alert-info py-2 small">
                            <i class="fas fa-broom mr-1"></i>
                            <strong>Tarefas antigas do Windows detectadas:</strong>
                            <code>{{ implode(', ', $schedulerStatus['legacy_tasks']) }}</code>.
                            Ao clicar em <strong>Ativar Automação Interna</strong> abaixo, elas serão removidas automaticamente para eliminar definitivamente a janela preta piscando.
                        </div>
                    @endif

                    @if(session('scheduler_log'))
                        <pre class="bg-dark text-light p-2 rounded small">{{ session('scheduler_log') }}</pre>
                    @endif

                    <p class="text-muted">
                        O Amigo Bicho agora utiliza um <strong>Agendador Interno Integrado</strong> que roda silenciosamente em segundo plano junto com o servidor (<code>php-win.exe</code>) — <strong>sem depender do Agendador de Tarefas do Windows e sem abrir telas pretas</strong>:
                    </p>
                    <ul class="small">
                        <li><strong>Ciclo automático (a cada 1 minuto):</strong> expiração de pedidos online, processamento da fila de notificações, backups agendados e monitoramento de vencimentos.</li>
                        <li><strong>Rotina diária de vacinas e aniversários:</strong> executada automaticamente no horário escolhido abaixo enquanto o sistema estiver aberto.</li>
                    </ul>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="daily_run_time">Horário diário dos lembretes de vacinas *</label>
                            <input type="time" id="daily_run_time" name="daily_run_time" class="form-control" value="{{ $vaccineDailyTime }}" required>
                        </div>
                        <div class="form-group col-md-8 d-flex align-items-end">
                            <div class="custom-control custom-switch mb-2">
                                <input type="checkbox" class="custom-control-input" id="auto_send_enabled" name="auto_send_enabled" value="1" {{ $vaccineAutoSend ? 'checked' : '' }}>
                                <label class="custom-control-label" for="auto_send_enabled">Habilitar disparo automático de lembretes WhatsApp pela rotina diária</label>
                            </div>
                        </div>
                    </div>

                    <div class="border rounded p-2 bg-light small">
                        <strong><i class="fas fa-shield-alt text-success mr-1"></i> Funcionamento silencioso garantido:</strong>
                        sempre que você iniciar o servidor pelo atalho <strong>Amigo Bicho (Servidor)</strong>, a automação interna inicia e encerra junto automaticamente, sem popups ou janelas de prompt.
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between flex-wrap" style="gap: 8px;">
                    <button type="submit" name="action_mode" value="verify_only" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-sync mr-1"></i> Verificar status
                    </button>
                    <button type="submit" name="action_mode" value="install" class="btn btn-success">
                        <i class="fas fa-bolt mr-1"></i> Ativar Automação Interna e Avançar
                    </button>
                </div>
            </form>
        </div>

        {{-- ETAPA 4 (SERVIDOR): WHATSAPP API --}}
        @elseif($activeStep === 'whatsapp_meta')
        @php $isMetaCloudApi = ($waConfig['provider'] === 'cloudapi'); @endphp
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fab fa-whatsapp mr-1"></i> Passo 4 — WhatsApp API</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.save-whatsapp') }}">
                @csrf
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: 6px;">
                        <span class="text-muted small">Selecione a API de integração com o WhatsApp da clínica:</span>
                        <div id="wizard-meta-actions" style="{{ $isMetaCloudApi ? '' : 'display:none;' }}">
                            <a href="{{ route('configuracoes.notificacoes.ajuda-whatsapp-pdf') }}" target="_blank" class="btn btn-xs btn-outline-info">
                                <i class="fas fa-file-pdf mr-1"></i> Abrir Guia PDF WhatsApp Meta
                            </a>
                            <a href="{{ route('vaccination-center.index', ['tab' => 'configuracoes']) }}#meta-templates-card" class="btn btn-xs btn-outline-success">
                                <i class="fas fa-cloud-upload-alt mr-1"></i> Exportar Modelos (Templates) para a Meta
                            </a>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="wiz_whatsapp_provider">Provedor de WhatsApp *</label>
                        <select id="wiz_whatsapp_provider" name="whatsapp_provider" class="form-control" onchange="toggleWizardWhatsappProvider()">
                            <option value="myzap" {{ $waConfig['provider'] === 'myzap' ? 'selected' : '' }}>MyZap 2.0 (WhatsApp local via QR Code — Padrão)</option>
                            <option value="cloudapi" {{ $waConfig['provider'] === 'cloudapi' ? 'selected' : '' }}>WhatsApp Cloud API (Meta Oficial)</option>
                            <option value="zapi" {{ $waConfig['provider'] === 'zapi' ? 'selected' : '' }}>Z-API</option>
                            <option value="weni" {{ $waConfig['provider'] === 'weni' ? 'selected' : '' }}>Weni</option>
                            <option value="twilio" {{ $waConfig['provider'] === 'twilio' ? 'selected' : '' }}>Twilio</option>
                        </select>
                    </div>

                    <div id="wizard-myzap-panel" class="alert alert-success py-2 small" style="{{ $waConfig['provider'] === 'myzap' ? '' : 'display:none;' }}">
                        <i class="fab fa-whatsapp mr-1"></i>
                        <strong>MyZap 2.0 Local selecionado:</strong> não requer token ou cadastro na Meta. Após salvar, basta clicar no botão <strong>Status da Conexão</strong> na barra superior ou acessar
                        <a href="{{ route('configuracoes.notificacoes.index', ['tab' => 'whatsapp']) }}" class="font-weight-bold text-white" style="text-decoration: underline;">Configurações &gt; Notificações &gt; WhatsApp</a> para ler o QR Code com o celular da clínica.
                    </div>

                    <div id="wizard-other-provider-panel" class="alert alert-info py-2 small" style="{{ in_array($waConfig['provider'], ['zapi', 'weni', 'twilio'], true) ? '' : 'display:none;' }}">
                        <i class="fas fa-info-circle mr-1"></i>
                        Salve esta etapa e preencha as credenciais específicas do provedor em
                        <a href="{{ route('configuracoes.notificacoes.index', ['tab' => 'whatsapp']) }}" class="font-weight-bold text-white" style="text-decoration: underline;">Configurações &gt; Notificações &gt; WhatsApp</a>.
                    </div>

                    <div id="wizard-meta-only-fields" style="{{ $isMetaCloudApi ? '' : 'display:none;' }}">
                        <div class="form-group">
                            <label>Access Token Permanente (Meta) *</label>
                            <input type="password" name="whatsapp_cloudapi_access_token" class="form-control" placeholder="{{ $waConfig['access_token'] ? '•••••••••• (já preenchido — informe apenas se desejar substituir)' : 'EAAx...ZD' }}">
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>Phone Number ID *</label>
                                <input type="text" name="whatsapp_cloudapi_phone_number_id" class="form-control" value="{{ $waConfig['phone_number_id'] }}" placeholder="Ex.: 105948372615029">
                            </div>
                            <div class="form-group col-md-6">
                                <label>WABA ID (necessário para exportar modelos à Meta)</label>
                                <input type="text" name="whatsapp_cloudapi_waba_id" class="form-control" value="{{ $waConfig['waba_id'] }}" placeholder="ID da Conta WhatsApp Business">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-8">
                                <label>Modo de Envio para Notificações Automáticas</label>
                                <select name="whatsapp_cloudapi_use_templates" class="form-control">
                                    <option value="1" {{ $waConfig['use_templates'] === '1' ? 'selected' : '' }}>Templates Oficiais da Meta (Recomendado para produção)</option>
                                    <option value="0" {{ $waConfig['use_templates'] !== '1' ? 'selected' : '' }}>Texto Livre / Botão Interativo CTA (testes ou janela de 24h)</option>
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                <label>Idioma dos Templates</label>
                                <input type="text" name="whatsapp_cloudapi_template_language" class="form-control" value="{{ $waConfig['template_language'] }}">
                            </div>
                        </div>
                    </div>

                    <hr>
                    <h6 class="font-weight-bold text-success"><i class="fas fa-shopping-cart mr-1"></i> Botão Padrão da Loja Online nas Notificações</h6>
                    <p class="small text-muted mb-2">
                        Por padrão, todas as notificações WhatsApp já incluem o <strong>rodapé institucional Amigo Bicho</strong> (endereço, WhatsApp e e-mail). Mantenha a opção abaixo desmarcada se não desejar anexar link da loja online nas mensagens.
                    </p>
                    <input type="hidden" name="append_store_cta_default" value="0">
                    <div class="custom-control custom-switch mb-2">
                        <input type="checkbox" class="custom-control-input" id="wiz_cta_enabled" name="append_store_cta_default" value="1" {{ $ctaConfig['enabled'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="wiz_cta_enabled">
                            Enviar automaticamente botão em destaque para compra de produtos e agendamento de serviços em TODAS as notificações
                        </label>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-0">
                            <label class="small">Texto do botão (máx. 25 chars)</label>
                            <input type="text" name="store_cta_button_text" class="form-control form-control-sm" maxlength="25" value="{{ $ctaConfig['button_text'] }}">
                        </div>
                        <div class="form-group col-md-6 mb-0">
                            <label class="small">Rodapé do botão (máx. 60 chars)</label>
                            <input type="text" name="store_cta_footer_text" class="form-control form-control-sm" maxlength="60" value="{{ $ctaConfig['footer_text'] }}">
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <a href="{{ route('configuracoes.notificacoes.index') }}" class="btn btn-outline-secondary btn-sm">Abrir Config. Completa</a>
                    <button type="submit" class="btn btn-primary">
                        Salvar WhatsApp e Continuar <i class="fas fa-arrow-right ml-1"></i>
                    </button>
                </div>
            </form>
        </div>

        {{-- ETAPA 5 (SERVIDOR): GATEWAY PIX DINÂMICO (PSP EXTERNO) --}}
        @elseif($activeStep === 'pix_gateway')
        @php $pixCfg = is_array($pixGateway?->config) ? $pixGateway->config : []; @endphp
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-qrcode mr-1"></i> Passo 5 — Gateway de Pagamento (PIX Dinâmico — PSP Externo)</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.save-pix-gateway') }}">
                @csrf
                <div class="card-body">
                    <p class="text-muted small">
                        Informe os dados do PSP escolhido pela clínica (ex.: Sicredi, Sicoob, Efí, Asaas, Cora, Banco do Brasil) para geração de QR Code PIX dinâmico e confirmação automática via webhook.
                    </p>

                    @if($pixGateway)
                    <div class="alert alert-info py-2 small">
                        <strong>URL do Webhook para cadastrar no painel do PSP:</strong><br>
                        <code>{{ route('api.payments.webhook', ['gateway' => $pixGateway->id]) }}</code>
                    </div>
                    @endif

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label>Nome do Gateway *</label>
                            <input type="text" name="gateway_name" class="form-control" required value="{{ old('gateway_name', $pixGateway?->name ?? 'PIX Dinâmico Clínica') }}">
                        </div>
                        <div class="form-group col-md-6">
                            <label>Nome do PSP / Banco</label>
                            <input type="text" name="psp_name" class="form-control" value="{{ old('psp_name', $pixCfg['psp_name'] ?? '') }}" placeholder="Ex.: Sicredi PIX, Efí, Asaas">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>URL Base da API do PSP *</label>
                        <input type="url" name="api_base_url" class="form-control" required value="{{ old('api_base_url', $pixCfg['api_base_url'] ?? '') }}" placeholder="https://api.seupsp.com.br/v1">
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label>Token / API Key do PSP {{ $pixGateway ? '(deixe em branco para manter)' : '*' }}</label>
                            <input type="password" name="secret_key" class="form-control" placeholder="{{ $pixGateway ? '•••••••• (já cadastrado)' : 'Cole o token da API do PSP' }}">
                        </div>
                        <div class="form-group col-md-6">
                            <label>Segredo HMAC do Webhook {{ $pixGateway ? '(deixe em branco para manter)' : '*' }}</label>
                            <input type="password" name="webhook_secret" class="form-control" placeholder="{{ $pixGateway ? '•••••••• (já cadastrado)' : 'Chave secreta para validar webhooks' }}">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label>Chave PIX da Clínica (opcional)</label>
                            <input type="text" name="pix_key" class="form-control" value="{{ old('pix_key', $pixCfg['pix_key'] ?? '') }}" placeholder="CNPJ, e-mail ou chave aleatória">
                        </div>
                        <div class="form-group col-md-6 d-flex align-items-end">
                            <div class="custom-control custom-switch mb-2">
                                <input type="checkbox" class="custom-control-input" id="pix_sandbox" name="is_sandbox" value="1" {{ old('is_sandbox', $pixGateway?->is_sandbox ?? false) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="pix_sandbox">Modo Sandbox / Homologação</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <a href="{{ route('payment-gateways.index') }}" class="btn btn-outline-secondary btn-sm">Ver Todos os Gateways</a>
                    <button type="submit" class="btn btn-primary">
                        Salvar Gateway PIX e Continuar <i class="fas fa-arrow-right ml-1"></i>
                    </button>
                </div>
            </form>
        </div>

        {{-- ETAPA 6 (SERVIDOR): PEDIDOS ONLINE — ENTREGA, RETIRADA, TAXA FIXA E UNIDADES --}}
        @elseif($activeStep === 'online_orders_config')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-truck mr-1"></i> Passo 6 — Pedidos Online (Entrega, Retirada, Taxa Fixa e Unidades)</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.save-online-orders') }}">
                @csrf
                <div class="card-body">
                    <div class="custom-control custom-switch mb-2">
                        <input type="checkbox" class="custom-control-input" id="wiz_pickup" name="pickup_enabled" value="1" {{ $onlineConfig['pickup_enabled'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="wiz_pickup">Habilitar Retirada na Clínica</label>
                    </div>
                    <div class="custom-control custom-switch mb-3">
                        <input type="checkbox" class="custom-control-input" id="wiz_delivery" name="delivery_enabled" value="1" {{ $onlineConfig['delivery_enabled'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="wiz_delivery">Habilitar Entrega (com conferência manual do endereço antes de liberar o PIX)</label>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label>Taxa Fixa de Entrega (R$) *</label>
                            <input type="number" step="0.01" min="0" name="delivery_fee" class="form-control" value="{{ number_format((float)$onlineConfig['delivery_fee'], 2, '.', '') }}" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label>Reserva PIX (minutos) *</label>
                            <input type="number" min="5" max="180" name="reservation_ttl_minutes" class="form-control" value="{{ $onlineConfig['reservation_ttl_minutes'] }}" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label>Capacidade Banho &amp; Tosa *</label>
                            <input type="number" min="1" max="10" name="grooming_capacity" class="form-control" value="{{ $onlineConfig['grooming_capacity'] }}" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label>Início do Expediente</label>
                            <input type="time" name="business_hours_start" class="form-control" value="{{ $onlineConfig['business_hours_start'] }}" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label>Fim do Expediente</label>
                            <input type="time" name="business_hours_end" class="form-control" value="{{ $onlineConfig['business_hours_end'] }}" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label>Intervalo de Horários (min)</label>
                            <input type="number" min="15" max="120" name="slot_interval_minutes" class="form-control" value="{{ $onlineConfig['slot_interval_minutes'] }}" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <label class="small font-weight-bold">Unidades para Retirada</label>
                            @foreach($branches as $b)
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="wiz_pb_{{ $b->id }}" name="pickup_branch_ids[]" value="{{ $b->id }}" {{ in_array($b->id, $onlineConfig['pickup_branch_ids'], true) ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="wiz_pb_{{ $b->id }}">{{ $b->name }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="col-md-6">
                            <label class="small font-weight-bold">Unidades para Entrega</label>
                            @foreach($branches as $b)
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="wiz_db_{{ $b->id }}" name="delivery_branch_ids[]" value="{{ $b->id }}" {{ in_array($b->id, $onlineConfig['delivery_branch_ids'], true) ? 'checked' : '' }}>
                                    <label class="custom-control-label" for="wiz_db_{{ $b->id }}">{{ $b->name }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <a href="{{ route('online-orders.settings') }}" class="btn btn-outline-secondary btn-sm">Tela Completa de Pedidos Online</a>
                    <button type="submit" class="btn btn-primary">
                        Salvar e Continuar <i class="fas fa-arrow-right ml-1"></i>
                    </button>
                </div>
            </form>
        </div>

        {{-- ETAPA 7 (SERVIDOR): CATÁLOGO ONLINE (MARCAR PRODUTOS E SERVIÇOS EM LOTE) --}}
        @elseif($activeStep === 'online_catalog')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-shopping-bag mr-1"></i> Passo 7 — Disponibilizar Produtos e Serviços no WhatsApp</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.save-online-catalog') }}">
                @csrf
                <div class="card-body">
                    <p class="text-muted small">
                        Marque abaixo os <strong>serviços</strong> e <strong>produtos</strong> que deseja disponibilizar imediatamente para compra e agendamento pelo WhatsApp.
                    </p>

                    <h6 class="font-weight-bold text-info"><i class="fas fa-cut mr-1"></i> Serviços ({{ $services->count() }})</h6>
                    <div class="border rounded p-2 mb-3" style="max-height: 180px; overflow-y: auto;">
                        @forelse($services as $svc)
                            <div class="custom-control custom-checkbox py-1 border-bottom">
                                <input type="checkbox" class="custom-control-input" id="wiz_svc_{{ $svc->id }}" name="service_ids[]" value="{{ $svc->id }}" {{ $svc->available_online ? 'checked' : '' }}>
                                <label class="custom-control-label" for="wiz_svc_{{ $svc->id }}">
                                    <strong>{{ $svc->name }}</strong>
                                    <span class="text-muted small">— R$ {{ number_format((float)$svc->price, 2, ',', '.') }} {{ $svc->duration ? '(' . $svc->duration . ' min)' : '' }}</span>
                                </label>
                            </div>
                        @empty
                            <span class="text-muted small">Nenhum serviço ativo cadastrado.</span>
                        @endforelse
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <h6 class="font-weight-bold text-success mb-0"><i class="fas fa-box-open mr-1"></i> Produtos (exibindo até 300)</h6>
                        <input type="search" id="wizProductFilter" class="form-control form-control-sm" style="max-width: 240px;" placeholder="Filtrar produto..." oninput="filterWizardProducts(this.value)">
                    </div>
                    <div class="border rounded p-2" style="max-height: 260px; overflow-y: auto;">
                        @forelse($products as $prod)
                            <input type="hidden" name="visible_product_ids[]" value="{{ $prod->id }}">
                            <div class="custom-control custom-checkbox py-1 border-bottom wiz-prod-row" data-name="{{ mb_strtolower($prod->name) }}">
                                <input type="checkbox" class="custom-control-input" id="wiz_prod_{{ $prod->id }}" name="product_ids[]" value="{{ $prod->id }}" {{ $prod->available_online ? 'checked' : '' }}>
                                <label class="custom-control-label" for="wiz_prod_{{ $prod->id }}">
                                    <strong>{{ $prod->name }}</strong>
                                    <span class="text-muted small">
                                        — R$ {{ number_format((float)($prod->sale_price ?? 0), 2, ',', '.') }} • Estoque: {{ $prod->formatted_stock }}
                                    </span>
                                    @if((float)($prod->stock ?? 0) <= 0 || (float)($prod->sale_price ?? 0) <= 0)
                                        <span class="badge badge-warning ml-1" title="Para aparecer no catálogo do WhatsApp, informe preço e estoque > 0 no cadastro do produto">
                                            {{ (float)($prod->stock ?? 0) <= 0 ? 'Sem estoque' : 'Sem preço' }}
                                        </span>
                                    @endif
                                </label>
                            </div>
                        @empty
                            <span class="text-muted small">Nenhum produto ativo cadastrado.</span>
                        @endforelse
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <div>
                        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary btn-sm">Cadastro de Produtos</a>
                        <a href="{{ route('services.index') }}" class="btn btn-outline-secondary btn-sm">Cadastro de Serviços</a>
                    </div>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check-circle mr-1"></i> Salvar Catálogo Online
                    </button>
                </div>
            </form>
        </div>

        {{-- ETAPA 2 (TERMINAL DE REDE): CONEXÃO AO SERVIDOR --}}
        @elseif($activeStep === 'terminal_connection')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-network-wired mr-1"></i> Passo 2 — Conexão do Terminal ao Servidor Principal</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.save-terminal') }}">
                @csrf
                <input type="hidden" name="step_target" value="terminal_validation">
                <div class="card-body">
                    <p class="text-muted">
                        Como este computador é um <strong>Terminal de Rede</strong>, ele não precisa executar rotinas de servidor (banco de dados ou agendador de vacinas). Basta apontá-lo para o endereço do <strong>Servidor Principal</strong> na rede local.
                    </p>
                    <div class="form-group">
                        <label for="terminal_server_url">Endereço (IP ou URL) do Servidor Principal *</label>
                        <input type="url" id="terminal_server_url" name="terminal_server_url" class="form-control" required
                               value="{{ old('terminal_server_url', $terminalServerUrl ?: 'http://192.168.0.150:8080') }}"
                               placeholder="Ex.: http://192.168.0.150:8080">
                        <small class="text-muted">Você encontra o IP exato na tela do terminal do Servidor Principal ou no arquivo <code>server_info.txt</code>.</small>
                    </div>
                    <div class="custom-control custom-checkbox mb-2">
                        <input type="checkbox" class="custom-control-input" id="connection_tested" name="connection_tested" value="1" {{ !empty($terminalChecklist['connection_tested']) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="connection_tested">Confirmo que o servidor responde normalmente na rede local</label>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <button type="submit" name="test_now" value="1" class="btn btn-info">
                        <i class="fas fa-plug mr-1"></i> Testar Conexão e Salvar
                    </button>
                    <button type="submit" class="btn btn-primary">
                        Salvar e Avançar <i class="fas fa-arrow-right ml-1"></i>
                    </button>
                </div>
            </form>
        </div>

        {{-- ETAPA 3 (TERMINAL DE REDE): VALIDAÇÃO FINAL --}}
        @elseif($activeStep === 'terminal_validation')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-check-double mr-1"></i> Passo 3 — Atalho no Desktop &amp; Validação do Terminal</h3>
            </div>
            <form method="POST" action="{{ route('setup-wizard.save-terminal') }}">
                @csrf
                <input type="hidden" name="step_target" value="terminal_validation">
                <div class="card-body">
                    <ol class="pl-3">
                        <li class="mb-2">Na pasta de instalação, execute <code>Criar Atalho no Desktop do Terminal.bat</code> (ou <code>Conectar ao Amigo Bicho (Terminal).bat</code>) para criar o ícone direto na Área de Trabalho.</li>
                        <li class="mb-2">Abra o atalho e confirme que a tela de login do <strong>Amigo Bicho</strong> carrega pelo endereço <code>{{ $terminalServerUrl ?: 'http://IP-DO-SERVIDOR:8080' }}</code>.</li>
                        <li class="mb-2">Teste o login com o usuário deste posto de trabalho e verifique a impressora padrão para receituários/atestados.</li>
                    </ol>
                    <hr>
                    <input type="hidden" name="shortcut_created" value="0">
                    <div class="custom-control custom-checkbox mb-2">
                        <input type="checkbox" class="custom-control-input" id="shortcut_created" name="shortcut_created" value="1" {{ !empty($terminalChecklist['shortcut_created']) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="shortcut_created">Atalho de Terminal criado na Área de Trabalho</label>
                    </div>
                    <input type="hidden" name="login_verified" value="0">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="login_verified" name="login_verified" value="1" {{ !empty($terminalChecklist['login_verified']) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="login_verified">Login e acesso ao sistema validados neste terminal</label>
                    </div>
                </div>
                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check-circle mr-1"></i> Concluir Configuração do Terminal
                    </button>
                </div>
            </form>
        </div>
        @endif

    </div>
</div>
@endsection

@push('scripts')
<script>
function toggleModeFields() {
    var serverRadio = document.getElementById('mode_server');
    var fields = document.getElementById('serverClinicFields');
    if (serverRadio && fields) {
        fields.style.display = serverRadio.checked ? 'block' : 'none';
    }
}
function filterWizardProducts(q) {
    var term = (q || '').trim().toLowerCase();
    document.querySelectorAll('.wiz-prod-row').forEach(function(row) {
        var name = row.getAttribute('data-name') || '';
        row.style.display = (!term || name.indexOf(term) !== -1) ? '' : 'none';
    });
}
function toggleWizardWhatsappProvider() {
    var sel = document.getElementById('wiz_whatsapp_provider');
    if (!sel) return;
    var val = sel.value || 'myzap';
    var isMeta = (val === 'cloudapi');
    var isMyzap = (val === 'myzap');
    var isOther = (!isMeta && !isMyzap);

    var metaFields = document.getElementById('wizard-meta-only-fields');
    var metaActions = document.getElementById('wizard-meta-actions');
    var myzapPanel = document.getElementById('wizard-myzap-panel');
    var otherPanel = document.getElementById('wizard-other-provider-panel');

    if (metaFields) metaFields.style.display = isMeta ? '' : 'none';
    if (metaActions) metaActions.style.display = isMeta ? '' : 'none';
    if (myzapPanel) myzapPanel.style.display = isMyzap ? '' : 'none';
    if (otherPanel) otherPanel.style.display = isOther ? '' : 'none';
}
toggleModeFields();
toggleWizardWhatsappProvider();
</script>
@endpush

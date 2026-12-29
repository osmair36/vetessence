@extends('layouts.adminlte', ['title' => 'Notificações'])

@push('styles')
<style>
.nav-tabs .nav-link.active {
    font-weight: 600;
}
</style>
@endpush

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-md-10 offset-md-1">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-bell mr-2"></i>Configurações de Notificação</h5>
                </div>
                <div class="card-body">
                    <ul class="nav nav-tabs" id="notificationTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="email-tab" data-toggle="tab" href="#email" role="tab">
                                <i class="fas fa-envelope mr-1"></i> E-mail
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="sms-tab" data-toggle="tab" href="#sms" role="tab">
                                <i class="fas fa-sms mr-1"></i> SMS
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="whatsapp-tab" data-toggle="tab" href="#whatsapp" role="tab">
                                <i class="fab fa-whatsapp mr-1"></i> WhatsApp
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="ajuda-tab" data-toggle="tab" href="#ajuda" role="tab">
                                <i class="fas fa-question-circle mr-1"></i> Ajuda
                            </a>
                        </li>
                    </ul>

                    <form method="POST" action="{{ route('configuracoes.notificacoes.update') }}">
                        @csrf
                        @method('PUT')

                        <div class="tab-content mt-3" id="notificationTabsContent">
                            {{-- TAB EMAIL --}}
                            <div class="tab-pane fade show active" id="email" role="tabpanel">
                                <div class="form-group">
                                    <label>Provedor de E-mail</label>
                                    <select name="email_provider" class="form-control provider-select" data-group="email">
                                        <option value="">-- Selecione --</option>
                                        <option value="mailersend" {{ notification_config('email_provider') === 'mailersend' ? 'selected' : '' }}>MailerSend</option>
                                        <option value="mailgun" {{ notification_config('email_provider') === 'mailgun' ? 'selected' : '' }}>Mailgun</option>
                                        <option value="ses" {{ notification_config('email_provider') === 'ses' ? 'selected' : '' }}>Amazon SES</option>
                                        <option value="sendgrid" {{ notification_config('email_provider') === 'sendgrid' ? 'selected' : '' }}>SendGrid</option>
                                        <option value="smtp" {{ notification_config('email_provider') === 'smtp' ? 'selected' : '' }}>SMTP</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>E-mail remetente</label>
                                    <input type="email" name="email_from" class="form-control" value="{{ notification_config('email_from', '') }}" placeholder="noreply@exemplo.com">
                                </div>

                                <div class="form-group">
                                    <label>Nome do remetente</label>
                                    <input type="text" name="email_from_name" class="form-control" value="{{ notification_config('email_from_name', '') }}" placeholder="Clínica Veterinária">
                                </div>

                                {{-- MailerSend --}}
                                <div class="provider-fields" data-provider="mailersend" data-group="email" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fas fa-paper-plane mr-1"></i>MailerSend</h6>
                                    <p class="text-muted small">
                                        <i class="fas fa-info-circle mr-1"></i>
                                        Utilize a API Key gerada no painel MailerSend.
                                    </p>
                                    <div class="form-group">
                                        <label>API Key</label>
                                        <input type="password" name="email_mailersend_api_key" class="form-control" value="{{ notification_config('email_mailersend_api_key', '') }}" placeholder="mlsn.********">
                                    </div>
                                </div>

                                {{-- SMTP --}}
                                <div class="provider-fields" data-provider="smtp" data-group="email" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fas fa-server mr-1"></i>SMTP</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Servidor</label>
                                                <input type="text" name="email_smtp_host" class="form-control" value="{{ notification_config('email_smtp_host', '') }}" placeholder="smtp.exemplo.com">
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <div class="form-group">
                                                <label>Porta</label>
                                                <input type="text" name="email_smtp_port" class="form-control" value="{{ notification_config('email_smtp_port', '587') }}" placeholder="587">
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label>Criptografia</label>
                                                <select name="email_smtp_encryption" class="form-control">
                                                    <option value="tls" {{ notification_config('email_smtp_encryption', 'tls') === 'tls' ? 'selected' : '' }}>TLS</option>
                                                    <option value="ssl" {{ notification_config('email_smtp_encryption', 'tls') === 'ssl' ? 'selected' : '' }}>SSL</option>
                                                    <option value="null" {{ notification_config('email_smtp_encryption', 'tls') === 'null' ? 'selected' : '' }}>Nenhuma</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Usuário</label>
                                                <input type="text" name="email_smtp_username" class="form-control" value="{{ notification_config('email_smtp_username', '') }}" placeholder="seu@email.com">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Senha</label>
                                                <input type="password" name="email_smtp_password" class="form-control" value="{{ notification_config('email_smtp_password', '') }}" placeholder="********">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Mailgun --}}
                                <div class="provider-fields" data-provider="mailgun" data-group="email" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fas fa-bullseye mr-1"></i>Mailgun</h6>
                                    <div class="form-group">
                                        <label>Domínio</label>
                                        <input type="text" name="email_mailgun_domain" class="form-control" value="{{ notification_config('email_mailgun_domain', '') }}" placeholder="mg.exemplo.com">
                                    </div>
                                    <div class="form-group">
                                        <label>API Secret</label>
                                        <input type="password" name="email_mailgun_secret" class="form-control" value="{{ notification_config('email_mailgun_secret', '') }}" placeholder="********">
                                    </div>
                                    <div class="form-group">
                                        <label>Endpoint</label>
                                        <select name="email_mailgun_endpoint" class="form-control">
                                            <option value="api.mailgun.net" {{ notification_config('email_mailgun_endpoint', 'api.mailgun.net') === 'api.mailgun.net' ? 'selected' : '' }}>api.mailgun.net (EUA)</option>
                                            <option value="api.eu.mailgun.net" {{ notification_config('email_mailgun_endpoint', 'api.mailgun.net') === 'api.eu.mailgun.net' ? 'selected' : '' }}>api.eu.mailgun.net (Europa)</option>
                                        </select>
                                    </div>
                                </div>

                                {{-- SES --}}
                                <div class="provider-fields" data-provider="ses" data-group="email" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fas fa-cloud mr-1"></i>Amazon SES</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Access Key ID</label>
                                                <input type="text" name="email_ses_key" class="form-control" value="{{ notification_config('email_ses_key', '') }}" placeholder="AKIA...">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Secret Access Key</label>
                                                <input type="password" name="email_ses_secret" class="form-control" value="{{ notification_config('email_ses_secret', '') }}" placeholder="********">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Região</label>
                                        <select name="email_ses_region" class="form-control">
                                            <option value="us-east-1" {{ notification_config('email_ses_region', 'us-east-1') === 'us-east-1' ? 'selected' : '' }}>US East (N. Virginia)</option>
                                            <option value="us-west-2" {{ notification_config('email_ses_region', 'us-east-1') === 'us-west-2' ? 'selected' : '' }}>US West (Oregon)</option>
                                            <option value="sa-east-1" {{ notification_config('email_ses_region', 'us-east-1') === 'sa-east-1' ? 'selected' : '' }}>South America (São Paulo)</option>
                                            <option value="eu-west-1" {{ notification_config('email_ses_region', 'us-east-1') === 'eu-west-1' ? 'selected' : '' }}>EU (Ireland)</option>
                                        </select>
                                    </div>
                                </div>

                                {{-- SendGrid --}}
                                <div class="provider-fields" data-provider="sendgrid" data-group="email" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fas fa-paper-plane mr-1"></i>SendGrid</h6>
                                    <div class="form-group">
                                        <label>API Key</label>
                                        <input type="password" name="email_sendgrid_api_key" class="form-control" value="{{ notification_config('email_sendgrid_api_key', '') }}" placeholder="SG.********">
                                    </div>
                                </div>
                            </div>

                            {{-- TAB SMS --}}
                            <div class="tab-pane fade" id="sms" role="tabpanel">
                                <div class="form-group">
                                    <label>Provedor de SMS</label>
                                    <select name="sms_provider" class="form-control provider-select" data-group="sms">
                                        <option value="">-- Selecione --</option>
                                        <option value="twilio" {{ notification_config('sms_provider') === 'twilio' ? 'selected' : '' }}>Twilio</option>
                                        <option value="zenvio" {{ notification_config('sms_provider') === 'zenvio' ? 'selected' : '' }}>Zenvio</option>
                                        <option value="sns" {{ notification_config('sms_provider') === 'sns' ? 'selected' : '' }}>Amazon SNS</option>
                                    </select>
                                </div>

                                <div class="provider-fields" data-provider="twilio" data-group="sms" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fab fa-twilio mr-1"></i>Twilio</h6>
                                    <div class="form-group">
                                        <label>Account SID</label>
                                        <input type="text" name="sms_twilio_account_sid" class="form-control" value="{{ notification_config('sms_twilio_account_sid', '') }}" placeholder="AC...">
                                    </div>
                                    <div class="form-group">
                                        <label>Auth Token</label>
                                        <input type="password" name="sms_twilio_auth_token" class="form-control" value="{{ notification_config('sms_twilio_auth_token', '') }}" placeholder="********">
                                    </div>
                                    <div class="form-group">
                                        <label>Número de origem</label>
                                        <input type="text" name="sms_twilio_from_number" class="form-control" value="{{ notification_config('sms_twilio_from_number', '') }}" placeholder="+5511999999999">
                                    </div>
                                </div>

                                <div class="provider-fields" data-provider="zenvio" data-group="sms" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fas fa-comment-dots mr-1"></i>Zenvio</h6>
                                    <div class="form-group">
                                        <label>API Key</label>
                                        <input type="password" name="sms_zenvio_api_key" class="form-control" value="{{ notification_config('sms_zenvio_api_key', '') }}" placeholder="********">
                                    </div>
                                    <div class="form-group">
                                        <label>Número de origem</label>
                                        <input type="text" name="sms_zenvio_from_number" class="form-control" value="{{ notification_config('sms_zenvio_from_number', '') }}" placeholder="+5511999999999">
                                    </div>
                                </div>

                                <div class="provider-fields" data-provider="sns" data-group="sms" style="display:none;">
                                    <h6 class="text-primary mt-3"><i class="fas fa-cloud mr-1"></i>Amazon SNS</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Access Key ID</label>
                                                <input type="text" name="sms_sns_key" class="form-control" value="{{ notification_config('sms_sns_key', '') }}" placeholder="AKIA...">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Secret Access Key</label>
                                                <input type="password" name="sms_sns_secret" class="form-control" value="{{ notification_config('sms_sns_secret', '') }}" placeholder="********">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Região</label>
                                        <select name="sms_sns_region" class="form-control">
                                            <option value="us-east-1" {{ notification_config('sms_sns_region', 'us-east-1') === 'us-east-1' ? 'selected' : '' }}>US East (N. Virginia)</option>
                                            <option value="us-west-2" {{ notification_config('sms_sns_region', 'us-east-1') === 'us-west-2' ? 'selected' : '' }}>US West (Oregon)</option>
                                            <option value="sa-east-1" {{ notification_config('sms_sns_region', 'us-east-1') === 'sa-east-1' ? 'selected' : '' }}>South America (São Paulo)</option>
                                            <option value="eu-west-1" {{ notification_config('sms_sns_region', 'us-east-1') === 'eu-west-1' ? 'selected' : '' }}>EU (Ireland)</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            {{-- TAB WHATSAPP --}}
                            @php
                                $selectedWhatsAppProvider = trim((string) notification_config('whatsapp_provider', '')) ?: 'myzap';
                            @endphp
                            <div class="tab-pane fade" id="whatsapp" role="tabpanel">
                                <div class="form-group">
                                    <label>Provedor de WhatsApp</label>
                                    <select name="whatsapp_provider" class="form-control provider-select" data-group="whatsapp">
                                        <option value="myzap" {{ $selectedWhatsAppProvider === 'myzap' ? 'selected' : '' }}>MyZap 2.0 (WhatsApp local via QR Code — Padrão)</option>
                                        <option value="zapi" {{ $selectedWhatsAppProvider === 'zapi' ? 'selected' : '' }}>Z-API</option>
                                        <option value="weni" {{ $selectedWhatsAppProvider === 'weni' ? 'selected' : '' }}>Weni</option>
                                        <option value="cloudapi" {{ $selectedWhatsAppProvider === 'cloudapi' ? 'selected' : '' }}>WhatsApp Cloud API (Meta)</option>
                                        <option value="twilio" {{ $selectedWhatsAppProvider === 'twilio' ? 'selected' : '' }}>Twilio WhatsApp</option>
                                    </select>
                                </div>

                                @include('configuracoes.notificacoes.partials.myzap')

                                <div class="provider-fields" data-provider="zapi" data-group="whatsapp" style="display:none;">
                                    <h6 class="text-success mt-3"><i class="fas fa-bolt mr-1"></i>Z-API</h6>
                                    <div class="form-group">
                                        <label>API URL</label>
                                        <input type="text" name="whatsapp_zapi_url" class="form-control" value="{{ notification_config('whatsapp_zapi_url', '') }}" placeholder="https://api.z-api.io/v1">
                                    </div>
                                    <div class="form-group">
                                        <label>API Token</label>
                                        <input type="password" name="whatsapp_zapi_token" class="form-control" value="{{ notification_config('whatsapp_zapi_token', '') }}" placeholder="********">
                                    </div>
                                    <div class="form-group">
                                        <label>Instance ID</label>
                                        <input type="text" name="whatsapp_zapi_instance" class="form-control" value="{{ notification_config('whatsapp_zapi_instance', '') }}" placeholder="Instance ID">
                                    </div>
                                </div>

                                <div class="provider-fields" data-provider="weni" data-group="whatsapp" style="display:none;">
                                    <h6 class="text-success mt-3"><i class="fas fa-robot mr-1"></i>Weni</h6>
                                    <div class="form-group">
                                        <label>API Key</label>
                                        <input type="password" name="whatsapp_weni_api_key" class="form-control" value="{{ notification_config('whatsapp_weni_api_key', '') }}" placeholder="********">
                                    </div>
                                    <div class="form-group">
                                        <label>Project UUID</label>
                                        <input type="text" name="whatsapp_weni_project_uuid" class="form-control" value="{{ notification_config('whatsapp_weni_project_uuid', '') }}" placeholder="UUID do projeto">
                                    </div>
                                    <div class="form-group">
                                        <label>Número de origem</label>
                                        <input type="text" name="whatsapp_weni_from_number" class="form-control" value="{{ notification_config('whatsapp_weni_from_number', '') }}" placeholder="+5511999999999">
                                    </div>
                                </div>

                                <div class="provider-fields" data-provider="cloudapi" data-group="whatsapp" style="display:none;">
                                    <h6 class="text-success mt-3"><i class="fab fa-facebook mr-1"></i>WhatsApp Cloud API (Meta)</h6>
                                    <div class="form-group">
                                        <label>Access Token (permanente)</label>
                                        <input type="password" name="whatsapp_cloudapi_access_token" class="form-control" value="{{ notification_config('whatsapp_cloudapi_access_token', '') }}" placeholder="EAAx...ZD">
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Phone Number ID</label>
                                                <input type="text" name="whatsapp_cloudapi_phone_number_id" class="form-control" value="{{ notification_config('whatsapp_cloudapi_phone_number_id', '') }}" placeholder="ID do número de telefone (ex.: 105948372615029)">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>WABA ID <small class="text-muted">(ID da Conta WhatsApp Business)</small></label>
                                                <input type="text" name="whatsapp_cloudapi_waba_id" class="form-control" value="{{ notification_config('whatsapp_cloudapi_waba_id', '') }}" placeholder="Opcional — necessário para exportar modelos para a Meta">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-8">
                                            <div class="form-group">
                                                <label>Modo de Envio para Notificações Automáticas</label>
                                                <select name="whatsapp_cloudapi_use_templates" class="form-control">
                                                    <option value="1" {{ notification_config('whatsapp_cloudapi_use_templates', '0') === '1' ? 'selected' : '' }}>Usar Modelos Oficiais Aprovados (Templates) — Recomendado para produção</option>
                                                    <option value="0" {{ notification_config('whatsapp_cloudapi_use_templates', '0') !== '1' ? 'selected' : '' }}>Texto Livre (somente testes ou dentro da janela de 24h)</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label>Idioma dos Templates</label>
                                                <input type="text" name="whatsapp_cloudapi_template_language" class="form-control" value="{{ notification_config('whatsapp_cloudapi_template_language', 'pt_BR') }}" placeholder="pt_BR">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Template de Autenticação OTP (Portal do Tutor)</label>
                                        <input type="text" name="whatsapp_otp_template" class="form-control" value="{{ notification_config('whatsapp_otp_template', 'tutor_login_otp') }}" placeholder="tutor_login_otp">
                                        <small class="form-text text-muted">
                                            Nome exato do modelo (categoria <code>AUTHENTICATION</code>) aprovado na Meta para envio do código de 6 dígitos do Portal do Tutor.
                                        </small>
                                    </div>
                                    <div class="bg-light border rounded p-3 small mb-2">
                                        <i class="fas fa-info-circle text-info mr-1"></i>
                                        <strong>Regra oficial da Meta:</strong> para iniciar conversas automáticas fora da janela de 24h (lembretes de vacina, banho e tosa, consultas e aniversário), a Meta exige modelos (templates) previamente aprovados.
                                        Telefones dos tutores com ou sem parênteses (ex.: <code>(44) 99999-9999</code>) são convertidos automaticamente para o formato internacional exigido pela Meta (<code>5544999999999</code>).
                                        @if(\Illuminate\Support\Facades\Route::has('vaccination-center.index'))
                                            <div class="mt-2">
                                                <a href="{{ route('vaccination-center.index', ['tab' => 'configuracoes']) }}#meta-templates-card"
                                                   class="btn btn-sm btn-success"
                                                   style="color: #ffffff !important; text-decoration: none; font-weight: 500;">
                                                    <i class="fas fa-cloud-upload-alt mr-1"></i> Gerenciar e Exportar Modelos para a Meta
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <div class="provider-fields" data-provider="twilio" data-group="whatsapp" style="display:none;">
                                    <h6 class="text-success mt-3"><i class="fab fa-twilio mr-1"></i>Twilio WhatsApp</h6>
                                    <div class="form-group">
                                        <label>Account SID</label>
                                        <input type="text" name="whatsapp_twilio_account_sid" class="form-control" value="{{ notification_config('whatsapp_twilio_account_sid', '') }}" placeholder="AC...">
                                    </div>
                                    <div class="form-group">
                                        <label>Auth Token</label>
                                        <input type="password" name="whatsapp_twilio_auth_token" class="form-control" value="{{ notification_config('whatsapp_twilio_auth_token', '') }}" placeholder="********">
                                    </div>
                                    <div class="form-group">
                                        <label>Número de origem (WhatsApp Sandbox/Approved)</label>
                                        <input type="text" name="whatsapp_twilio_from_number" class="form-control" value="{{ notification_config('whatsapp_twilio_from_number', '') }}" placeholder="+14155238886">
                                    </div>
                                </div>
                            </div>

                            {{-- TAB AJUDA (GUIA PDF WHATSAPP CLOUD API + MODO COEXISTÊNCIA) --}}
                            <div class="tab-pane fade" id="ajuda" role="tabpanel" aria-labelledby="ajuda-tab">
                                <div class="d-flex justify-content-between align-items-center flex-wrap mb-3" style="gap: 8px;">
                                    <div>
                                        <h6 class="mb-0 font-weight-bold text-success">
                                            <i class="fas fa-file-pdf mr-1"></i> Guia Passo a Passo: WhatsApp Cloud API + Modo Coexistência (Meta)
                                        </h6>
                                        <small class="text-muted">Manual integrado ao sistema com o passo a passo completo para conectar a API oficial mantendo o WhatsApp Business ativo no celular.</small>
                                    </div>
                                    <div class="d-flex flex-wrap" style="gap: 6px;">
                                        <button type="button"
                                                id="whatsapp-help-close-btn"
                                                class="btn btn-sm btn-secondary"
                                                style="color: #ffffff !important;">
                                            <i class="fas fa-arrow-left mr-1"></i> Voltar / Fechar Ajuda
                                        </button>
                                        <a href="{{ route('configuracoes.notificacoes.ajuda-whatsapp-pdf') }}"
                                           target="_blank"
                                           rel="noopener"
                                           class="btn btn-sm btn-outline-secondary"
                                           style="text-decoration: none;">
                                            <i class="fas fa-external-link-alt mr-1"></i> Abrir em Nova Aba
                                        </a>
                                        <a href="{{ route('configuracoes.notificacoes.ajuda-whatsapp-pdf', ['download' => 1]) }}"
                                           class="btn btn-sm btn-success"
                                           style="color: #ffffff !important; text-decoration: none;">
                                            <i class="fas fa-download mr-1"></i> Baixar PDF
                                        </a>
                                    </div>
                                </div>

                                <div class="border rounded bg-light" style="overflow: hidden;">
                                    <iframe id="whatsapp-help-pdf-frame"
                                            title="Guia de Configuração WhatsApp Cloud API + Modo Coexistência (Meta)"
                                            data-src="{{ route('configuracoes.notificacoes.ajuda-whatsapp-pdf') }}#view=FitH"
                                            src=""
                                            style="width: 100%; height: 75vh; min-height: 620px; border: 0; display: block;">
                                    </iframe>
                                </div>

                                <div class="mt-3 text-right">
                                    <button type="button"
                                            class="btn btn-sm btn-secondary whatsapp-help-close-trigger"
                                            style="color: #ffffff !important;">
                                        <i class="fas fa-times mr-1"></i> Fechar Arquivo de Ajuda e Voltar
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4" id="notification-save-bar">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save mr-1"></i> Salvar Configurações
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

<script>
(function() {
    function toggleProviderFields(group) {
        var select = document.querySelector('.provider-select[data-group="' + group + '"]');
        if (!select) return;
        var selected = select.value;
        var fields = document.querySelectorAll('.provider-fields[data-group="' + group + '"]');
        for (var i = 0; i < fields.length; i++) {
            fields[i].style.display = fields[i].dataset.provider === selected ? 'block' : 'none';
        }
    }

    var lastNonHelpTab = '#whatsapp';

    function handleActiveTab(targetSelector) {
        var saveBar = document.getElementById('notification-save-bar');
        var isHelpTab = targetSelector === '#ajuda';

        if (!isHelpTab && targetSelector) {
            lastNonHelpTab = targetSelector;
        }

        if (saveBar) {
            saveBar.style.display = isHelpTab ? 'none' : 'block';
        }

        var iframe = document.getElementById('whatsapp-help-pdf-frame');
        if (isHelpTab) {
            if (iframe && !iframe.getAttribute('src')) {
                iframe.setAttribute('src', iframe.getAttribute('data-src'));
            }
        }
    }

    function closeHelpAndReturn() {
        var iframe = document.getElementById('whatsapp-help-pdf-frame');
        if (iframe) {
            iframe.setAttribute('src', '');
        }

        var targetTab = document.querySelector('#notificationTabs a[href="' + lastNonHelpTab + '"]')
            || document.getElementById('whatsapp-tab')
            || document.getElementById('email-tab');

        if (targetTab) {
            if (window.jQuery && typeof window.jQuery(targetTab).tab === 'function') {
                window.jQuery(targetTab).tab('show');
            } else {
                targetTab.click();
            }
            handleActiveTab(targetTab.getAttribute('href'));
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        var selects = document.querySelectorAll('.provider-select');
        for (var i = 0; i < selects.length; i++) {
            toggleProviderFields(selects[i].dataset.group);
            selects[i].addEventListener('change', function() {
                toggleProviderFields(this.dataset.group);
            });
        }

        var tabLinks = document.querySelectorAll('#notificationTabs a[data-toggle="tab"]');
        for (var j = 0; j < tabLinks.length; j++) {
            tabLinks[j].addEventListener('click', function() {
                handleActiveTab(this.getAttribute('href'));
            });
        }

        if (window.jQuery) {
            window.jQuery('#notificationTabs a[data-toggle="tab"]').on('shown.bs.tab', function(e) {
                handleActiveTab(e.target.getAttribute('href'));
            });
        }

        var closeBtn = document.getElementById('whatsapp-help-close-btn');
        if (closeBtn) {
            closeBtn.addEventListener('click', closeHelpAndReturn);
        }
        var extraCloseBtns = document.querySelectorAll('.whatsapp-help-close-trigger');
        for (var k = 0; k < extraCloseBtns.length; k++) {
            extraCloseBtns[k].addEventListener('click', closeHelpAndReturn);
        }

        var urlParams = new URLSearchParams(window.location.search);
        var requestedTab = (urlParams.get('tab') || '').toLowerCase();
        var targetHash = window.location.hash;

        if (requestedTab === 'whatsapp' || targetHash === '#whatsapp') {
            var waTab = document.getElementById('whatsapp-tab');
            if (waTab) {
                waTab.click();
                toggleProviderFields('whatsapp');
            }
        } else if (requestedTab === 'sms' || targetHash === '#sms') {
            var smsTab = document.getElementById('sms-tab');
            if (smsTab) {
                smsTab.click();
            }
        } else if (requestedTab === 'ajuda' || targetHash === '#ajuda') {
            var helpTab = document.getElementById('ajuda-tab');
            if (helpTab) {
                helpTab.click();
            }
        }
    });
})();
</script>

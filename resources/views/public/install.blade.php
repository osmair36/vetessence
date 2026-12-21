@extends('layouts.public', ['title' => 'Instalar Aplicativo'])

@section('content')
<section class="ab-section" style="padding-top:40px;padding-bottom:64px;">
    <div class="ab-container" style="max-width:980px;">
        <div class="ab-pwa-hero" style="background:linear-gradient(135deg,#163026 0%,#264E3F 100%);color:#FAF8F4;border-radius:24px;padding:32px 26px;margin-bottom:28px;box-shadow:var(--ab-shadow-md);">
            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;justify-content:space-between;">
                <div style="max-width:600px;">
                    <span style="display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:9999px;background:rgba(250,248,244,0.14);font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#CFE0D5;">
                        Aplicativo Web (PWA)
                    </span>
                    <h1 class="font-display" style="margin:12px 0 8px;font-size:clamp(1.65rem,3.2vw,2.35rem);color:#FAF8F4;line-height:1.18;">
                        Instale o {{ $clinicName }} no seu celular ou computador
                    </h1>
                    <p style="margin:0;color:rgba(250,248,244,0.88);font-size:15px;line-height:1.6;">
                        Acesse o Portal do Tutor, a carteira de vacinação, exames liberados e a loja virtual direto da tela inicial, sem precisar baixar nada nas lojas de aplicativos.
                    </p>
                </div>
                <img src="{{ asset('img/pwa/icon-192.png') }}" alt="Ícone {{ $clinicName }}" width="76" height="76"
                     style="width:76px;height:76px;border-radius:18px;border:2px solid rgba(250,248,244,0.3);background:#FAF8F4;">
            </div>

            <div style="margin-top:22px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
                <button type="button" id="pwa-install-native-btn" hidden class="ab-btn"
                        style="background:#FAF8F4;color:#163026;min-height:48px;font-weight:700;">
                    Instalar Amigo Bicho agora
                </button>
                <a href="{{ route('portal.login') }}" class="ab-btn"
                   style="background:#9D4F30;color:#FFFFFF;min-height:48px;font-weight:700;">
                    Acessar Portal do Tutor
                </a>
                <a href="{{ route('public.store.index') }}" class="ab-btn"
                   style="background:rgba(250,248,244,0.14);border:1px solid rgba(250,248,244,0.34);color:#FAF8F4;min-height:48px;">
                    Explorar Loja Virtual
                </a>
            </div>

            <div id="pwa-install-status" hidden role="status"
                 style="margin-top:16px;padding:12px 16px;border-radius:12px;background:rgba(232,239,234,0.18);border:1px solid rgba(207,224,213,0.4);font-size:14px;font-weight:600;color:#FAF8F4;">
            </div>

            <div id="pwa-ios-callout" hidden role="note"
                 style="margin-top:16px;padding:12px 16px;border-radius:12px;background:rgba(251,243,226,0.16);border:1px solid rgba(239,224,188,0.4);font-size:14px;color:#FAF8F4;">
                <strong>Você está no Safari (iPhone/iPad):</strong> o iOS não oferece botão automático de instalação. Siga o passo a passo abaixo tocando em <strong>Compartilhar</strong> e depois em <strong>Adicionar à Tela de Início</strong>.
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;margin-bottom:28px;">
            <article class="ab-card" style="padding:24px;">
                <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#486B58;">Android</p>
                <h2 class="font-display" style="margin:0 0 12px;font-size:1.25rem;color:#163026;">Chrome ou Edge</h2>
                <ol style="margin:0;padding-left:18px;color:#414B45;font-size:14px;line-height:1.7;">
                    <li>Abra o site da clínica no <strong>Google Chrome</strong> ou <strong>Microsoft Edge</strong>.</li>
                    <li>Toque no botão <strong>Instalar</strong> exibido nesta página ou no menu <strong>&#8942;</strong> (canto superior direito).</li>
                    <li>Selecione <strong>Instalar aplicativo</strong> ou <strong>Adicionar à tela inicial</strong> e confirme.</li>
                </ol>
            </article>

            <article class="ab-card" style="padding:24px;">
                <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#486B58;">iPhone e iPad (iOS)</p>
                <h2 class="font-display" style="margin:0 0 12px;font-size:1.25rem;color:#163026;">Safari (Instalação Manual)</h2>
                <ol style="margin:0;padding-left:18px;color:#414B45;font-size:14px;line-height:1.7;">
                    <li>Abra o site usando o navegador <strong>Safari</strong>.</li>
                    <li>Toque no ícone <strong>Compartilhar</strong> (quadrado com seta para cima na barra inferior).</li>
                    <li>Role e toque em <strong>Adicionar à Tela de Início</strong> e depois em <strong>Adicionar</strong>.</li>
                </ol>
            </article>

            <article class="ab-card" style="padding:24px;">
                <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#486B58;">Computador</p>
                <h2 class="font-display" style="margin:0 0 12px;font-size:1.25rem;color:#163026;">Windows e macOS</h2>
                <ol style="margin:0;padding-left:18px;color:#414B45;font-size:14px;line-height:1.7;">
                    <li>No <strong>Chrome</strong> ou <strong>Edge</strong>, clique no ícone de instalação na barra de endereços ou use o botão acima quando disponível.</li>
                    <li>No <strong>Safari do macOS 17+</strong>, acesse <strong>Arquivo &rarr; Adicionar ao Dock</strong>.</li>
                </ol>
            </article>
        </div>

        <section class="ab-card" style="padding:24px 26px;background:#F2ECE1;border-color:#E4DCCE;" aria-labelledby="pwa-privacy-heading">
            <h2 id="pwa-privacy-heading" class="font-display" style="margin:0 0 8px;font-size:1.2rem;color:#163026;">
                Privacidade e Segurança no Aplicativo
            </h2>
            <p style="margin:0;color:#414B45;font-size:14px;line-height:1.65;">
                Para proteger seus dados pessoais e o histórico clínico dos seus pets, o aplicativo <strong>não armazena offline</strong> prontuários, exames, receitas, faturas, códigos OTP ou tokens de sessão. Ao sair da sua conta, os estados temporários são limpos automaticamente no navegador.
            </p>
        </section>
    </div>
</section>
@endsection

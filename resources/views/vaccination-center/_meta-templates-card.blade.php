<div class="card card-outline card-success mt-4" id="meta-templates-card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
        <div>
            <h3 class="card-title mb-0">
                <i class="fab fa-whatsapp text-success mr-1"></i>
                <strong>Modelos Oficiais na Meta (WhatsApp Cloud API)</strong>
            </h3>
            <div class="small text-muted mt-1">
                Para iniciar conversas automáticas fora da janela de 24h, a Meta exige templates previamente aprovados.
                Idioma ativo: <code>{{ $metaLanguage ?? 'pt_BR' }}</code>
                • Modo Templates:
                @if(!empty($metaTemplatesEnabled))
                    <span class="badge badge-success">Ativado (envia via type="template")</span>
                @else
                    <span class="badge badge-secondary">Desativado (texto livre)</span>
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap" style="gap: 6px;">
            <a href="{{ route('configuracoes.notificacoes.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-key mr-1"></i> Configurar WABA ID / Modo
            </a>
            <form action="{{ route('vaccination-center.meta-templates.sync') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-info btn-sm" {{ empty($metaHasCredentials) ? 'disabled' : '' }} title="Consultar status de aprovação na Meta">
                    <i class="fas fa-sync-alt mr-1"></i> Atualizar Status na Meta
                </button>
            </form>
            <form action="{{ route('vaccination-center.meta-templates.export') }}" method="POST" class="d-inline" onsubmit="return confirm('Enviar todos os modelos abaixo para criação/aprovação na sua conta WhatsApp Business da Meta?')">
                @csrf
                <button type="submit" class="btn btn-success btn-sm" {{ empty($metaHasCredentials) ? 'disabled' : '' }}>
                    <i class="fas fa-cloud-upload-alt mr-1"></i> Exportar Todos para a Meta
                </button>
            </form>
        </div>
    </div>

    <div class="card-body">
        @if(empty($metaHasCredentials))
            <div class="bg-warning-light border border-warning rounded p-3 small mb-3" style="background-color: #fff3cd; color: #856404;">
                <i class="fas fa-exclamation-triangle mr-1"></i>
                <strong>Exportação automática via API aguardando credenciais:</strong> informe o <strong>Access Token Permanente</strong> e o <strong>WABA ID</strong> em
                <a href="{{ route('configuracoes.notificacoes.index') }}" style="color: #533f03 !important; font-weight: 600; text-decoration: underline;">Configurações &gt; Notificações (aba WhatsApp)</a> para enviar e sincronizar os modelos com 1 clique.
                Enquanto isso, você já pode usar o botão <strong>Copiar formato Meta</strong> abaixo para colar manualmente no <em>WhatsApp Manager</em>.
            </div>
        @endif

        <form action="{{ route('vaccination-center.meta-templates.save') }}" method="POST" id="meta-templates-mapping-form">
            @csrf
            @method('PUT')
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover mb-2">
                    <thead class="thead-light">
                        <tr>
                            <th style="width: 24%;">Modelo no Amigo Bicho</th>
                            <th style="width: 26%;">Nome do Template na Meta</th>
                            <th style="width: 14%;">Categoria</th>
                            <th style="width: 16%;">Status na Meta</th>
                            <th style="width: 20%;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($metaTemplates as $slotKey => $tpl)
                            <tr>
                                <td>
                                    <strong>{{ $tpl['label'] }}</strong>
                                    <div class="small text-muted">
                                        {{ count($tpl['current_parameter_order']) }} variável(is):
                                        @foreach($tpl['current_parameter_order'] as $idx => $ph)
                                            <code>&#123;&#123;{{ $idx + 1 }}&#125;&#125;</code>={{ $ph }}@if(!$loop->last), @endif
                                        @endforeach
                                    </div>
                                    @if(!empty($tpl['warnings']))
                                        @foreach($tpl['warnings'] as $warn)
                                            <div class="small text-danger mt-1">
                                                <i class="fas fa-exclamation-circle mr-1"></i>{{ $warn }}
                                            </div>
                                        @endforeach
                                    @endif
                                </td>
                                <td>
                                    <input type="text"
                                           name="meta_templates[{{ $slotKey }}][meta_name]"
                                           class="form-control form-control-sm"
                                           value="{{ $tpl['meta_name'] }}"
                                           pattern="[a-z0-9_]+"
                                           title="Use apenas letras minúsculas, números e underline (_)"
                                           required>
                                </td>
                                <td>
                                    <select name="meta_templates[{{ $slotKey }}][category]" class="form-control form-control-sm">
                                        <option value="UTILITY" {{ $tpl['category'] === 'UTILITY' ? 'selected' : '' }}>UTILITY (Utilidade)</option>
                                        <option value="MARKETING" {{ $tpl['category'] === 'MARKETING' ? 'selected' : '' }}>MARKETING</option>
                                    </select>
                                </td>
                                <td>
                                    <span class="badge badge-{{ \App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService::statusBadge($tpl['status']) }}">
                                        {{ \App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService::statusLabel($tpl['status']) }}
                                    </span>
                                    @if(!empty($tpl['rejected_reason']))
                                        <div class="small text-danger mt-1">Motivo: {{ $tpl['rejected_reason'] }}</div>
                                    @endif
                                    @if(!empty($tpl['synced_at']))
                                        <div class="small text-muted">Atualizado: {{ \Carbon\Carbon::parse($tpl['synced_at'])->format('d/m H:i') }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap" style="gap: 4px;">
                                        <button type="button"
                                                class="btn btn-xs btn-outline-secondary"
                                                data-toggle="collapse"
                                                data-target="#meta-preview-{{ $slotKey }}">
                                            <i class="fas fa-eye mr-1"></i>Formato Meta
                                        </button>
                                        <button type="button"
                                                class="btn btn-xs btn-outline-primary meta-copy-btn"
                                                data-target="#meta-text-{{ $slotKey }}">
                                            <i class="fas fa-copy mr-1"></i>Copiar
                                        </button>
                                        @if(!empty($metaHasCredentials))
                                            <button type="button"
                                                    class="btn btn-xs btn-outline-success meta-export-single-btn"
                                                    data-slot="{{ $slotKey }}"
                                                    data-name="{{ $tpl['meta_name'] }}">
                                                <i class="fas fa-paper-plane mr-1"></i>Enviar
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            <tr class="collapse bg-light" id="meta-preview-{{ $slotKey }}">
                                <td colspan="5">
                                    <div class="row p-2">
                                        <div class="col-md-7">
                                            <label class="small font-weight-bold mb-1">Texto pronto para o campo "Corpo (Body)" na Meta (<code>{{ $tpl['language'] }}</code>):</label>
                                            <textarea id="meta-text-{{ $slotKey }}" rows="5" class="form-control form-control-sm" readonly>{{ $tpl['meta_body_preview'] }}</textarea>
                                        </div>
                                        <div class="col-md-5">
                                            <label class="small font-weight-bold mb-1">Exemplos obrigatórios (Meta):</label>
                                            <ul class="small mb-0 pl-3">
                                                @foreach($tpl['current_parameter_order'] as $idx => $ph)
                                                    <li>
                                                        <code>&#123;&#123;{{ $idx + 1 }}&#125;&#125;</code> ({{ $ph }}) →
                                                        <strong>{{ $tpl['example_values'][$idx] ?? '-' }}</strong>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-between align-items-center flex-wrap mt-2">
                <small class="text-muted">
                    <i class="fas fa-lightbulb text-warning mr-1"></i>
                    Se você alterou o texto dos modelos acima, salve primeiro em <strong>Salvar Configurações e Modelos</strong> antes de clicar em <strong>Exportar para a Meta</strong>.
                </small>
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-save mr-1"></i> Salvar Nomes e Categorias Meta
                </button>
            </div>
        </form>

        <form action="{{ route('vaccination-center.meta-templates.export') }}" method="POST" id="meta-export-single-form" class="d-none">
            @csrf
            <input type="hidden" name="slot" id="meta-export-single-slot" value="">
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    document.querySelectorAll('.meta-copy-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.querySelector(this.dataset.target);
            if (!target) return;
            var text = target.value;
            var originalHtml = this.innerHTML;
            var self = this;

            function markCopied() {
                self.innerHTML = '<i class="fas fa-check mr-1"></i>Copiado!';
                setTimeout(function () { self.innerHTML = originalHtml; }, 1800);
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(markCopied).catch(function () {
                    target.select();
                    document.execCommand('copy');
                    markCopied();
                });
            } else {
                target.select();
                document.execCommand('copy');
                markCopied();
            }
        });
    });

    document.querySelectorAll('.meta-export-single-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var slot = this.dataset.slot;
            var name = this.dataset.name;
            if (!confirm('Enviar o modelo "' + name + '" para aprovação na conta WhatsApp Business da Meta?')) {
                return;
            }
            var input = document.getElementById('meta-export-single-slot');
            var form = document.getElementById('meta-export-single-form');
            if (input && form) {
                input.value = slot;
                form.submit();
            }
        });
    });
})();
</script>
@endpush

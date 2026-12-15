<?php

namespace App\Services\Notification\WhatsApp;

use App\Models\Setting;
use App\Models\VaccinationReminder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaWhatsAppTemplateService
{
    public const GRAPH_VERSION = 'v21.0';
    public const REGISTRY_SETTING_KEY = 'whatsapp_meta.templates_registry';
    public const DEFAULT_LANGUAGE = 'pt_BR';

    /**
     * Catálogo padrão dos modelos do Amigo Bicho prontos para a Meta WhatsApp Cloud API.
     *
     * @return array<string, array{label:string, default_name:string, default_category:string, group:string, default_text:string}>
     */
    public function catalog(): array
    {
        return [
            'template_7_days' => [
                'label' => '1. Vacinação / Preventivo — 7 Dias Antes',
                'default_name' => 'amigo_bicho_vacina_7_dias',
                'default_category' => 'UTILITY',
                'group' => 'vaccination',
                'default_text' => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nEstamos passando para lembrar que a aplicação preventiva do seu pet {NOME_ANIMAL} está prevista para daqui a 7 dias.\n\n💉 Item: {NOME_VACINA}\n📅 Data prevista: {DATA_VACINACAO}\n\nÉ importante manter o acompanhamento preventivo do seu companheiro em dia. Entre em contato conosco para agendar a aplicação!\n\nSerá um prazer receber vocês! ❤️",
            ],
            'template_2_days' => [
                'label' => '2. Vacinação / Preventivo — 2 Dias Antes',
                'default_name' => 'amigo_bicho_vacina_2_dias',
                'default_category' => 'UTILITY',
                'group' => 'vaccination',
                'default_text' => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nFaltam apenas 2 dias para a aplicação preventiva do seu pet {NOME_ANIMAL}!\n\n💉 Item: {NOME_VACINA}\n📅 Data prevista: {DATA_VACINACAO}\n\nAinda não agendou? Entre em contato conosco para garantir o melhor horário e manter a proteção do seu companheiro em dia.\n\nAguardamos vocês! ❤️",
            ],
            'template_due_today' => [
                'label' => '3. Vacinação / Preventivo — No Dia Previsto',
                'default_name' => 'amigo_bicho_vacina_hoje',
                'default_category' => 'UTILITY',
                'group' => 'vaccination',
                'default_text' => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nHoje está prevista a aplicação preventiva do seu pet {NOME_ANIMAL}.\n\n💉 Item: {NOME_VACINA}\n📅 Data prevista: {DATA_VACINACAO}\n\nEstamos à disposição para agendar a aplicação e manter a saúde do seu companheiro em dia. Entre em contato conosco!",
            ],
            'template_overdue' => [
                'label' => '4. Vacinação / Preventivo — Em Atraso',
                'default_name' => 'amigo_bicho_vacina_atraso',
                'default_category' => 'UTILITY',
                'group' => 'vaccination',
                'default_text' => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nIdentificamos que a aplicação preventiva do seu pet {NOME_ANIMAL} consta como pendente em nosso sistema.\n\n💉 Item: {NOME_VACINA}\n📅 Data prevista: {DATA_VACINACAO}\n\nGostaríamos de lembrar que é importante manter o calendário preventivo atualizado. Entre em contato conosco para verificar a situação e agendar o atendimento.\n\nAguardamos vocês! ❤️",
            ],
            'template_birthday' => [
                'label' => '5. Felicitação de Aniversário (Pet)',
                'default_name' => 'amigo_bicho_aniversario_pet',
                'default_category' => 'MARKETING',
                'group' => 'birthday',
                'default_text' => "Parabéns, {NOME_ANIMAL}! 🎉🐾🎂\n\nOlá, {NOME_TUTOR}! Hoje é um dia muito especial: o aniversário do seu companheiro {NOME_ANIMAL} ({IDADE_ANIMAL})!\n\nToda a equipe da {CLINICA} deseja muita saúde, alegria, petiscos e muitos anos de vida ao lado da sua família.\n\nUm grande abraço com carinho! ❤️",
            ],
            'template_grooming' => [
                'label' => '6. Lembrete de Banho e Tosa',
                'default_name' => 'amigo_bicho_banho_tosa',
                'default_category' => 'UTILITY',
                'group' => 'grooming',
                'default_text' => "Olá, {NOME_TUTOR}! Tudo bem? 🐾🛁\n\nPassando para confirmar o agendamento de Banho e Tosa do seu pet {NOME_ANIMAL}.\n\n✂️ Serviço: {SERVICO_BANHO_TOSA}\n📅 Data: {DATA_AGENDAMENTO}\n⏰ Horário: {HORARIO_AGENDAMENTO}\n\nPor favor, confirme sua presença ou nos avise caso precise reagendar. Será um prazer cuidar do(a) {NOME_ANIMAL}! ❤️",
            ],
            'appointment_reminder' => [
                'label' => '7. Lembrete de Consulta (Agenda / Fila)',
                'default_name' => 'amigo_bicho_lembrete_consulta',
                'default_category' => 'UTILITY',
                'group' => 'appointment',
                'default_text' => "Olá, {NOME_TUTOR}! Tudo bem? 🐾\n\nLembramos que seu pet {NOME_ANIMAL} tem consulta agendada para o dia {DATA_AGENDAMENTO} às {HORARIO_AGENDAMENTO}.\n\nPor favor, confirme sua presença ou entre em contato caso precise reagendar. Aguardamos vocês!",
            ],
            'online_order_received' => [
                'label' => '8. Pedido Online — Recebido',
                'default_name' => 'amigo_bicho_pedido_recebido',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}! 🐾\n\nRecebemos seu pedido #{NUMERO_PEDIDO} no valor de {VALOR_PEDIDO}.\n\nAcompanhe ou conclua o pagamento pelo link: {LINK_PEDIDO_ONLINE}",
            ],
            'online_order_delivery_approved' => [
                'label' => '9. Pedido Online — Entrega Aprovada (PIX Liberado)',
                'default_name' => 'amigo_bicho_entrega_aprovada_pix',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}! ✅\n\nSeu endereço de entrega para o pedido #{NUMERO_PEDIDO} foi aprovado! Valor total: {VALOR_PEDIDO}.\n\nAcesse o link para pagar via PIX: {LINK_PEDIDO_ONLINE}",
            ],
            'online_order_pix_confirmed' => [
                'label' => '10. Pedido Online — PIX Confirmado',
                'default_name' => 'amigo_bicho_pix_confirmado',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}! 🎉\n\nPagamento PIX confirmado para o pedido #{NUMERO_PEDIDO} ({VALOR_PEDIDO}).\n\nAcompanhe o andamento: {LINK_PEDIDO_ONLINE}",
            ],
            'online_order_preparing' => [
                'label' => '11. Pedido Online — Em Preparação / Atendimento',
                'default_name' => 'amigo_bicho_pedido_preparacao',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}! 🐾\n\nSeu pedido #{NUMERO_PEDIDO} está em preparação/atendimento.\n\nAcompanhe: {LINK_PEDIDO_ONLINE}",
            ],
            'online_order_ready_for_pickup' => [
                'label' => '12. Pedido Online — Pronto para Retirada',
                'default_name' => 'amigo_bicho_pedido_pronto_retirada',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}! 📦\n\nSeu pedido #{NUMERO_PEDIDO} está pronto para retirada na unidade {CLINICA}.\n\nDetalhes: {LINK_PEDIDO_ONLINE}",
            ],
            'online_order_out_for_delivery' => [
                'label' => '13. Pedido Online — Saiu para Entrega',
                'default_name' => 'amigo_bicho_pedido_saiu_entrega',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}! 🛵\n\nSeu pedido #{NUMERO_PEDIDO} saiu para entrega!\n\nAcompanhe: {LINK_PEDIDO_ONLINE}",
            ],
            'online_order_completed' => [
                'label' => '14. Pedido Online — Concluído',
                'default_name' => 'amigo_bicho_pedido_concluido',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}! ❤️\n\nSeu pedido #{NUMERO_PEDIDO} na {CLINICA} foi concluído. Obrigado pela confiança!",
            ],
            'online_order_cancelled' => [
                'label' => '15. Pedido Online — Cancelado / Expirado',
                'default_name' => 'amigo_bicho_pedido_cancelado',
                'default_category' => 'UTILITY',
                'group' => 'online_orders',
                'default_text' => "Olá, {NOME_TUTOR}.\n\nO pedido #{NUMERO_PEDIDO} foi cancelado/expirado ({MOTIVO_PEDIDO}). Estamos à disposição na {CLINICA}.",
            ],
            'tutor_login_otp' => [
                'label' => '16. Portal do Tutor — Código de Acesso (OTP)',
                'default_name' => 'tutor_login_otp',
                'default_category' => 'AUTHENTICATION',
                'group' => 'portal_auth',
                'default_text' => "Seu código de acesso ao Portal {CLINICA} é {CODIGO_OTP}. Ele expira em 5 minutos. Por segurança, não compartilhe este código.",
            ],
        ];
    }

    public function getAccessToken(): string
    {
        return trim((string) notification_config('whatsapp_cloudapi_access_token', ''));
    }

    public function getPhoneNumberId(): string
    {
        return trim((string) notification_config('whatsapp_cloudapi_phone_number_id', ''));
    }

    public function getWabaId(): string
    {
        return trim((string) notification_config('whatsapp_cloudapi_waba_id', ''));
    }

    public function getLanguage(): string
    {
        $lang = trim((string) notification_config('whatsapp_cloudapi_template_language', self::DEFAULT_LANGUAGE));

        return $lang !== '' ? $lang : self::DEFAULT_LANGUAGE;
    }

    public function isTemplatesModeEnabled(): bool
    {
        return notification_config('whatsapp_provider', '') === 'cloudapi'
            && notification_config('whatsapp_cloudapi_use_templates', '0') === '1';
    }

    public function hasMetaManagementCredentials(): bool
    {
        return $this->getAccessToken() !== '' && $this->getWabaId() !== '';
    }

    /**
     * Retorna o registro completo mesclado com os defaults do catálogo.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getRegistry(?array $currentInternalTemplates = null): array
    {
        $raw = Setting::get(self::REGISTRY_SETTING_KEY, '');
        $stored = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($stored)) {
            $stored = [];
        }

        $language = $this->getLanguage();
        $result = [];

        foreach ($this->catalog() as $slotKey => $meta) {
            $item = is_array($stored[$slotKey] ?? null) ? $stored[$slotKey] : [];
            $internalText = $currentInternalTemplates[$slotKey]
                ?? Setting::get("vaccine_reminders.{$slotKey}", $meta['default_text']);
            $converted = $this->convertInternalTemplateToMeta((string) $internalText);

            $result[$slotKey] = [
                'slot_key' => $slotKey,
                'label' => $meta['label'],
                'group' => $meta['group'],
                'meta_name' => $this->sanitizeTemplateName((string) ($item['meta_name'] ?? $meta['default_name'])) ?: $meta['default_name'],
                'category' => in_array(($item['category'] ?? ''), ['UTILITY', 'MARKETING', 'AUTHENTICATION'], true)
                    ? $item['category']
                    : $meta['default_category'],
                'language' => (string) ($item['language'] ?? $language),
                'status' => strtoupper((string) ($item['status'] ?? 'NOT_EXPORTED')),
                'meta_template_id' => $item['meta_template_id'] ?? null,
                'rejected_reason' => $item['rejected_reason'] ?? null,
                'parameter_order' => !empty($item['parameter_order']) && is_array($item['parameter_order'])
                    ? array_values($item['parameter_order'])
                    : $converted['parameter_order'],
                'current_parameter_order' => $converted['parameter_order'],
                'meta_body_preview' => $converted['body_text'],
                'example_values' => $converted['example_values'],
                'warnings' => $converted['warnings'],
                'synced_at' => $item['synced_at'] ?? null,
                'exported_at' => $item['exported_at'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Salva nomes e categorias personalizados dos templates Meta no registro local.
     */
    public function saveRegistryConfig(array $input, ?array $currentInternalTemplates = null): array
    {
        $registry = $this->getRegistry($currentInternalTemplates);
        $toPersist = [];

        foreach ($registry as $slotKey => $entry) {
            $newName = $this->sanitizeTemplateName((string) ($input[$slotKey]['meta_name'] ?? $entry['meta_name']));
            $newCategory = strtoupper(trim((string) ($input[$slotKey]['category'] ?? $entry['category'])));
            if (!in_array($newCategory, ['UTILITY', 'MARKETING', 'AUTHENTICATION'], true)) {
                $newCategory = $entry['category'];
            }

            $nameChanged = $newName !== '' && $newName !== $entry['meta_name'];

            $toPersist[$slotKey] = [
                'meta_name' => $newName !== '' ? $newName : $entry['meta_name'],
                'category' => $newCategory,
                'language' => $this->getLanguage(),
                'status' => $nameChanged ? 'NOT_EXPORTED' : $entry['status'],
                'meta_template_id' => $nameChanged ? null : $entry['meta_template_id'],
                'rejected_reason' => $nameChanged ? null : $entry['rejected_reason'],
                'parameter_order' => $entry['current_parameter_order'],
                'synced_at' => $nameChanged ? null : $entry['synced_at'],
                'exported_at' => $nameChanged ? null : $entry['exported_at'],
            ];
        }

        Setting::set(self::REGISTRY_SETTING_KEY, json_encode($toPersist, JSON_UNESCAPED_UNICODE));

        return $this->getRegistry($currentInternalTemplates);
    }

    /**
     * Converte texto com placeholders internos ({NOME_TUTOR}, {NOME_ANIMAL}...) para o padrão oficial da Meta ({{1}}, {{2}}...).
     *
     * @return array{body_text:string, parameter_order:array<int, string>, example_values:array<int, string>, warnings:array<int, string>}
     */
    public function convertInternalTemplateToMeta(string $internalText, ?string $clinicName = null): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $internalText);
        $text = str_replace("\t", ' ', $text);
        $text = preg_replace('/[ ]{4,}/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        $text = trim($text);

        $parameterOrder = [];
        $exampleValues = [];
        $index = 0;

        $metaBody = preg_replace_callback('/\{([A-Z0-9_]+)\}/', function (array $matches) use (&$index, &$parameterOrder, &$exampleValues, $clinicName) {
            $index++;
            $placeholder = '{' . $matches[1] . '}';
            $parameterOrder[] = $placeholder;
            $exampleValues[] = $this->exampleValueForPlaceholder($placeholder, $clinicName);

            return '{{' . $index . '}}';
        }, $text) ?? $text;

        $warnings = [];
        if (mb_strlen($metaBody) > 1024) {
            $warnings[] = 'O texto excede o limite de 1.024 caracteres da Meta para o corpo (BODY) do template.';
        }
        if (preg_match('/^\{\{\d+\}\}/', $metaBody)) {
            $warnings[] = 'A Meta rejeita modelos que começam diretamente com uma variável ({{1}}). Adicione texto antes dela.';
        }
        if (preg_match('/\{\{\d+\}\}$/', $metaBody)) {
            $warnings[] = 'A Meta rejeita modelos que terminam diretamente com uma variável. Adicione texto ou pontuação após a última variável.';
        }

        return [
            'body_text' => $metaBody,
            'parameter_order' => $parameterOrder,
            'example_values' => $exampleValues,
            'warnings' => $warnings,
        ];
    }

    public function exampleValueForPlaceholder(string $placeholder, ?string $clinicName = null): string
    {
        $clinic = $clinicName
            ?: (function_exists('branding') ? (branding('clinic_name') ?: 'Clínica Veterinária Amigo Bicho') : 'Clínica Veterinária Amigo Bicho');

        return match ($placeholder) {
            '{NOME_TUTOR}' => 'Maria Silva',
            '{NOME_ANIMAL}' => 'Thor',
            '{NOME_VACINA}' => 'Vacina Polivalente V10',
            '{TIPO_REGISTRO}' => 'Vacina',
            '{ETAPA_DOSE}' => '2ª dose (2/3)',
            '{DATA_VACINACAO}' => '15/12/2026',
            '{LABORATORIO}' => 'Zoetis',
            '{DATA_APLICACAO}' => '15/11/2026',
            '{DATA_NASCIMENTO}' => '10/05/2023',
            '{IDADE_ANIMAL}' => '3 anos',
            '{DATA_AGENDAMENTO}' => '15/12/2026',
            '{HORARIO_AGENDAMENTO}' => '14:00',
            '{SERVICO_BANHO_TOSA}' => 'Banho e Tosa Completa',
            '{PACOTE_BANHO_TOSA}' => 'Pacote Mensal (Sessão 2/4)',
            '{PROFISSIONAL}' => 'Equipe de Estética',
            '{CLINICA}', '{NOME_CLINICA}' => $clinic,
            '{NUMERO_PEDIDO}' => 'WA-20261214-A1B2C3',
            '{VALOR_PEDIDO}' => 'R$ 149,90',
            '{LINK_PEDIDO_ONLINE}' => 'https://amigobicho.com.br/loja/pedido/exemplo',
            '{MOTIVO_PEDIDO}' => 'Prazo de pagamento PIX expirado',
            '{CODIGO_OTP}' => '123456',
            default => 'Informação',
        };
    }

    public function sanitizeTemplateName(string $name): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name;
        $clean = strtolower($ascii);
        $clean = preg_replace('/[^a-z0-9_]+/', '_', $clean) ?? '';
        $clean = trim(preg_replace('/_+/', '_', $clean) ?? '', '_');

        return substr($clean, 0, 512);
    }

    public function sanitizeParameterValue(?string $value): string
    {
        $clean = str_replace(["\r\n", "\r", "\n", "\t"], ' ', (string) ($value ?? ''));
        $clean = preg_replace('/[ ]{2,}/', ' ', $clean) ?? $clean;
        $clean = trim($clean);

        return $clean !== '' ? $clean : '-';
    }

    /**
     * Monta o array ordenado de parâmetros posicionais ({{1}}, {{2}}...) para o disparo de um slot na Meta.
     *
     * @param  array<string, string>  $replacements
     * @return array<int, string>
     */
    public function buildBodyParameters(string $slotKey, array $replacements, ?string $currentInternalTemplate = null): array
    {
        $registry = $this->getRegistry($currentInternalTemplate !== null ? [$slotKey => $currentInternalTemplate] : null);
        $entry = $registry[$slotKey] ?? null;

        $order = $entry['parameter_order'] ?? [];
        if (empty($order) && $currentInternalTemplate !== null) {
            $order = $this->convertInternalTemplateToMeta($currentInternalTemplate)['parameter_order'];
        }

        $params = [];
        foreach ($order as $placeholder) {
            $params[] = $this->sanitizeParameterValue($replacements[$placeholder] ?? '');
        }

        return $params;
    }

    public function slotKeyForReminderType(string $reminderType, ?string $category = null): string
    {
        if ($category === VaccinationReminder::CATEGORY_BIRTHDAY) {
            return 'template_birthday';
        }
        if ($category === VaccinationReminder::CATEGORY_GROOMING) {
            return 'template_grooming';
        }

        return match ($reminderType) {
            VaccinationReminder::TYPE_BEFORE_7_DAYS => 'template_7_days',
            VaccinationReminder::TYPE_BEFORE_2_DAYS => 'template_2_days',
            VaccinationReminder::TYPE_DUE_TODAY => 'template_due_today',
            VaccinationReminder::TYPE_OVERDUE => 'template_overdue',
            VaccinationReminder::TYPE_BIRTHDAY, VaccinationReminder::TYPE_BIRTHDAY_MANUAL => 'template_birthday',
            VaccinationReminder::TYPE_GROOMING_1_DAY, VaccinationReminder::TYPE_GROOMING_TODAY, VaccinationReminder::TYPE_GROOMING_MANUAL => 'template_grooming',
            default => 'template_due_today',
        };
    }

    /**
     * Exporta um único modelo do sistema para a conta WABA da Meta via Graph API.
     *
     * @return array{ok:bool, status:string, already_exists:bool, message:string, meta_id:?string}
     */
    public function exportSlotToMeta(string $slotKey, ?string $internalTemplateText = null): array
    {
        if (!$this->hasMetaManagementCredentials()) {
            return [
                'ok' => false,
                'status' => 'ERROR',
                'already_exists' => false,
                'message' => 'Configure o Access Token permanente e o WABA ID em Configurações > Notificações (aba WhatsApp) antes de exportar para a Meta.',
                'meta_id' => null,
            ];
        }

        $registry = $this->getRegistry($internalTemplateText !== null ? [$slotKey => $internalTemplateText] : null);
        if (!isset($registry[$slotKey])) {
            return [
                'ok' => false,
                'status' => 'ERROR',
                'already_exists' => false,
                'message' => "Modelo '{$slotKey}' não encontrado no catálogo.",
                'meta_id' => null,
            ];
        }

        $entry = $registry[$slotKey];

        if (($entry['category'] ?? '') === 'AUTHENTICATION') {
            $components = [
                [
                    'type' => 'BODY',
                    'add_security_recommendation' => true,
                ],
                [
                    'type' => 'FOOTER',
                    'code_expiration_minutes' => max(1, (int) config('portal.otp.ttl_minutes', 5)),
                ],
                [
                    'type' => 'BUTTONS',
                    'buttons' => [
                        [
                            'type' => 'OTP',
                            'otp_type' => 'COPY_CODE',
                            'text' => 'Copiar código',
                        ],
                    ],
                ],
            ];
        } else {
            $bodyComponent = [
                'type' => 'BODY',
                'text' => $entry['meta_body_preview'],
            ];

            if (!empty($entry['example_values'])) {
                $bodyComponent['example'] = [
                    'body_text' => [$entry['example_values']],
                ];
            }

            $components = [$bodyComponent];

            // Por padrão, todos os modelos de notificação ao tutor (vacinas, vermífugos, antiparasitários,
            // aniversário, banho & tosa e consultas) incluem botão URL em destaque para a Loja Online.
            $ctaService = app(\App\Services\OnlineOrders\OnlineStoreCtaService::class);
            $includeStoreButton = $ctaService->isEnabled()
                && in_array($entry['group'] ?? '', ['vaccination', 'birthday', 'grooming', 'appointment'], true);

            if ($includeStoreButton) {
                $baseUrl = $ctaService->metaTemplateButtonBaseUrl();
                $components[] = [
                    'type' => 'BUTTONS',
                    'buttons' => [
                        [
                            'type' => 'URL',
                            'text' => $ctaService->buttonText(),
                            'url' => $baseUrl . '{{1}}',
                            'example' => [$baseUrl . 'exemplo-token-tutor'],
                        ],
                    ],
                ];
            }
        }

        $payload = [
            'name' => $entry['meta_name'],
            'language' => $entry['language'] ?: $this->getLanguage(),
            'category' => $entry['category'],
            'components' => $components,
        ];

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/message_templates',
            self::GRAPH_VERSION,
            $this->getWabaId()
        );

        try {
            $response = Http::withToken($this->getAccessToken())
                ->acceptJson()
                ->timeout(20)
                ->post($url, $payload);

            if ($response->successful()) {
                $metaId = (string) ($response->json('id') ?? '');
                $metaStatus = strtoupper((string) ($response->json('status') ?? 'PENDING'));

                $this->persistSlotState($slotKey, [
                    'meta_name' => $entry['meta_name'],
                    'category' => $entry['category'],
                    'language' => $payload['language'],
                    'status' => $metaStatus,
                    'meta_template_id' => $metaId ?: null,
                    'rejected_reason' => null,
                    'parameter_order' => $entry['current_parameter_order'],
                    'exported_at' => now()->toIso8601String(),
                    'synced_at' => now()->toIso8601String(),
                ]);

                return [
                    'ok' => true,
                    'status' => $metaStatus,
                    'already_exists' => false,
                    'message' => "Modelo '{$entry['meta_name']}' enviado à Meta com sucesso (status: {$metaStatus}).",
                    'meta_id' => $metaId ?: null,
                ];
            }

            $errorJson = $response->json('error') ?? [];
            $errorMsg = (string) ($errorJson['error_user_msg'] ?? $errorJson['message'] ?? $response->body());
            $errorCode = $errorJson['code'] ?? $response->status();
            $subcode = (int) ($errorJson['error_subcode'] ?? 0);

            // Subcode 2388024 = Template já existe na conta WABA nesse idioma
            $alreadyExists = $subcode === 2388024
                || str_contains(mb_strtolower($errorMsg), 'already exists')
                || str_contains(mb_strtolower($errorMsg), 'já existe');

            if ($alreadyExists) {
                $this->persistSlotState($slotKey, [
                    'meta_name' => $entry['meta_name'],
                    'category' => $entry['category'],
                    'language' => $payload['language'],
                    'parameter_order' => $entry['current_parameter_order'],
                    'synced_at' => now()->toIso8601String(),
                ]);
                $this->syncStatusesFromMeta();

                return [
                    'ok' => true,
                    'status' => $this->getRegistry()[$slotKey]['status'] ?? 'PENDING',
                    'already_exists' => true,
                    'message' => "Modelo '{$entry['meta_name']}' já existe na Meta; status sincronizado.",
                    'meta_id' => $this->getRegistry()[$slotKey]['meta_template_id'] ?? null,
                ];
            }

            Log::warning('Meta WhatsApp template export failed', [
                'slot' => $slotKey,
                'name' => $entry['meta_name'],
                'http_status' => $response->status(),
                'body' => $response->body(),
            ]);

            return [
                'ok' => false,
                'status' => 'ERROR',
                'already_exists' => false,
                'message' => "Meta recusou '{$entry['meta_name']}' (cód. {$errorCode}): {$errorMsg}",
                'meta_id' => null,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp template export exception', [
                'slot' => $slotKey,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'status' => 'ERROR',
                'already_exists' => false,
                'message' => 'Erro de conexão com a API da Meta: ' . $e->getMessage(),
                'meta_id' => null,
            ];
        }
    }

    /**
     * Exporta todos os modelos cadastrados do catálogo para a conta WABA da Meta.
     *
     * @param  array<string, string>|null  $templatesBySlot
     * @return array{ok:bool, created:int, existing:int, failed:int, results:array<string, array<string, mixed>>}
     */
    public function exportAllToMeta(?array $templatesBySlot = null): array
    {
        $created = 0;
        $existing = 0;
        $failed = 0;
        $results = [];

        foreach (array_keys($this->catalog()) as $slotKey) {
            $res = $this->exportSlotToMeta($slotKey, $templatesBySlot[$slotKey] ?? null);
            $results[$slotKey] = $res;

            if ($res['ok'] && $res['already_exists']) {
                $existing++;
            } elseif ($res['ok']) {
                $created++;
            } else {
                $failed++;
            }
        }

        return [
            'ok' => $failed === 0,
            'created' => $created,
            'existing' => $existing,
            'failed' => $failed,
            'results' => $results,
        ];
    }

    /**
     * Consulta a lista de templates na Meta (GET /{WABA_ID}/message_templates) e atualiza os status locais.
     *
     * @return array{ok:bool, synced:int, total_remote:int, message:string}
     */
    public function syncStatusesFromMeta(): array
    {
        if (!$this->hasMetaManagementCredentials()) {
            return [
                'ok' => false,
                'synced' => 0,
                'total_remote' => 0,
                'message' => 'Configure o Access Token permanente e o WABA ID em Configurações > Notificações (aba WhatsApp).',
            ];
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/message_templates?fields=id,name,language,status,category,rejected_reason&limit=100',
            self::GRAPH_VERSION,
            $this->getWabaId()
        );

        try {
            $response = Http::withToken($this->getAccessToken())
                ->acceptJson()
                ->timeout(20)
                ->get($url);

            if (!$response->successful()) {
                $errorMsg = (string) ($response->json('error.message') ?? $response->body());

                return [
                    'ok' => false,
                    'synced' => 0,
                    'total_remote' => 0,
                    'message' => "Falha ao consultar templates na Meta (HTTP {$response->status()}): {$errorMsg}",
                ];
            }

            $remoteList = $response->json('data') ?? [];
            if (!is_array($remoteList)) {
                $remoteList = [];
            }

            $byNameAndLang = [];
            $byNameOnly = [];
            foreach ($remoteList as $tpl) {
                if (!is_array($tpl) || empty($tpl['name'])) {
                    continue;
                }
                $name = (string) $tpl['name'];
                $lang = (string) ($tpl['language'] ?? '');
                $byNameAndLang["{$name}|{$lang}"] = $tpl;
                $byNameOnly[$name] = $tpl;
            }

            $registry = $this->getRegistry();
            $synced = 0;

            foreach ($registry as $slotKey => $entry) {
                $key = "{$entry['meta_name']}|{$entry['language']}";
                $remote = $byNameAndLang[$key] ?? $byNameOnly[$entry['meta_name']] ?? null;

                if ($remote) {
                    $this->persistSlotState($slotKey, [
                        'meta_name' => $entry['meta_name'],
                        'category' => strtoupper((string) ($remote['category'] ?? $entry['category'])),
                        'language' => (string) ($remote['language'] ?? $entry['language']),
                        'status' => strtoupper((string) ($remote['status'] ?? 'PENDING')),
                        'meta_template_id' => $remote['id'] ?? $entry['meta_template_id'],
                        'rejected_reason' => ($remote['rejected_reason'] ?? null) !== 'NONE' ? ($remote['rejected_reason'] ?? null) : null,
                        'parameter_order' => $entry['parameter_order'],
                        'synced_at' => now()->toIso8601String(),
                    ]);
                    $synced++;
                }
            }

            return [
                'ok' => true,
                'synced' => $synced,
                'total_remote' => count($remoteList),
                'message' => "Sincronização concluída: {$synced} modelo(s) localizado(s) e atualizado(s) de " . count($remoteList) . ' modelo(s) na Meta.',
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp template sync exception', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'synced' => 0,
                'total_remote' => 0,
                'message' => 'Erro de conexão ao sincronizar com a Meta: ' . $e->getMessage(),
            ];
        }
    }

    public static function statusLabel(string $status): string
    {
        return match (strtoupper($status)) {
            'APPROVED' => 'Aprovado na Meta',
            'PENDING', 'IN_APPEAL' => 'Em análise na Meta',
            'REJECTED' => 'Rejeitado pela Meta',
            'PAUSED', 'DISABLED' => 'Pausado na Meta',
            default => 'Não enviado',
        };
    }

    public static function statusBadge(string $status): string
    {
        return match (strtoupper($status)) {
            'APPROVED' => 'success',
            'PENDING', 'IN_APPEAL' => 'warning',
            'REJECTED' => 'danger',
            'PAUSED', 'DISABLED' => 'dark',
            default => 'secondary',
        };
    }

    protected function persistSlotState(string $slotKey, array $fields): void
    {
        $raw = Setting::get(self::REGISTRY_SETTING_KEY, '');
        $stored = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($stored)) {
            $stored = [];
        }

        $stored[$slotKey] = array_merge($stored[$slotKey] ?? [], $fields);
        Setting::set(self::REGISTRY_SETTING_KEY, json_encode($stored, JSON_UNESCAPED_UNICODE));
    }
}

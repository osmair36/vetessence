<?php

namespace App\Services\Notification\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Cliente HTTP loopback do servico MyZap exclusivo desta instalacao. */
class MyZapClient
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp', 'gif',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
        'mp3', 'ogg', 'wav', 'm4a', 'mp4',
    ];

    public function status(): array
    {
        $data = $this->http(3)->get('/session/status')->throw()->json();

        return is_array($data) ? $data : ['status' => 'offline', 'connected' => false];
    }

    public function safeStatus(): array
    {
        try {
            $data = $this->status();
            $connected = (bool) ($data['connected'] ?? false);
            $rawStatus = (string) ($data['status'] ?? ($connected ? 'connected' : 'disconnected'));
            if (! in_array($rawStatus, ['offline', 'starting', 'qrcode', 'connected', 'disconnected', 'error'], true)) {
                $rawStatus = $connected ? 'connected' : 'disconnected';
            }

            return [
                'status' => $rawStatus,
                'connected' => $connected,
                'qrCode' => $rawStatus === 'qrcode' && is_string($data['qrCode'] ?? null) ? $data['qrCode'] : null,
                'paired' => (bool) ($data['paired'] ?? false),
                'phone' => $connected && is_string($data['phone'] ?? null) ? $data['phone'] : null,
                'pushname' => $connected && is_string($data['pushname'] ?? null) ? $data['pushname'] : null,
                'browser' => (bool) ($data['browser'] ?? false),
                'bundledBrowser' => (bool) ($data['bundledBrowser'] ?? false),
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'offline',
                'connected' => false,
                'qrCode' => null,
                'paired' => $this->vinculado(),
                'phone' => null,
                'pushname' => null,
                'browser' => false,
                'bundledBrowser' => false,
            ];
        }
    }

    public function conectar(): array
    {
        $data = $this->http(10)->post('/session/connect')->throw()->json();

        return is_array($data) ? $data : ['status' => 'starting', 'connected' => false];
    }

    public function desconectar(): void
    {
        $this->http(20)->post('/session/logout')->throw();
    }

    /**
     * Quando o provedor efetivo for MyZap (explicito ou default) e a sessao nao estiver conectada,
     * filas e lembretes agendados devem permanecer pendentes (nunca marcados como enviados ou falha definitiva).
     */
    public static function aguardandoConexao(): bool
    {
        $configured = trim((string) notification_config('whatsapp_provider', ''));
        $effective = $configured === '' ? 'myzap' : $configured;
        if ($effective !== 'myzap') {
            return false;
        }

        try {
            return ! (bool) (app(self::class)->status()['connected'] ?? false);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** Indica se o WhatsApp ja foi vinculado nesta instalacao, sem chamar HTTP. */
    public function vinculado(): bool
    {
        $sessao = $this->env()['SESSION_NAME'] ?? 'AmigoBicho';

        return is_file($this->pasta().DIRECTORY_SEPARATOR.'tokens'.DIRECTORY_SEPARATOR.$sessao.'.paired');
    }

    public function enviarTexto(string $numero, string $texto): array
    {
        return $this->enviar('/sendText', [
            'number' => $numero,
            'text' => $texto,
        ]);
    }

    /**
     * Copia o anexo local para pasta de staging controlada (myzap/staging), envia e remove apos concluir.
     * Bloqueia URLs remotas arbitrarias (SSRF) e caminhos fora de storage/public da aplicacao.
     */
    public function enviarArquivo(string $numero, string $arquivo, string $legenda = ''): array
    {
        $sourcePath = $this->resolveSafeLocalMediaPath($arquivo);
        $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new RuntimeException("MyZap: tipo de anexo não permitido (.{$ext}).");
        }

        $maxBytes = max(1, (int) config('myzap.max_media_mb', 16)) * 1024 * 1024;
        $size = @filesize($sourcePath);
        if ($size === false || $size <= 0 || $size > $maxBytes) {
            throw new RuntimeException('MyZap: tamanho do anexo inválido ou acima do limite permitido.');
        }

        $stagingDir = $this->pasta().DIRECTORY_SEPARATOR.'staging';
        if (! is_dir($stagingDir) && ! @mkdir($stagingDir, 0755, true) && ! is_dir($stagingDir)) {
            throw new RuntimeException('MyZap: não foi possível criar a pasta temporária de anexos.');
        }

        $originalName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($sourcePath)) ?: ('anexo.'.$ext);
        $stagedPath = $stagingDir.DIRECTORY_SEPARATOR.Str::uuid().'_'.$originalName;

        if (! @copy($sourcePath, $stagedPath)) {
            throw new RuntimeException('MyZap: falha ao copiar anexo para o staging local.');
        }

        $route = in_array($ext, self::IMAGE_EXTENSIONS, true) ? '/sendImage' : '/sendFile';

        try {
            return $this->enviar($route, [
                'number' => $numero,
                'path' => $stagedPath,
                'filename' => $originalName,
                'caption' => $legenda,
            ]);
        } finally {
            @unlink($stagedPath);
        }
    }

    private function resolveSafeLocalMediaPath(string $input): string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            throw new RuntimeException('MyZap: caminho do anexo não informado.');
        }

        // Bloqueia URLs remotas (SSRF), exceto URLs locais de /storage/ do proprio APP_URL
        if (preg_match('/^(https?|ftp|file):\/\//i', $trimmed)) {
            $appUrl = rtrim((string) config('app.url', ''), '/');
            $inputHost = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));
            $urlPath = (string) parse_url($trimmed, PHP_URL_PATH);

            $isLocalApp = ($appHost !== '' && $inputHost === $appHost)
                || in_array($inputHost, ['127.0.0.1', 'localhost'], true);

            if ($isLocalApp && str_starts_with($urlPath, '/storage/')) {
                $relative = ltrim(substr($urlPath, strlen('/storage/')), '/');
                $trimmed = storage_path('app/public/'.str_replace('/', DIRECTORY_SEPARATOR, $relative));
            } else {
                throw new RuntimeException('MyZap: URLs externas de mídia são bloqueadas por segurança (SSRF).');
            }
        }

        $real = realpath($trimmed);
        if ($real === false || ! is_file($real)) {
            throw new RuntimeException('MyZap: arquivo de mídia local não encontrado.');
        }

        $allowedRoots = array_filter([
            realpath(storage_path('app')),
            realpath(public_path('storage')),
            realpath(public_path('img')),
            realpath($this->pasta().DIRECTORY_SEPARATOR.'staging'),
            realpath(sys_get_temp_dir()),
        ]);

        $normalizedReal = strtolower(str_replace('\\', '/', $real));
        foreach ($allowedRoots as $root) {
            $normalizedRoot = rtrim(strtolower(str_replace('\\', '/', $root)), '/').'/';
            if (str_starts_with($normalizedReal, $normalizedRoot)) {
                return $real;
            }
        }

        throw new RuntimeException('MyZap: acesso negado a arquivo fora dos diretórios permitidos da aplicação.');
    }

    private function enviar(string $rota, array $dados): array
    {
        $env = $this->env();
        if (empty($env['TOKEN']) || empty($env['SESSION_KEY'])) {
            throw new RuntimeException('O serviço MyZap ainda não foi iniciado neste computador.');
        }

        $dados['session'] = $env['SESSION_NAME'] ?? 'AmigoBicho';

        // Sem repeticao automatica: timeout apos envio pode duplicar mensagem.
        try {
            $resposta = $this->http((int) config('myzap.timeout', 30))->post($rota, $dados);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Sem resposta do serviço MyZap. Verifique se ele está em execução.', 0, $e);
        }

        if ($resposta->failed()) {
            $motivo = $resposta->json('message') ?? $resposta->json('error') ?? $resposta->json('reason') ?? 'falha no envio';

            throw new RuntimeException("MyZap {$resposta->status()}: ".(is_string($motivo) ? $motivo : 'falha no envio'));
        }

        return $resposta->json() ?? [];
    }

    private function http(int $timeout): PendingRequest
    {
        $env = $this->env();

        return Http::baseUrl('http://127.0.0.1:'.($env['PORT'] ?? 3333))
            ->withHeaders([
                'apitoken' => $env['TOKEN'] ?? '',
                'sessionkey' => $env['SESSION_KEY'] ?? '',
            ])
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout($timeout);
    }

    private function pasta(): string
    {
        return rtrim((string) config('myzap.path'), '/\\');
    }

    private function env(): array
    {
        $arquivo = $this->pasta().DIRECTORY_SEPARATOR.'.env';
        if (! is_file($arquivo)) {
            return [];
        }

        $valores = [];
        foreach (file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
            if (str_contains($linha, '=') && ! str_starts_with(trim($linha), '#')) {
                [$chave, $valor] = explode('=', $linha, 2);
                $valores[trim($chave)] = trim($valor, " \t\r\"'");
            }
        }

        return $valores;
    }
}

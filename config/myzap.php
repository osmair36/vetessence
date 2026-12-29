<?php

return [
    // Pasta exclusiva do servico local MyZap desta instalacao.
    'path' => env('MYZAP_PATH', base_path('myzap')),
    'timeout' => (int) env('MYZAP_TIMEOUT', 30),
    // Segundos entre mensagens nos envios automaticos/em lote (throttling).
    'intervalo' => (int) env('MYZAP_INTERVALO', 5),
    // Limite maximo de anexo (MB) enviado via staging local.
    'max_media_mb' => (int) env('MYZAP_MAX_MEDIA_MB', 16),
];

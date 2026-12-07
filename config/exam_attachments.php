<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Armazenamento Privado de Resultados de Exames (PDF)
    |--------------------------------------------------------------------------
    */
    'disk' => env('EXAM_PDF_DISK', 'private_exams'),

    // Tamanho máximo por arquivo PDF (em MB) — configurável via .env sem valores fixos no código
    'max_size_mb' => (int) env('EXAM_PDF_MAX_SIZE_MB', 20),

    // Quantidade máxima de PDFs por envio simultâneo
    'max_files_per_upload' => (int) env('EXAM_PDF_MAX_FILES', 5),

    // MIME types aceitos (validados por extensão, finfo e assinatura binária %PDF-)
    'allowed_mimes' => ['application/pdf'],

    // Exige validação de assinatura binária do cabeçalho/estrutura PDF e bloqueio de executáveis disfarçados
    'validate_pdf_signature' => true,

    // Comando opcional de scanner antivírus local (ex.: "clamscan --no-summary {file}") — null desativado
    'antivirus_command' => env('EXAM_PDF_AV_COMMAND', null),

    // Categorias de exames
    'categories' => [
        'laboratory' => 'Laboratorial',
        'imaging' => 'Imagem',
        'pathology' => 'Patologia / Citologia',
        'cardiology' => 'Cardiologia',
        'other' => 'Outro',
    ],

    // Sugestões não restritivas para facilitar o preenchimento (qualquer nome livre é aceito)
    'common_suggestions' => [
        'Hemograma Completo',
        'Bioquímica Sanguínea',
        'Creatinina',
        'Ureia',
        'ALT / TGP',
        'AST / TGO',
        'Perfil Renal (Ureia e Creatinina)',
        'Perfil Hepático (ALT, FA, GGT)',
        'Ultrassonografia Abdominal',
        'Radiografia (Raio-X)',
        'Ecocardiograma',
        'Eletrocardiograma (ECG)',
        'Exame de Urina (Urinálise / EAS)',
        'Exame de Fezes (Coproparasitológico)',
        'Citologia Aspirativa (PAAF)',
        'Histopatológico (Biópsia)',
        'Teste Rápido FIV / FeLV',
        'Sorologia 4Dx',
        'Sorologia Leishmaniose',
        'Perfil Tireoidiano (T4 Livre / TSH)',
        'Cultura e Antibiograma',
    ],
];

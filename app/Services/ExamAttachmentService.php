<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ImagingExam;
use App\Models\LaboratoryOrder;
use App\Models\Pet;
use App\Models\PetExamAttachment;
use App\Models\PetExamResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExamAttachmentService
{
    public function diskName(): string
    {
        return (string) config('exam_attachments.disk', 'private_exams');
    }

    public function maxSizeMb(): int
    {
        return max(1, (int) config('exam_attachments.max_size_mb', 20));
    }

    public function maxSizeBytes(): int
    {
        return $this->maxSizeMb() * 1024 * 1024;
    }

    public function maxFilesPerUpload(): int
    {
        return max(1, (int) config('exam_attachments.max_files_per_upload', 5));
    }

    /**
     * Valida rigorosamente um arquivo PDF enviado (extensão, tamanho, MIME real via finfo,
     * assinatura binária %PDF-, estrutura básica e bloqueio de executáveis/scripts disfarçados).
     *
     * @throws ValidationException
     */
    public function validatePdfFile(UploadedFile $file, string $fieldKey = 'files'): void
    {
        if (!$file->isValid()) {
            throw ValidationException::withMessages([
                $fieldKey => 'Falha ao receber o arquivo enviado (upload incompleto ou interrompido). Tente novamente.',
            ]);
        }

        $size = (int) $file->getSize();
        if ($size <= 0) {
            throw ValidationException::withMessages([
                $fieldKey => 'O arquivo enviado está vazio ou corrompido.',
            ]);
        }

        if ($size > $this->maxSizeBytes()) {
            throw ValidationException::withMessages([
                $fieldKey => "O arquivo \"{$file->getClientOriginalName()}\" excede o tamanho máximo permitido de {$this->maxSizeMb()} MB.",
            ]);
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext !== 'pdf') {
            throw ValidationException::withMessages([
                $fieldKey => "O arquivo \"{$file->getClientOriginalName()}\" deve estar no formato PDF (.pdf).",
            ]);
        }

        $realPath = $file->getRealPath();
        if (!$realPath || !is_file($realPath) || !is_readable($realPath)) {
            throw ValidationException::withMessages([
                $fieldKey => 'Não foi possível ler o arquivo enviado para validação de segurança.',
            ]);
        }

        // 1. Verificação do MIME real via finfo (não confia no header enviado pelo navegador)
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = (string) @finfo_file($finfo, $realPath);
                @finfo_close($finfo);
                $allowedMimes = (array) config('exam_attachments.allowed_mimes', ['application/pdf']);
                if ($detectedMime !== '' && !in_array($detectedMime, $allowedMimes, true)) {
                    throw ValidationException::withMessages([
                        $fieldKey => "O arquivo \"{$file->getClientOriginalName()}\" não é um PDF válido (tipo real detectado: {$detectedMime}).",
                    ]);
                }
            }
        }

        // 2. Validação de assinatura binária PDF e bloqueio de executáveis/scripts disfarçados
        if (config('exam_attachments.validate_pdf_signature', true)) {
            $fh = @fopen($realPath, 'rb');
            if (!$fh) {
                throw ValidationException::withMessages([
                    $fieldKey => 'Não foi possível inspecionar a assinatura do arquivo PDF.',
                ]);
            }

            $head = (string) fread($fh, 64);
            $tailSize = min($size, 2048);
            fseek($fh, max(0, $size - $tailSize));
            $tail = (string) fread($fh, $tailSize);
            fclose($fh);

            $headTrimmed = ltrim($head, "\xEF\xBB\xBF\r\n\t ");

            // Bloqueia explicitamente executáveis Windows (MZ), ELF Linux, scripts PHP/HTML/Shell e arquivos ZIP/Office renomeados
            $forbiddenPrefixes = [
                'MZ',
                "\x7fELF",
                '<?php',
                '<?=',
                '<!DOCTYPE',
                '<html',
                '<script',
                "PK\x03\x04",
                '#!/',
            ];
            foreach ($forbiddenPrefixes as $bad) {
                if (stripos($headTrimmed, $bad) === 0) {
                    throw ValidationException::withMessages([
                        $fieldKey => "Arquivo rejeitado por segurança: \"{$file->getClientOriginalName()}\" parece ser um executável ou formato incompatível disfarçado de PDF.",
                    ]);
                }
            }

            if (!preg_match('/^%PDF-[12]\.\d/i', $headTrimmed)) {
                throw ValidationException::withMessages([
                    $fieldKey => "O arquivo \"{$file->getClientOriginalName()}\" não possui assinatura PDF válida ou está corrompido.",
                ]);
            }

            // Confirma presença de terminador ou estrutura básica de PDF
            $hasPdfStructure = str_contains($tail, '%%EOF')
                || str_contains($tail, 'startxref')
                || str_contains($tail, 'endobj')
                || str_contains($head, 'obj');

            if (!$hasPdfStructure) {
                throw ValidationException::withMessages([
                    $fieldKey => "O arquivo \"{$file->getClientOriginalName()}\" parece estar incompleto ou corrompido (estrutura PDF inválida).",
                ]);
            }
        }

        // 3. Scanner antivírus opcional local (somente se configurado explicitamente no ambiente)
        $avCmd = config('exam_attachments.antivirus_command');
        if (is_string($avCmd) && trim($avCmd) !== '') {
            $escaped = escapeshellarg($realPath);
            $command = str_replace('{file}', $escaped, $avCmd);
            @exec($command, $out, $exitCode);
            if ($exitCode !== 0) {
                throw ValidationException::withMessages([
                    $fieldKey => "O arquivo \"{$file->getClientOriginalName()}\" foi bloqueado pela verificação antivírus.",
                ]);
            }
        }
    }

    /**
     * Sanitiza o nome original preservando acentos/espaços legíveis para exibição e removendo caracteres perigosos.
     */
    public function sanitizeOriginalName(string $rawName): string
    {
        $name = basename(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $rawName));
        $name = preg_replace('/[\x00-\x1F\x7F]+/', '', $name) ?? '';
        $name = preg_replace('/\s+/', ' ', trim($name)) ?? '';
        $name = str_replace(['..', '"', "'", '<', '>', '|', ':', '*', '?'], '', $name);

        if ($name === '' || $name === '.pdf') {
            $name = 'resultado-exame.pdf';
        }
        if (!str_ends_with(strtolower($name), '.pdf')) {
            $name .= '.pdf';
        }

        return Str::limit($name, 240, '') ?: 'resultado-exame.pdf';
    }

    /**
     * Localiza ou cria o registro unificado PetExamResult vinculado a um exame já existente (Cenário A),
     * evitando qualquer duplicação de exames.
     */
    public function findOrCreateResultForExistingExam(
        Pet $pet,
        string $examableTypeKey,
        int $examableId,
        array $overrides = [],
        ?int $userId = null
    ): PetExamResult {
        $modelClass = match ($examableTypeKey) {
            'laboratory_order', LaboratoryOrder::class => LaboratoryOrder::class,
            'imaging_exam', ImagingExam::class => ImagingExam::class,
            'exam', Exam::class => Exam::class,
            default => throw ValidationException::withMessages([
                'linked_exam_type' => 'Tipo de exame vinculado inválido.',
            ]),
        };

        $linked = $modelClass::where('id', $examableId)->where('pet_id', $pet->id)->first();
        if (!$linked) {
            throw ValidationException::withMessages([
                'linked_exam_id' => 'O exame selecionado não foi encontrado ou não pertence a este animal.',
            ]);
        }

        $existing = PetExamResult::where('pet_id', $pet->id)
            ->where('examable_type', $modelClass)
            ->where('examable_id', $linked->id)
            ->first();

        if ($existing) {
            $updates = [];
            if (!empty($overrides['laboratory_name']) && empty($existing->laboratory_name)) {
                $updates['laboratory_name'] = trim((string) $overrides['laboratory_name']);
            }
            if (!empty($overrides['result_date'])) {
                $updates['result_date'] = $overrides['result_date'];
            }
            if (!empty($overrides['notes'])) {
                $updates['notes'] = $existing->notes
                    ? trim($existing->notes . "\n" . $overrides['notes'])
                    : trim((string) $overrides['notes']);
            }
            if (!empty($updates)) {
                $updates['updated_by'] = $userId ?? auth()->id();
                $existing->update($updates);
            }

            // Atualiza result_date no exame original se ainda vazio (sem sobrescrever dados anteriores)
            if ($linked instanceof LaboratoryOrder && !empty($overrides['result_date']) && !$linked->result_date) {
                $linked->update(['result_date' => $overrides['result_date']]);
            } elseif ($linked instanceof Exam && !empty($overrides['result_date']) && !$linked->result_date) {
                $linked->update(['result_date' => $overrides['result_date']]);
            }

            return $existing;
        }

        // Extrai metadados padrão do exame existente
        $defaults = $this->extractMetadataFromLinkedExam($linked);

        $result = PetExamResult::create([
            'pet_id' => $pet->id,
            'examable_type' => $modelClass,
            'examable_id' => $linked->id,
            'origin' => PetExamResult::ORIGIN_INTERNAL,
            'exam_name' => trim((string) ($overrides['exam_name'] ?? '')) ?: $defaults['exam_name'],
            'category' => ($overrides['category'] ?? null) ?: $defaults['category'],
            'exam_date' => ($overrides['exam_date'] ?? null) ?: $defaults['exam_date'],
            'result_date' => ($overrides['result_date'] ?? null) ?: $defaults['result_date'],
            'laboratory_name' => trim((string) ($overrides['laboratory_name'] ?? '')) ?: $defaults['laboratory_name'],
            'requesting_vet_id' => ($overrides['requesting_vet_id'] ?? null) ?: $defaults['requesting_vet_id'],
            'notes' => ($overrides['notes'] ?? null) ?: null,
            'shared_with_tutor' => false,
            'created_by' => $userId ?? auth()->id(),
            'updated_by' => $userId ?? auth()->id(),
            'branch_id' => $linked->branch_id ?? $pet->created_at_branch_id,
        ]);

        if ($linked instanceof LaboratoryOrder && $result->result_date && !$linked->result_date) {
            $linked->update(['result_date' => $result->result_date]);
        } elseif ($linked instanceof Exam && $result->result_date && !$linked->result_date) {
            $linked->update(['result_date' => $result->result_date]);
        }

        $this->safeAuditLog($result, 'exam_result_created', [], [
            'pet_id' => $pet->id,
            'origin' => $result->origin,
            'examable_type' => $modelClass,
            'examable_id' => $linked->id,
            'exam_name' => $result->exam_name,
            'category' => $result->category,
        ]);

        return $result;
    }

    /**
     * Anexa 1 ou mais arquivos PDF validados a um PetExamResult no disco privado.
     *
     * @param array<int, UploadedFile> $files
     * @return array{attachments: Collection<int, PetExamAttachment>, skipped_duplicates: int}
     */
    public function attachFiles(
        PetExamResult $result,
        array $files,
        ?string $description = null,
        ?int $userId = null
    ): array {
        $validFiles = array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile));
        if (empty($validFiles)) {
            throw ValidationException::withMessages([
                'files' => 'Selecione ao menos um arquivo PDF para anexar.',
            ]);
        }

        if (count($validFiles) > $this->maxFilesPerUpload()) {
            throw ValidationException::withMessages([
                'files' => "Você pode enviar no máximo {$this->maxFilesPerUpload()} arquivos PDF por vez.",
            ]);
        }

        foreach ($validFiles as $file) {
            $this->validatePdfFile($file, 'files');
        }

        $diskName = $this->diskName();
        $disk = Storage::disk($diskName);
        $created = collect();
        $skippedDuplicates = 0;
        $storedPathsForRollback = [];

        try {
            DB::transaction(function () use (
                $result,
                $validFiles,
                $description,
                $userId,
                $diskName,
                $disk,
                &$created,
                &$skippedDuplicates,
                &$storedPathsForRollback
            ) {
                foreach ($validFiles as $file) {
                    $hash = hash_file('sha256', (string) $file->getRealPath());

                    // Proteção contra upload duplicado acidental do mesmo PDF no mesmo exame
                    $duplicate = PetExamAttachment::where('pet_exam_result_id', $result->id)
                        ->where('is_current', true)
                        ->where('sha256_hash', $hash)
                        ->exists();

                    if ($duplicate) {
                        $skippedDuplicates++;
                        continue;
                    }

                    $originalName = $this->sanitizeOriginalName((string) $file->getClientOriginalName());
                    $relativeDir = sprintf('pet_%d/%s/%s', $result->pet_id, now()->format('Y'), now()->format('m'));
                    $storedFilename = Str::uuid()->toString() . '.pdf';
                    $storedPath = $relativeDir . '/' . $storedFilename;

                    $stream = fopen((string) $file->getRealPath(), 'rb');
                    if ($stream === false) {
                        throw new \RuntimeException('Não foi possível abrir o arquivo temporário para gravação segura.');
                    }
                    $saved = $disk->put($storedPath, $stream);
                    fclose($stream);

                    if (!$saved) {
                        throw new \RuntimeException('Falha ao gravar o PDF no armazenamento privado.');
                    }
                    $storedPathsForRollback[] = $storedPath;

                    $attachment = PetExamAttachment::create([
                        'pet_exam_result_id' => $result->id,
                        'pet_id' => $result->pet_id,
                        'original_name' => $originalName,
                        'stored_disk' => $diskName,
                        'stored_path' => $storedPath,
                        'mime_type' => 'application/pdf',
                        'file_size' => (int) $file->getSize(),
                        'sha256_hash' => $hash,
                        'description' => $description ? trim($description) : null,
                        'version' => 1,
                        'is_current' => true,
                        'uploaded_by' => $userId ?? auth()->id(),
                        'branch_id' => $result->branch_id,
                    ]);

                    $this->safeAuditLog($attachment, 'exam_pdf_uploaded', [], [
                        'pet_id' => $result->pet_id,
                        'pet_exam_result_id' => $result->id,
                        'original_name' => $originalName,
                        'file_size' => $attachment->file_size,
                        'sha256_hash' => $hash,
                        'version' => 1,
                    ]);

                    $created->push($attachment);
                }
            });
        } catch (\Throwable $e) {
            foreach ($storedPathsForRollback as $path) {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            }
            throw $e;
        }

        return [
            'attachments' => $created,
            'skipped_duplicates' => $skippedDuplicates,
        ];
    }

    /**
     * Substitui um PDF preservando integralmente o arquivo e registro da versão anterior.
     */
    public function replaceAttachment(
        PetExamAttachment $oldAttachment,
        UploadedFile $newFile,
        ?string $reason = null,
        ?string $description = null,
        ?int $userId = null
    ): PetExamAttachment {
        $this->validatePdfFile($newFile, 'file');

        $diskName = $this->diskName();
        $disk = Storage::disk($diskName);
        $hash = hash_file('sha256', (string) $newFile->getRealPath());
        $originalName = $this->sanitizeOriginalName((string) $newFile->getClientOriginalName());
        $relativeDir = sprintf('pet_%d/%s/%s', $oldAttachment->pet_id, now()->format('Y'), now()->format('m'));
        $storedPath = $relativeDir . '/' . Str::uuid()->toString() . '.pdf';

        $stream = fopen((string) $newFile->getRealPath(), 'rb');
        if ($stream === false) {
            throw new \RuntimeException('Não foi possível abrir o arquivo temporário para substituição.');
        }
        $saved = $disk->put($storedPath, $stream);
        fclose($stream);

        if (!$saved) {
            throw new \RuntimeException('Falha ao gravar a nova versão do PDF no armazenamento privado.');
        }

        try {
            return DB::transaction(function () use (
                $oldAttachment,
                $newFile,
                $hash,
                $originalName,
                $diskName,
                $storedPath,
                $reason,
                $description,
                $userId
            ) {
                $newVersion = ((int) $oldAttachment->version) + 1;

                $newAttachment = PetExamAttachment::create([
                    'pet_exam_result_id' => $oldAttachment->pet_exam_result_id,
                    'pet_id' => $oldAttachment->pet_id,
                    'original_name' => $originalName,
                    'stored_disk' => $diskName,
                    'stored_path' => $storedPath,
                    'mime_type' => 'application/pdf',
                    'file_size' => (int) $newFile->getSize(),
                    'sha256_hash' => $hash,
                    'description' => $description !== null && trim($description) !== ''
                        ? trim($description)
                        : $oldAttachment->description,
                    'version' => $newVersion,
                    'is_current' => true,
                    'uploaded_by' => $userId ?? auth()->id(),
                    'branch_id' => $oldAttachment->branch_id,
                ]);

                $oldAttachment->update([
                    'is_current' => false,
                    'replaced_by_id' => $newAttachment->id,
                    'replacement_reason' => $reason ? trim($reason) : 'Substituição de arquivo',
                ]);

                $this->safeAuditLog($newAttachment, 'exam_pdf_replaced', [
                    'previous_attachment_id' => $oldAttachment->id,
                    'previous_original_name' => $oldAttachment->original_name,
                    'previous_version' => $oldAttachment->version,
                ], [
                    'pet_id' => $newAttachment->pet_id,
                    'pet_exam_result_id' => $newAttachment->pet_exam_result_id,
                    'original_name' => $newAttachment->original_name,
                    'version' => $newVersion,
                    'sha256_hash' => $hash,
                    'reason' => $reason ? trim($reason) : null,
                ]);

                return $newAttachment;
            });
        } catch (\Throwable $e) {
            if ($disk->exists($storedPath)) {
                $disk->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * Arquiva (exclusão lógica) um anexo sem apagar o exame original nem perder rastreabilidade.
     */
    public function archiveAttachment(PetExamAttachment $attachment, ?string $reason = null, ?int $userId = null): void
    {
        DB::transaction(function () use ($attachment, $reason, $userId) {
            $attachment->update([
                'is_current' => false,
                'archived_by' => $userId ?? auth()->id(),
                'archived_reason' => $reason ? trim($reason) : 'Arquivado pelo usuário',
            ]);
            $attachment->delete();

            $this->safeAuditLog($attachment, 'exam_pdf_archived', [
                'original_name' => $attachment->original_name,
                'version' => $attachment->version,
            ], [
                'pet_id' => $attachment->pet_id,
                'pet_exam_result_id' => $attachment->pet_exam_result_id,
                'archived_reason' => $reason ? trim($reason) : 'Arquivado pelo usuário',
            ]);
        });
    }

    /**
     * Entrega o arquivo PDF em streaming seguro sem carregar todo o conteúdo em memória.
     */
    public function streamAttachment(PetExamAttachment $attachment, bool $download = false): StreamedResponse
    {
        $disk = Storage::disk($attachment->stored_disk ?: $this->diskName());

        if (!$disk->exists($attachment->stored_path)) {
            abort(404, 'Arquivo PDF não encontrado no armazenamento privado.');
        }

        $this->safeAuditLog($attachment, $download ? 'exam_pdf_downloaded' : 'exam_pdf_viewed', [], [
            'pet_id' => $attachment->pet_id,
            'pet_exam_result_id' => $attachment->pet_exam_result_id,
            'original_name' => $attachment->original_name,
            'version' => $attachment->version,
        ]);

        $disposition = $download ? 'attachment' : 'inline';
        $safeDownloadName = $this->sanitizeOriginalName($attachment->original_name);
        $asciiFallback = Str::ascii($safeDownloadName);
        $asciiFallback = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', $asciiFallback) ?: 'resultado-exame.pdf';
        $utf8Encoded = rawurlencode($safeDownloadName);

        return response()->stream(function () use ($disk, $attachment) {
            $stream = $disk->readStream($attachment->stored_path);
            if ($stream === false) {
                return;
            }
            while (!feof($stream)) {
                echo fread($stream, 1024 * 64);
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            }
            fclose($stream);
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$asciiFallback}\"; filename*=UTF-8''{$utf8Encoded}",
            'Content-Length' => (string) ($disk->size($attachment->stored_path) ?: $attachment->file_size),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * @return array{exam_name: string, category: string, exam_date: string, result_date: ?string, laboratory_name: ?string, requesting_vet_id: ?int}
     */
    protected function extractMetadataFromLinkedExam(LaboratoryOrder|ImagingExam|Exam $linked): array
    {
        if ($linked instanceof LaboratoryOrder) {
            $linked->loadMissing('tests');
            $testsLabel = $linked->tests->pluck('test_name')->filter()->join(', ');
            return [
                'exam_name' => $testsLabel ?: ("Solicitação {$linked->order_number}"),
                'category' => PetExamResult::CATEGORY_LABORATORY,
                'exam_date' => ($linked->order_date ?? now())->toDateString(),
                'result_date' => $linked->result_date?->toDateString(),
                'laboratory_name' => $linked->lab_name ?: null,
                'requesting_vet_id' => $linked->vet_id,
            ];
        }

        if ($linked instanceof ImagingExam) {
            $typeLabels = [
                'xray' => 'Radiografia (Raio-X)',
                'ultrasound' => 'Ultrassonografia',
                'ct' => 'Tomografia',
                'mri' => 'Ressonância Magnética',
                'ecg' => 'Eletrocardiograma (ECG)',
                'endoscopy' => 'Endoscopia',
                'other' => 'Exame de Imagem',
            ];
            $baseName = $typeLabels[$linked->exam_type] ?? ($linked->exam_type ?: 'Exame de Imagem');
            if ($linked->region) {
                $baseName .= ' — ' . $linked->region;
            }
            return [
                'exam_name' => $baseName,
                'category' => $linked->exam_type === 'ecg'
                    ? PetExamResult::CATEGORY_CARDIOLOGY
                    : PetExamResult::CATEGORY_IMAGING,
                'exam_date' => ($linked->exam_date ?? now())->toDateString(),
                'result_date' => $linked->exam_date?->toDateString(),
                'laboratory_name' => null,
                'requesting_vet_id' => $linked->vet_id,
            ];
        }

        return [
            'exam_name' => $linked->type ?: 'Exame Clínico',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => ($linked->requested_date ?? $linked->created_at ?? now())->toDateString(),
            'result_date' => $linked->result_date?->toDateString(),
            'laboratory_name' => $linked->lab_name ?: null,
            'requesting_vet_id' => $linked->vet_id,
        ];
    }

    public function safeAuditLog($model, string $action, array $old = [], array $new = []): void
    {
        try {
            AuditLog::log($model, $action, $old, $new);
        } catch (\Throwable $e) {
            // Não interrompe operação clínica se a tabela de auditoria estiver indisponível em cenário isolado
        }
    }
}

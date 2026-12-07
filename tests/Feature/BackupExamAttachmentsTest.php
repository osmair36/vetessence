<?php

namespace Tests\Feature;

use App\Services\Backup\BackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackupExamAttachmentsTest extends TestCase
{
    public function test_17_6_backup_and_restore_include_private_exam_pdfs_and_keep_db_links_valid(): void
    {
        $tempDb = storage_path('framework/testing/backup_exam_test_' . Str::random(6) . '.sqlite');
        @mkdir(dirname($tempDb), 0775, true);
        touch($tempDb);

        $origDb = config('database.connections.sqlite.database');
        $origAttachDir = storage_path('app/private/exam-attachments');
        $markerFile = 'pet_test_backup_' . Str::random(6) . '/exame_backup.pdf';
        $absMarker = $origAttachDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $markerFile);
        @mkdir(dirname($absMarker), 0775, true);

        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n% BACKUP_INTEGRITY_OK\n%%EOF\n";
        file_put_contents($absMarker, $pdfBytes);
        $expectedHash = hash('sha256', $pdfBytes);

        // Cria um banco SQLite real mínimo com settings + registro apontando para o caminho do PDF
        $pdo = new \PDO('sqlite:' . $tempDb);
        $pdo->exec('CREATE TABLE settings (id INTEGER PRIMARY KEY, key TEXT, value TEXT, created_at TEXT, updated_at TEXT)');
        $pdo->exec('CREATE TABLE pet_exam_attachments (id INTEGER PRIMARY KEY, stored_path TEXT, sha256_hash TEXT)');
        $stmt = $pdo->prepare('INSERT INTO pet_exam_attachments (stored_path, sha256_hash) VALUES (?, ?)');
        $stmt->execute([$markerFile, $expectedHash]);
        $pdo = null;

        DB::purge('sqlite');
        config()->set('database.connections.sqlite.database', $tempDb);
        DB::reconnect('sqlite');

        $backupService = app(BackupService::class);
        $created = $backupService->createBackup(true, null, 'test_exam_pdf', true);

        try {
            $this->assertTrue($created['success'], $created['message'] ?? '');
            $this->assertStringEndsWith('.zip', $created['filename']);
            $this->assertGreaterThanOrEqual(1, $created['attachments_count']);

            // Simula perda física do PDF no disco
            @unlink($absMarker);
            $this->assertFileDoesNotExist($absMarker);

            // Restaura o pacote .zip
            $restored = $backupService->restoreBackup($created['path'], false);
            $this->assertTrue($restored['success'], $restored['message'] ?? '');
            $this->assertFileExists($absMarker);
            $this->assertEquals($expectedHash, hash_file('sha256', $absMarker));

            // Verifica que o registro restaurado no banco continua apontando para o PDF restaurado
            $checkPdo = new \PDO('sqlite:' . $tempDb);
            $row = $checkPdo->query('SELECT stored_path, sha256_hash FROM pet_exam_attachments LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
            $checkPdo = null;
            $this->assertEquals($markerFile, $row['stored_path']);
            $this->assertEquals($expectedHash, $row['sha256_hash']);
        } finally {
            DB::purge('sqlite');
            config()->set('database.connections.sqlite.database', $origDb);
            if (!empty($created['path']) && file_exists($created['path'])) {
                @unlink($created['path']);
            }
            @unlink($absMarker);
            @rmdir(dirname($absMarker));
            @unlink($tempDb);
        }
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Executa todos os comandos agendados devidos no minuto atual DENTRO DO MESMO PROCESSO PHP (in-process),
 * sem disparar sub-processos cmd.exe / php.exe no Windows.
 *
 * Resolve definitivamente o problema de "tela preta abrindo e fechando a cada minuto" no Windows
 * quando executado via php-win.exe / wscript.exe no Agendador de Tarefas.
 */
class RunSchedulerSilentlyCommand extends Command
{
    protected $signature = 'scheduler:run-silent';

    protected $description = 'Executa as tarefas agendadas devidas em memória (in-process), sem abrir janelas de console no Windows.';

    public function handle(Schedule $schedule): int
    {
        $events = $schedule->dueEvents($this->laravel);
        $executed = 0;

        foreach ($events as $event) {
            if (!$event->filtersPass($this->laravel)) {
                continue;
            }

            $artisanCmd = $this->extractArtisanCommand((string) ($event->command ?? ''));
            if ($artisanCmd === null) {
                continue;
            }

            $lockKey = 'silent_scheduler:' . md5($artisanCmd);
            $lock = Cache::lock($lockKey, 55);
            if (!$lock->get()) {
                continue;
            }

            try {
                Artisan::call($artisanCmd);
                $executed++;
            } catch (\Throwable $e) {
                Log::error('scheduler:run-silent falhou ao executar comando agendado', [
                    'command' => $artisanCmd,
                    'error' => $e->getMessage(),
                ]);
            } finally {
                optional($lock)->release();
            }
        }

        return self::SUCCESS;
    }

    /**
     * Extrai o nome + argumentos do comando Artisan a partir do comando compilado pelo Laravel Schedule.
     * Ex.: "'C:\...\php.exe' 'artisan' online-orders:expire" -> "online-orders:expire"
     */
    private function extractArtisanCommand(string $rawCommand): ?string
    {
        if (preg_match('/[\'"]?artisan[\'"]?\s+(.+)$/i', $rawCommand, $matches)) {
            $cmd = trim($matches[1]);
            // Remove eventuais redirecionamentos de shell (ex: > NUL 2>&1)
            $cmd = preg_replace('/\s*(?:2>&1|>\s*(?:NUL|\/dev\/null).*)$/i', '', $cmd) ?? $cmd;
            $cmd = trim($cmd);

            return $cmd !== '' ? $cmd : null;
        }

        return null;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Agendador Interno Nativo do Amigo Bicho.
 *
 * Mantém um processo leve e silencioso (via php-win.exe no Windows) que executa
 * o `scheduler:run-silent` a cada minuto em memória (in-process), sem depender do
 * Agendador de Tarefas do Windows (schtasks) e sem abrir nenhuma janela preta de console.
 */
class RunInternalSchedulerDaemonCommand extends Command
{
    protected $signature = 'scheduler:daemon
        {--once : Executa apenas um ciclo (tick) e encerra (usado em testes e diagnósticos)}
        {--interval=60 : Intervalo em segundos entre ciclos (padrão: 60)}';

    protected $description = 'Executa o Agendador Interno do Amigo Bicho em segundo plano, sem janelas de console.';

    public static function pidFilePath(): string
    {
        return storage_path('logs' . DIRECTORY_SEPARATOR . 'scheduler.pid');
    }

    public static function heartbeatFilePath(): string
    {
        return storage_path('logs' . DIRECTORY_SEPARATOR . 'scheduler.heartbeat');
    }

    public static function stopFilePath(): string
    {
        return storage_path('logs' . DIRECTORY_SEPARATOR . 'scheduler.stop');
    }

    public function handle(Schedule $schedule): int
    {
        $once = (bool) $this->option('once');
        $interval = max(5, (int) $this->option('interval'));
        $logDir = storage_path('logs');

        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $pidFile = self::pidFilePath();
        $heartbeatFile = self::heartbeatFilePath();
        $stopFile = self::stopFilePath();

        if (!$once && $this->isAnotherInstanceRunning($pidFile)) {
            $this->info('Agendador interno já está em execução.');

            return self::SUCCESS;
        }

        @unlink($stopFile);

        $pid = getmypid() ?: 0;
        $startedAt = now('America/Sao_Paulo')->toIso8601String();
        $ticks = 0;

        if (!$once) {
            @file_put_contents($pidFile, (string) $pid);
        }

        $lastDailyTime = $this->currentDailyRunTime();

        try {
            do {
                if (!$once && is_file($stopFile)) {
                    break;
                }

                // Atualiza dinamicamente o horário diário das vacinas caso o usuário altere nas configurações
                $currentDailyTime = $this->currentDailyRunTime();
                if ($currentDailyTime !== $lastDailyTime) {
                    $this->syncVaccineScheduleTime($schedule, $currentDailyTime);
                    $lastDailyTime = $currentDailyTime;
                }

                $tickStartedAt = now('America/Sao_Paulo');
                $lastError = null;

                try {
                    Artisan::call('scheduler:run-silent');
                } catch (\Throwable $e) {
                    $lastError = $e->getMessage();
                    Log::error('scheduler:daemon falhou no ciclo', [
                        'error' => $lastError,
                    ]);
                }

                $ticks++;
                $this->writeHeartbeat($heartbeatFile, [
                    'pid' => $pid,
                    'started_at' => $startedAt,
                    'last_tick_at' => $tickStartedAt->toIso8601String(),
                    'ticks' => $ticks,
                    'daily_run_time' => $lastDailyTime,
                    'status' => $lastError === null ? 'running' : 'degraded',
                    'last_error' => $lastError,
                ]);

                if ($once) {
                    break;
                }

                // Aguarda até o próximo minuto checando o arquivo de parada a cada 2 segundos
                $sleepSeconds = $interval === 60
                    ? max(5, 60 - (int) Carbon::now('America/Sao_Paulo')->second)
                    : $interval;

                $elapsed = 0;
                while ($elapsed < $sleepSeconds) {
                    if (is_file($stopFile)) {
                        break 2;
                    }
                    $chunk = min(2, $sleepSeconds - $elapsed);
                    sleep($chunk);
                    $elapsed += $chunk;
                }
            } while (true);
        } finally {
            @unlink($stopFile);
            if (!$once && is_file($pidFile)) {
                $saved = trim((string) @file_get_contents($pidFile));
                if ($saved === (string) $pid) {
                    @unlink($pidFile);
                }
            }
        }

        return self::SUCCESS;
    }

    private function currentDailyRunTime(): string
    {
        try {
            $value = trim((string) Setting::get('vaccine_reminders.daily_run_time', '09:00'));

            return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : '09:00';
        } catch (\Throwable) {
            return '09:00';
        }
    }

    private function syncVaccineScheduleTime(Schedule $schedule, string $dailyTime): void
    {
        foreach ($schedule->events() as $event) {
            $cmd = (string) ($event->command ?? '');
            if (str_contains($cmd, 'vaccines:process-reminders')) {
                $event->dailyAt($dailyTime);
            }
        }
    }

    private function writeHeartbeat(string $path, array $payload): void
    {
        @file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function isAnotherInstanceRunning(string $pidFile): bool
    {
        if (!is_file($pidFile)) {
            return false;
        }

        $pid = (int) trim((string) @file_get_contents($pidFile));
        if ($pid <= 0 || $pid === (getmypid() ?: 0)) {
            return false;
        }

        return self::isPidAlive($pid);
    }

    public static function isPidAlive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $output = [];
            $code = 1;
            @exec('tasklist /FI "PID eq ' . $pid . '" /FO CSV /NH 2>NUL', $output, $code);
            if ($code !== 0 || empty($output)) {
                return false;
            }
            $line = implode(' ', $output);

            return str_contains($line, '"' . $pid . '"') && (stripos($line, 'php-win.exe') !== false || stripos($line, 'php.exe') !== false);
        }

        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }

        return is_dir('/proc/' . $pid);
    }
}

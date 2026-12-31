<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $vaccineRunTime = '09:00';
        try {
            $configuredTime = (string) \App\Models\Setting::get('vaccine_reminders.daily_run_time', '09:00');
            if (preg_match('/^\d{2}:\d{2}$/', $configuredTime)) {
                $vaccineRunTime = $configuredTime;
            }
        } catch (\Throwable $e) {
            // Fallback seguro caso settings ainda nao esteja migrada
        }

        $tz = config('app.timezone', 'America/Sao_Paulo');

        $schedule->command('vaccines:process-reminders')
            ->dailyAt($vaccineRunTime)
            ->timezone($tz)
            ->withoutOverlapping(30);

        $schedule->command('appointments:generate-recurring')->dailyAt('03:00')->timezone($tz);
        $schedule->command('appointments:remind --days=1')->dailyAt('18:00')->timezone($tz);
        $schedule->command('recall:process')->weekly()->mondays()->at('09:00')->timezone($tz);
        $schedule->command('birthday:process')->dailyAt('08:00')->timezone($tz);
        $backupEnabled = \App\Models\Setting::get('backup.enabled', '1') === '1';
        if ($backupEnabled) {
            $freq = \App\Models\Setting::get('backup.frequency', 'daily');
            $time = \App\Models\Setting::get('backup.time', '01:00');
            $compress = \App\Models\Setting::get('backup.compress', '1') === '1' ? ' --compress' : '';

            $backupCmd = $schedule->command('backup:database' . $compress);

            match ($freq) {
                'every_six_hours' => $backupCmd->everySixHours(),
                'every_twelve_hours' => $backupCmd->cron('0 */12 * * *'),
                'weekly' => $backupCmd->weekly()->sundays()->at($time),
                'monthly' => $backupCmd->monthlyOn(1, $time),
                default => $backupCmd->dailyAt($time),
            };
            $backupCmd->timezone($tz);

            $keepDays = (int) \App\Models\Setting::get('backup.keep_days', 30);
            $schedule->command("backup:cleanup --keep={$keepDays}")->dailyAt('02:00')->timezone($tz);
        }
        $schedule->command('queue:process')->everyMinute();
        if (feature_enabled('staff_schedules') || feature_enabled('on_call')) {
            $schedule->command('staff:remind')->dailyAt('18:00')->timezone($tz);
        }
        $schedule->command('nfse:emit-pending')->everyTenMinutes();
        $schedule->command('nfe:emit-pending')->everyTenMinutes();
        if (feature_enabled('convenios')) {
            $schedule->command('claims:auto-file')->everyThirtyMinutes();
        }
        $schedule->command('stock:forecast --recalculate')->dailyAt('03:00')->timezone($tz);
        $schedule->command('stock:forecast --alert-expiry')->dailyAt('06:00')->timezone($tz);
        $schedule->command('products:check-expiry-alerts')->dailyAt('06:30')->timezone($tz);
        $schedule->command('online-orders:expire')->everyMinute()->withoutOverlapping(5);
        $schedule->command('portal:prune-auth')->dailyAt('04:00')->timezone($tz)->withoutOverlapping(15);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

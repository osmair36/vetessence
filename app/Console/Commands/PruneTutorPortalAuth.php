<?php

namespace App\Console\Commands;

use App\Services\Portal\TutorSessionService;
use Illuminate\Console\Command;

class PruneTutorPortalAuth extends Command
{
    protected $signature = 'portal:prune-auth {--days= : Remover códigos e sessões expirados/revogados há mais de N dias}';

    protected $description = 'Remove códigos OTP e sessões persistentes expirados ou revogados antigos do Portal do Tutor';

    public function handle(TutorSessionService $sessions): int
    {
        $daysOpt = $this->option('days');
        $days = is_numeric($daysOpt) ? (int) $daysOpt : null;

        $result = $sessions->pruneExpired($days);

        $this->info(sprintf(
            'Portal do Tutor: %d código(s) OTP e %d sessão(ões) expirada(s)/revogada(s) removidos.',
            $result['codes'],
            $result['sessions']
        ));

        return self::SUCCESS;
    }
}

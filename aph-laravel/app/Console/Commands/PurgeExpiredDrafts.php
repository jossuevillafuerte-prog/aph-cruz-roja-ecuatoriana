<?php

namespace App\Console\Commands;

use App\Services\AttentionDrafts;
use Illuminate\Console\Command;

class PurgeExpiredDrafts extends Command
{
    protected $signature = 'aph:purge-drafts';

    protected $description = 'Elimina los borradores de fichas con más de 7 días sin cambios.';

    public function handle(): int
    {
        $this->info('Borradores vencidos eliminados: '.AttentionDrafts::purgeExpired());

        return self::SUCCESS;
    }
}

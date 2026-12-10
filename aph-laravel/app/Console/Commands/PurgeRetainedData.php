<?php

namespace App\Console\Commands;

use App\Services\DataRetention;
use Illuminate\Console\Command;

class PurgeRetainedData extends Command
{
    protected $signature = 'aph:purge-retained';

    protected $description = 'Elimina invitaciones vencidas, solicitudes de cuenta resueltas y eventos de seguridad fuera del plazo configurado.';

    public function handle(): int
    {
        $counts = DataRetention::purge();
        $this->info("Invitaciones vencidas: {$counts['invitaciones']}. Solicitudes resueltas: {$counts['solicitudes']}. Eventos de seguridad: {$counts['eventos']}.");

        return self::SUCCESS;
    }
}

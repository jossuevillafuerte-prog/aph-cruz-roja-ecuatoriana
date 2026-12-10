<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Elimina datos personales que ya cumplieron su finalidad (LOPDP: limitación del plazo de conservación).
 *
 * Las fichas y su historial no se eliminan aquí: su plazo lo define la institución.
 */
final class DataRetention
{
    /**
     * @return array{invitaciones: int, solicitudes: int, eventos: int}
     */
    public static function purge(): array
    {
        $requestDays = config('institution.retention.registration_requests_days');
        $eventDays = config('institution.retention.security_events_days');

        return [
            'invitaciones' => DB::table('account_invitations')->where('expires_at', '<', now())->delete(),
            'solicitudes' => blank($requestDays) ? 0 : DB::table('registration_requests')
                ->where('status', '!=', 'pending')
                ->where('reviewed_at', '<', now()->subDays((int) $requestDays))
                ->delete(),
            'eventos' => blank($eventDays) ? 0 : DB::table('security_events')
                ->where('created_at', '<', now()->subDays((int) $eventDays))
                ->delete(),
        ];
    }
}

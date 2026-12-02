<?php

namespace App\Services\Accounts;

use Illuminate\Support\Facades\DB;

/**
 * Cierra las sesiones abiertas de una cuenta y anula sus invitaciones pendientes tras un cambio de acceso.
 */
final class SessionRevocation
{
    public function revoke(int $accountId): void
    {
        DB::table('sessions')->where('user_id', (string) $accountId)->delete();
        DB::table('account_invitations')->where('account_id', $accountId)->delete();
    }
}

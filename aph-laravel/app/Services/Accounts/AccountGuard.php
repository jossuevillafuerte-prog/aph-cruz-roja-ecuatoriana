<?php

namespace App\Services\Accounts;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de permiso sobre cuentas: qué cambios se rechazan antes de tocar datos.
 */
final class AccountGuard
{
    public function ensureNotSelfDeactivation(int $accountId, int|string $actorId): void
    {
        abort_if((string) $accountId === (string) $actorId, 422, 'No puedes desactivar tu propia cuenta.');
    }

    public function ensureNotSelfDemotion(int $accountId, int|string $actorId, string $newRole): void
    {
        if ((string) $accountId === (string) $actorId && $newRole !== 'superadmin') {
            throw ValidationException::withMessages(['role' => 'No puedes quitarte el acceso de superadministrador.']);
        }
    }

    /**
     * Impide dejar el sistema sin un superadministrador que pueda ingresar. Debe llamarse dentro de una transacción.
     */
    public function ensureAnotherSuperadmin(int $accountId, string $field): void
    {
        $superadmins = DB::table('accounts')->where('role', 'superadmin')->where('active', true)
            ->where(fn ($query) => $query->where('legacy_access', true)->orWhereNotNull('email_verified_at'))
            ->orderBy('id')->lockForUpdate()->pluck('id')->all();
        if (in_array($accountId, $superadmins, true) && count($superadmins) === 1) {
            throw ValidationException::withMessages([$field => 'Esta es la única cuenta de superadministrador con acceso. Activa otra antes de hacer este cambio.']);
        }
    }
}

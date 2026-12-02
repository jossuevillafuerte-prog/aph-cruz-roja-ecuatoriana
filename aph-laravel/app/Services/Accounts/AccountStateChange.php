<?php

namespace App\Services\Accounts;

use App\Security\Security;
use Illuminate\Support\Facades\DB;

/**
 * Activa o desactiva una cuenta y su identidad provincial.
 */
final class AccountStateChange
{
    public function __construct(private AccountGuard $guard, private SessionRevocation $sessions) {}

    /**
     * @return array{notice?: string, error?: string}
     */
    public function apply(object $account, bool $active, int|string $actorId): array
    {
        $id = (int) $account->id;
        $this->guard->ensureNotSelfDeactivation($id, $actorId);
        if ($active && ! $account->legacy_access && ! $account->email_verified_at) {
            if ($account->disabled_at) {
                // Sin suspensión vuelve a estar pendiente; el acceso sigue exigiendo verificar el correo.
                DB::table('accounts')->where('id', $id)->update(['disabled_at' => null, 'updated_at' => now()]);
                Security::event('account_suspension_lifted', null, 'account:'.$id);

                return ['notice' => 'Se retiró la suspensión. La cuenta sigue inactiva hasta completar su activación por correo.'];
            }

            return ['error' => 'La cuenta debe completar su activación por correo.'];
        }
        DB::transaction(function () use ($id, $active, $account): void {
            if (! $active) {
                $this->guard->ensureAnotherSuperadmin($id, 'active');
            }
            DB::table('accounts')->where('id', $id)->update(['active' => $active, 'disabled_at' => $active ? null : now(), 'revision' => DB::raw('revision+1'), 'updated_at' => now()]);
            $this->sessions->revoke($id);
            if ($account->operator_id) {
                DB::table('operadores')->where('id', $account->operator_id)->update(['activo' => $active]);
            }
        });
        Security::event('account_state_changed', null, 'account:'.$id);

        return [];
    }
}

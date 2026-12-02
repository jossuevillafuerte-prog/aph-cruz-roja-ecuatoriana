<?php

namespace App\Services\Accounts;

use App\Security\Security;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia perfil, correo, contraseña, rol y provincia de una cuenta, con su identidad provincial y su perfil.
 */
final class AccountUpdate
{
    public function __construct(private AccountGuard $guard, private SessionRevocation $sessions) {}

    /**
     * @param  array{name: string, first_name: string, last_name: ?string, email: ?string, role: string, province: ?string, password?: string}  $values
     * @return bool La cuenta quedó inactiva hasta verificar el nuevo correo.
     */
    public function apply(int $id, array $values): bool
    {
        $awaitingVerification = DB::transaction(function () use ($id, $values): bool {
            if ($values['role'] !== 'superadmin') {
                $this->guard->ensureAnotherSuperadmin($id, 'role');
            }
            $current = DB::table('accounts')->where('id', $id)->lockForUpdate()->first();
            $identityChanged = $values['province'] !== $current->province || $values['role'] !== $current->role;
            $values += $this->emailChange($id, $current, $values['email'] ?? null);
            $active = $values['active'] ?? $current->active;
            if ($current->operator_id && $identityChanged) {
                DB::table('operadores')->where('id', $current->operator_id)->update(['activo' => false]);
            }
            $values['operator_id'] = $values['role'] === 'technician' ? $this->provincialIdentity($current, $values, (bool) $active) : null;
            $this->moveProfile($current, $values);
            DB::table('accounts')->where('id', $id)->update($values + ['updated_at' => now(), 'revision' => DB::raw('revision+1')]);
            $this->sessions->revoke($id);
            if ($identityChanged) {
                Security::event('account_permissions_changed', null, 'account:'.$id);
            }
            if (isset($values['password'])) {
                Security::event('account_password_reset', null, 'account:'.$id);
            }

            return $current->active && ! $active;
        });
        Security::event('account_updated', null, 'account:'.$id);

        return $awaitingVerification;
    }

    /**
     * Un correo nuevo debe verificarse; una cuenta sin acceso heredado queda inactiva hasta hacerlo.
     *
     * @return array{email_verified_at?: null, active?: false}
     */
    private function emailChange(int $id, object $current, ?string $email): array
    {
        if ($email === $current->email) {
            return [];
        }
        if ($current->legacy_access) {
            return ['email_verified_at' => null];
        }
        if ($current->email_verified_at && ! config('institution.invitations_enabled')) {
            throw ValidationException::withMessages(['email' => 'No se puede cambiar el correo mientras el envío de invitaciones esté deshabilitado: la cuenta quedaría sin acceso.']);
        }
        $this->guard->ensureAnotherSuperadmin($id, 'email');

        return ['email_verified_at' => null, 'active' => false];
    }

    /**
     * Crea o reutiliza la identidad provincial sin mover las fichas históricas.
     *
     * @param  array<string, mixed>  $values
     */
    private function provincialIdentity(object $current, array $values, bool $active): int
    {
        $operator = DB::table('operadores')->where('provincia', $values['province'])->where('usuario', $current->username)->first();
        $operatorValues = ['nombre' => $values['name'], 'clave' => $values['password'] ?? $current->password, 'activo' => $active, 'perfil' => 'Técnico provincial APH'];
        if ($operator) {
            DB::table('operadores')->where('id', $operator->id)->update($operatorValues);

            return (int) $operator->id;
        }

        return (int) DB::table('operadores')->insertGetId($operatorValues + ['provincia' => $values['province'], 'usuario' => $current->username, 'revision' => 0]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function moveProfile(object $current, array $values): void
    {
        $oldProfile = DB::table('perfiles')->where('provincia', $current->province ?? 'nacional')->where('usuario', $current->username)->first();
        if ($oldProfile) {
            DB::table('perfiles')->updateOrInsert(['provincia' => $values['province'] ?? 'nacional', 'usuario' => $current->username], ['nombre' => $values['name'], 'imagen' => $oldProfile->imagen, 'imagen_tipo' => $oldProfile->imagen_tipo]);
        }
    }
}

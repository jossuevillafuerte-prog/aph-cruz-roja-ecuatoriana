<?php

namespace App\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Borradores cifrados de fichas, por cuenta y por formulario abierto.
 *
 * Cada formulario tiene su propia clave (`nueva:<provincia>:<uuid>` o `atencion:<id>:<uuid>`), así dos pestañas
 * no se pisan. Se borran al guardar la ficha, se ocultan a los 7 días y `aph:purge-drafts` elimina los vencidos.
 */
final class AttentionDrafts
{
    public const LIFETIME_DAYS = 7;

    public const MAX_BYTES = 65536;

    private const FORM_ID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public static function newKey(string $province, string $formId): string
    {
        return 'nueva:'.$province.':'.strtolower($formId);
    }

    public static function recordKey(int $id, string $formId): string
    {
        return 'atencion:'.$id.':'.strtolower($formId);
    }

    /**
     * Comprueba que la cuenta pueda trabajar sobre la ficha o la provincia del borrador.
     */
    public static function allowed(Authenticatable $user, string $key): bool
    {
        $provinces = json_decode(file_get_contents(base_path('legacy/provincias.json')), true, 512, JSON_THROW_ON_ERROR);
        // El sufijo de formulario es opcional para aceptar páginas abiertas antes de este cambio.
        if (preg_match('/\Anueva:([a-z-]{2,60})(?::'.self::FORM_ID.')?\z/', $key, $match)) {
            return isset($provinces[$match[1]]) && ($user->role === 'superadmin' || $user->province === $match[1]);
        }
        if (preg_match('/\Aatencion:([1-9][0-9]{0,18})(?::'.self::FORM_ID.')?\z/', $key, $match)) {
            $province = DB::table('atenciones')->where('id', (int) $match[1])->whereNull('eliminado')->value('provincia');

            return $province !== null && ($user->role === 'superadmin' || $user->province === $province);
        }

        return false;
    }

    /**
     * @param  array<string, string>  $fields
     */
    public static function store(int $accountId, string $key, int $version, array $fields): void
    {
        self::purgeExpired();
        DB::table('drafts')->updateOrInsert(
            ['account_id' => $accountId, 'draft_key' => $key],
            ['record_version' => $version, 'payload' => Crypt::encryptString(json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 'updated_at' => now()],
        );
    }

    /**
     * Borrador más reciente de la cuenta para una ficha nueva de la provincia (`nueva:<provincia>`) o para una
     * ficha existente (`atencion:<id>`), de cualquiera de sus formularios.
     *
     * @return array{key: string, fields: array<string, string>, version: int, saved_at: string}|null
     */
    public static function find(int $accountId, string $baseKey): ?array
    {
        $draft = DB::table('drafts')->where('account_id', $accountId)
            ->where(fn ($query) => $query->where('draft_key', $baseKey)->orWhere('draft_key', 'like', self::escapeLike($baseKey).':%'))
            ->where('updated_at', '>=', now()->subDays(self::LIFETIME_DAYS))
            ->orderByDesc('updated_at')->orderByDesc('id')->first();
        if (! $draft) {
            return null;
        }
        try {
            $fields = json_decode(Crypt::decryptString($draft->payload), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            self::forget($accountId, $draft->draft_key);

            return null;
        }

        return ['key' => $draft->draft_key, 'fields' => $fields, 'version' => (int) $draft->record_version, 'saved_at' => (string) $draft->updated_at];
    }

    public static function forget(int $accountId, string $key): void
    {
        DB::table('drafts')->where('account_id', $accountId)->where('draft_key', $key)->delete();
    }

    /**
     * Al guardar una ficha existente, sus borradores de esa cuenta quedan obsoletos: la versión ya cambió.
     */
    public static function forgetRecord(int $accountId, int $id): void
    {
        DB::table('drafts')->where('account_id', $accountId)
            ->where(fn ($query) => $query->where('draft_key', 'atencion:'.$id)->orWhere('draft_key', 'like', 'atencion:'.$id.':%'))
            ->delete();
    }

    /**
     * Elimina de la tabla los borradores vencidos de todas las cuentas.
     */
    public static function purgeExpired(): int
    {
        return DB::table('drafts')->where('updated_at', '<', now()->subDays(self::LIFETIME_DAYS))->delete();
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '\%_');
    }
}

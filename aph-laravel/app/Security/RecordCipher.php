<?php

namespace App\Security;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Cifrado de aplicación (APP_KEY, AES-256-CBC con MAC) para los datos identificativos y clínicos de las fichas.
 *
 * En `atenciones.datos` los campos sensibles salen del JSON y se guardan juntos, cifrados, en la clave `_cifrado`.
 * Los campos del panel (fecha, cantón, sexo, edad, coordenadas…) quedan en claro porque MySQL los filtra y agrega.
 * En `cambios.detalle` se cifra el detalle completo, porque contiene valores anteriores y nuevos de cualquier campo.
 */
final class RecordCipher
{
    public const SEALED_KEY = '_cifrado';

    /**
     * Nombre, documento, diagnóstico descrito, CIE-10 y su descripción, observaciones, dirección, zona afectada
     * y médico de recepción.
     *
     * @var list<string>
     */
    public const SENSITIVE_FIELDS = ['L', 'N', 'T', 'U', 'V', 'AD', 'H', 'AE', 'X'];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function seal(array $data): array
    {
        $data = self::open($data);
        $sensitive = array_intersect_key($data, array_flip(self::SENSITIVE_FIELDS));
        $data = array_diff_key($data, $sensitive);
        if ($sensitive !== []) {
            $data[self::SEALED_KEY] = Crypt::encryptString(json_encode($sensitive, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        return $data;
    }

    /**
     * Acepta datos cifrados y datos anteriores al cifrado, que siguen en claro hasta migrarlos.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function open(array $data): array
    {
        if (! isset($data[self::SEALED_KEY])) {
            return $data;
        }
        $sensitive = json_decode(Crypt::decryptString((string) $data[self::SEALED_KEY]), true, 512, JSON_THROW_ON_ERROR);
        unset($data[self::SEALED_KEY]);

        return $data + $sensitive;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public static function sealChanges(array $changes): string
    {
        return json_encode([self::SEALED_KEY => Crypt::encryptString(json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    public static function openChanges(string $detail): array
    {
        $changes = json_decode($detail, true, 512, JSON_THROW_ON_ERROR);
        if (is_array($changes) && isset($changes[self::SEALED_KEY]) && count($changes) === 1) {
            return json_decode(Crypt::decryptString((string) $changes[self::SEALED_KEY]), true, 512, JSON_THROW_ON_ERROR);
        }

        return is_array($changes) ? $changes : [];
    }

    /**
     * Cifra las fichas y el historial que aún estén en claro (migración, importación del piloto). Es idempotente.
     *
     * @return array{atenciones: int, cambios: int}
     */
    public static function sealStoredRows(): array
    {
        $counts = ['atenciones' => 0, 'cambios' => 0];
        DB::table('atenciones')->orderBy('id')->select(['id', 'datos'])->chunkById(200, function ($rows) use (&$counts): void {
            foreach ($rows as $row) {
                $data = json_decode($row->datos, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($data) && ! isset($data[self::SEALED_KEY]) && array_intersect_key($data, array_flip(self::SENSITIVE_FIELDS)) !== []) {
                    DB::table('atenciones')->where('id', $row->id)->update(['datos' => json_encode(self::seal($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
                    $counts['atenciones']++;
                }
            }
        });
        DB::table('cambios')->orderBy('id')->select(['id', 'detalle'])->chunkById(200, function ($rows) use (&$counts): void {
            foreach ($rows as $row) {
                $changes = json_decode((string) $row->detalle, true);
                if (is_array($changes) && ! (isset($changes[self::SEALED_KEY]) && count($changes) === 1)) {
                    DB::table('cambios')->where('id', $row->id)->update(['detalle' => self::sealChanges($changes)]);
                    $counts['cambios']++;
                }
            }
        });

        return $counts;
    }
}

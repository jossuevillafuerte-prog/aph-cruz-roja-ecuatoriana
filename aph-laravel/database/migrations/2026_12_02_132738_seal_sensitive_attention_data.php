<?php

use App\Security\RecordCipher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cifra con APP_KEY los campos sensibles de las fichas y el historial que estaban en claro.
 * Hacer un respaldo antes de ejecutarla y custodiar APP_KEY: sin ella los datos cifrados no se recuperan.
 */
return new class extends Migration
{
    public function up(): void
    {
        RecordCipher::sealStoredRows();
    }

    /**
     * Devuelve los datos a texto claro con la misma APP_KEY.
     */
    public function down(): void
    {
        DB::table('atenciones')->orderBy('id')->select(['id', 'datos'])->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                $data = json_decode($row->datos, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($data) && isset($data[RecordCipher::SEALED_KEY])) {
                    DB::table('atenciones')->where('id', $row->id)->update(['datos' => json_encode(RecordCipher::open($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
                }
            }
        });
        DB::table('cambios')->orderBy('id')->select(['id', 'detalle'])->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('cambios')->where('id', $row->id)->update(['detalle' => json_encode(RecordCipher::openChanges((string) $row->detalle), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            }
        });
    }
};

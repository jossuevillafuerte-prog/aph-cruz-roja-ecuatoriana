<?php

namespace Tests\Feature;

use App\Security\RecordCipher;
use App\Security\Security;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecordEncryptionTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $sensitive = ['L' => 'PACIENTE-CIFRADO', 'N' => '0102030405', 'T' => 'DIAGNOSTICO-CIFRADO', 'U' => 'S420', 'AD' => 'OBSERVACION-CIFRADA', 'H' => 'DIRECCION-CIFRADA', 'AE' => 'Hombro y brazo'];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('usuarios')->insert(['provincia' => 'azuay', 'clave' => 'unused']);
        $hash = password_hash('Prueba@7', PASSWORD_BCRYPT);
        $operator = DB::table('operadores')->insertGetId(['provincia' => 'azuay', 'usuario' => 'azuay', 'nombre' => 'Técnico', 'perfil' => 'p', 'clave' => $hash]);
        $id = DB::table('accounts')->insertGetId(['username' => 'azuay', 'name' => 'Técnico', 'province' => 'azuay', 'operator_id' => $operator, 'password' => $hash, 'active' => true, 'legacy_access' => true]);
        $user = Auth::getProvider()->retrieveById((string) $id);
        $this->actingAs($user)->withSession(['credential' => Security::stamp($user), 'authenticated_at' => time(), 'last_activity' => time()]);
    }

    private function assertNoPlainText(): void
    {
        $stored = DB::table('atenciones')->pluck('datos')->implode(' ').' '.DB::table('cambios')->pluck('detalle')->implode(' ');
        foreach ($this->sensitive as $value) {
            $this->assertStringNotContainsString($value, $stored);
        }
    }

    public function test_sensitive_fields_and_history_are_encrypted_at_rest_but_readable_in_the_application(): void
    {
        $this->post('/?vista=nueva', ['_token' => csrf_token(), 'version' => '0', 'accion' => 'guardar', 'B' => '2026-11-20', 'K' => 'HOJA-C', 'O' => 'Mujer', 'M' => 'Cédula de identidad'] + $this->sensitive)->assertStatus(303);
        $id = DB::table('atenciones')->value('id');
        $this->post('/?id='.$id, ['_token' => csrf_token(), 'version' => '1', 'accion' => 'guardar', 'B' => '2026-11-20', 'K' => 'HOJA-C', 'O' => 'Mujer', 'M' => 'Cédula de identidad', 'L' => 'PACIENTE-CIFRADO-2'] + $this->sensitive)->assertStatus(303);
        $this->assertNoPlainText();

        $raw = json_decode(DB::table('atenciones')->value('datos'), true);
        $this->assertSame(['HOJA-C', 'Mujer'], [$raw['K'], $raw['O']]);
        $this->assertArrayHasKey(RecordCipher::SEALED_KEY, $raw);
        $this->assertSame(1, DB::table('atenciones')->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(datos, '$.O')) = 'Mujer'")->count());

        $this->get('/?id='.$id)->assertOk()->assertSee('PACIENTE-CIFRADO-2')->assertSee('DIAGNOSTICO-CIFRADO')->assertSee('PACIENTE-CIFRADO → PACIENTE-CIFRADO-2', false);
        $this->get('/?id='.$id.'&vista=imprimir')->assertOk()->assertSee('OBSERVACION-CIFRADA');
    }

    public function test_existing_plain_records_stay_readable_and_are_sealed_once(): void
    {
        $id = DB::table('atenciones')->insertGetId(['version' => 1, 'estado' => 'Pendiente', 'provincia' => 'azuay', 'datos' => json_encode(['B' => '2026-11-20', 'K' => 'HOJA-P'] + $this->sensitive)]);
        DB::table('cambios')->insert(['atencion' => $id, 'fecha' => '2026-11-20', 'autor' => 'Técnico', 'motivo' => 'Creación de atención', 'detalle' => json_encode(['L' => ['', 'PACIENTE-CIFRADO']])]);
        $this->get('/?id='.$id)->assertOk()->assertSee('PACIENTE-CIFRADO');

        $this->assertSame(['atenciones' => 1, 'cambios' => 1], RecordCipher::sealStoredRows());
        $this->assertSame(['atenciones' => 0, 'cambios' => 0], RecordCipher::sealStoredRows());
        $this->assertNoPlainText();
        $this->get('/?id='.$id)->assertOk()->assertSee('PACIENTE-CIFRADO')->assertSee('— → PACIENTE-CIFRADO', false);
    }

    public function test_a_tampered_record_is_not_shown(): void
    {
        $sealed = RecordCipher::seal(['B' => '2026-11-20'] + $this->sensitive);
        $sealed[RecordCipher::SEALED_KEY] = substr($sealed[RecordCipher::SEALED_KEY], 0, -4).'AAAA';
        $id = DB::table('atenciones')->insertGetId(['version' => 1, 'estado' => 'Pendiente', 'provincia' => 'azuay', 'datos' => json_encode($sealed)]);
        $this->withoutExceptionHandling();
        $this->expectException(DecryptException::class);
        $this->get('/?id='.$id);
    }
}

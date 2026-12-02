<?php

namespace Tests\Feature;

use App\Security\RecordCipher;
use App\Security\Security;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class ExportPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('usuarios')->insert(['provincia' => 'azuay', 'clave' => 'unused']);
        $hash = password_hash('Prueba@7', PASSWORD_BCRYPT);
        $operator = DB::table('operadores')->insertGetId(['provincia' => 'azuay', 'usuario' => 'azuay', 'nombre' => 'Técnico', 'perfil' => 'p', 'clave' => $hash]);
        $id = DB::table('accounts')->insertGetId(['username' => 'azuay', 'name' => 'Técnico', 'province' => 'azuay', 'operator_id' => $operator, 'password' => $hash, 'active' => true, 'legacy_access' => true]);
        $user = Auth::getProvider()->retrieveById((string) $id);
        $this->actingAs($user)->withSession(['credential' => Security::stamp($user), 'authenticated_at' => time(), 'last_activity' => time()]);
        require_once base_path('legacy/modelo.php');
    }

    /**
     * @param  array<string, string>  $data
     */
    private function closed(array $data): void
    {
        DB::table('atenciones')->insert(['version' => 1, 'estado' => 'Cerrada', 'provincia' => 'azuay', 'datos' => json_encode(RecordCipher::seal($data + ['B' => '2026-11-20']))]);
    }

    /**
     * @return list<array<string, string>>
     */
    private function rows(TestResponse $response): array
    {
        $path = tempnam(sys_get_temp_dir(), 'aph-test');
        file_put_contents($path, $response->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($path);
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $cells[preg_replace('/\d+/', '', (string) $cell['r'])] = (string) ($cell->is->t ?? $cell->v ?? '');
            }
            $rows[] = $cells;
        }

        return array_slice($rows, 1);
    }

    public function test_excel_omits_identifying_data_unless_the_complete_export_is_chosen_and_audited(): void
    {
        $this->closed(['K' => 'HOJA-1', 'L' => 'PACIENTE-X', 'N' => '0102030405', 'H' => 'DIRECCION-X', 'T' => 'RELATO-X', 'AD' => 'NOTA-X', 'X' => 'MEDICO-X', 'U' => 'S420', 'O' => 'Mujer']);
        $this->closed(['K' => 'HOJA-DEMO', 'L' => 'PACIENTE-DEMO', 'demo_lote' => 'DEMO-1']);
        $this->assertStringContainsString('vista=exportar&amp;completo=1', $this->get('/?vista=atenciones')->getContent());

        $default = $this->get('/?vista=exportar')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="BDAPH-azuay-piloto-sin-identificacion.xlsx"');
        $rows = $this->rows($default);
        $this->assertCount(1, $rows);
        $this->assertSame(['HOJA-1', 'S420', 'Mujer'], [$rows[0]['K'], $rows[0]['U'], $rows[0]['O']]);
        foreach (['L', 'N', 'H', 'T', 'AD', 'X'] as $column) {
            $this->assertSame('', $rows[0][$column], $column);
        }
        $this->assertDatabaseHas('security_events', ['event' => 'record_output', 'target' => 'exportar:azuay']);

        $complete = $this->rows($this->get('/?vista=exportar&completo=1')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="BDAPH-azuay-piloto.xlsx"'));
        $this->assertSame(['PACIENTE-X', '0102030405', 'RELATO-X', 'MEDICO-X'], [$complete[0]['L'], $complete[0]['N'], $complete[0]['T'], $complete[0]['X']]);
        $this->assertDatabaseHas('security_events', ['event' => 'record_output', 'target' => 'exportar-completo:azuay']);
    }

    public function test_demo_records_stay_out_of_the_panel_and_the_map_export(): void
    {
        $this->closed(['K' => 'HOJA-REAL', 'O' => 'Mujer', 'evento_lat' => '-2.9', 'evento_lon' => '-79.0']);
        $this->closed(['K' => 'HOJA-DEMO', 'O' => 'Hombre', 'evento_lat' => '-2.8', 'evento_lon' => '-79.1', 'demo_lote' => 'DEMO-1']);
        ['total' => $total] = dashboardRecords(DB::connection()->getPdo(), 'azuay', ['desde' => '', 'hasta' => '']);
        $this->assertSame(1, $total);
        $features = $this->get('/?vista=geojson')->assertOk()->json('features');
        $this->assertCount(1, $features);
        $this->assertSame([-79.0, -2.9], array_map('floatval', $features[0]['geometry']['coordinates']));
        $this->get('/?vista=atenciones')->assertSee('HOJA-DEMO');
    }

    public function test_reverse_geocoding_can_be_turned_off_and_sends_rounded_coordinates(): void
    {
        $point = ['_token' => csrf_token(), 'lat' => '-2.897654', 'lon' => '-79.004321'];
        config(['maps.reverse_geocoding' => false]);
        $this->post('/?vista=direccion', $point)->assertOk()->assertJson(['direccion' => '']);

        // Con la dirección en caché para la consulta redondeada a 3 decimales, el servidor no consulta al proveedor.
        config(['maps.reverse_geocoding' => true, 'maps.reverse_precision' => 3]);
        $query = http_build_query(['format' => 'jsonv2', 'lat' => '-2.898', 'lon' => '-79.004', 'zoom' => 17, 'addressdetails' => 1, 'accept-language' => 'es'], '', '&', PHP_QUERY_RFC3986);
        DB::table('geocodificacion')->insert(['clave' => hash('sha256', 'https://nominatim.openstreetmap.org/reverse?'.$query), 'direccion' => 'Calle Redondeada, Cuenca']);
        $this->post('/?vista=direccion', $point)->assertOk()->assertJson(['direccion' => 'Calle Redondeada, Cuenca']);
    }
}

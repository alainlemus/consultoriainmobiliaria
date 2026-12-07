<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\Contacto;
use App\Models\Simulacion;
use App\Models\User;
use App\Services\Simulador\CalculadoraFovissste;
use App\Services\Simulador\LectorTalon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Simulador FOVISSSTE como la SOFOM: sueldo base desde los 5 seguros del talón
 * (÷ 0.10625), pago máximo del 35 % (30 % nómina + 5 % subcuenta), tope oficial.
 * Los importes del talón de prueba son los de un talón ISSSTE real (anonimizado).
 */
class SimuladorFovisssteTest extends TestCase
{
    use RefreshDatabase;

    private const SEGUROS_TALON = ['retiro' => 718.96, 'salud_activo' => 322.80, 'salud_pensionados' => 73.36, 'invalidez' => 73.36, 'servicios' => 58.69];

    private User $asesor;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('asesor', 'web');
        Role::findOrCreate('super_admin', 'web');
        $this->asesor = User::factory()->create(['activo' => true]);
        $this->asesor->assignRole('asesor');
        Configuracion::set('uma_diaria', 117.31);
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_sueldo_base_igual_que_la_hoja_de_la_sofom(): void
    {
        $r = CalculadoraFovissste::sueldoBaseDePlaza(self::SEGUROS_TALON);

        $this->assertSame(1247.17, $r['suma_seguros']);
        $this->assertEqualsWithDelta(11738.07, $r['sueldo_base_quincenal'], 0.01);
        $this->assertFalse($r['revisar']);
    }

    public function test_si_un_seguro_esta_mal_capturado_avisa(): void
    {
        $mal = [...self::SEGUROS_TALON, 'retiro' => 71.89]; // le faltó un dígito
        $this->assertTrue(CalculadoraFovissste::sueldoBaseDePlaza($mal)['revisar']);
    }

    public function test_activo_paga_35_por_ciento_y_suma_plazas(): void
    {
        $r = (new CalculadoraFovissste())->calcular([
            'modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazo' => 30, 'subcuenta' => 150000,
            'plazas' => [self::SEGUROS_TALON, self::SEGUROS_TALON],
        ]);

        $this->assertEqualsWithDelta(23476.14 * 2, $r['sueldo_base_mensual'], 0.05);
        $this->assertEqualsWithDelta(8216.65 * 2, $r['pago_maximo_mensual'], 0.05);
        $this->assertSame(35, $r['porcentaje_pago']);
        $this->assertLessThanOrEqual($r['tope'], $r['monto_credito']);
        $this->assertEqualsWithDelta($r['monto_credito'] + 150000, $r['valor_vivienda'], 0.01);
    }

    public function test_una_plaza_monto_por_capacidad_a_4_por_ciento_30_anos(): void
    {
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazo' => 30, 'plazas' => [self::SEGUROS_TALON]]);

        // 8,216.65 al mes, 360 meses, 4 % anual → valor presente ≈ 1,721,000
        $this->assertEqualsWithDelta(1721000, $r['monto_por_capacidad'], 2000);
        $this->assertSame($r['monto_por_capacidad'], $r['monto_credito']);           // no llega al tope de 520 UMA
        $this->assertEqualsWithDelta(8216.65, $r['mensualidad'], 0.05);
    }

    public function test_tope_520_uma_y_tope_en_pesos(): void
    {
        $alto = ['modalidad' => 'activo', 'sueldo_base_mensual' => 200000, 'tasa' => 4, 'plazo' => 30];
        $uma   = (new CalculadoraFovissste())->calcular([...$alto, 'esquema' => 'uma']);
        $pesos = (new CalculadoraFovissste())->calcular([...$alto, 'esquema' => 'pesos', 'tasa' => 10]);

        $this->assertTrue($uma['llego_al_tope']);
        $this->assertEqualsWithDelta(520 * round(117.31 * 30.4, 2), $uma['monto_credito'], 0.05);
        $this->assertEquals(1405090, $pesos['monto_credito']);
    }

    public function test_pensionado_paga_20_por_ciento_de_la_pension(): void
    {
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'pensionado', 'esquema' => 'uma', 'pension_mensual' => 20000, 'tasa' => 4, 'plazo' => 20]);

        $this->assertSame(20, $r['porcentaje_pago']);
        $this->assertEquals(4000, $r['pago_maximo_mensual']);
    }

    public function test_tasa_fuera_del_rango_oficial_y_edad_avisan(): void
    {
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 9, 'plazo' => 30, 'edad' => 55, 'sueldo_base_mensual' => 20000]);

        $this->assertCount(2, $r['avisos']);
    }

    public function test_lector_de_talon_saca_los_5_seguros_del_texto(): void
    {
        $texto = "Quincena: 20 PERCEPCIONES 107 SUELDO BASE \$10,500.50 DEDUCCIONES 204B ISSSTE SEGURO DE INVALIDEZ Y VIDA \$73.36 "
            . "204A ISSSTE SEGURO DE RETIRO, CESANTIA EN EDAD AVANZADA Y VEJEZ \$718.96 202A ISSSTE SEGURO DE SALUD TRABAJADORES EN ACTIVO Y \$322.80 "
            . "202B ISSSTE SEGURO DE SALUD TRABAJADORES PENSIONADOS Y \$73.36 204C ISSSTE SERVICIOS SOCIALES Y CULTURALES \$58.69 203 ISSSTE PRESTAMO PERSONAL \$3,351.66";

        $t = app(LectorTalon::class)->leerTexto($texto);

        $this->assertSame(self::SEGUROS_TALON, $t['seguros']);
        $this->assertTrue($t['completo']);
        $this->assertSame('20', $t['quincena']);
        $this->assertNull(app(LectorTalon::class)->leerTexto('Acta de nacimiento sin seguros'));
    }

    public function test_api_calcula_guarda_y_liga_a_un_prospecto(): void
    {
        Sanctum::actingAs($this->asesor);
        $contacto = Contacto::create(['nombre' => 'María', 'asesor_id' => $this->asesor->id]);
        $entrada  = ['modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazo' => 30, 'plazas' => [self::SEGUROS_TALON]];

        $this->postJson('/api/v1/simulador/calcular', $entrada)->assertOk()
            ->assertJsonPath('data.porcentaje_pago', 35);
        $this->assertSame(0, Simulacion::count()); // calcular no guarda

        // Guardar suelta (desde el inicio) y luego ligarla
        $id = $this->postJson('/api/v1/simulaciones', $entrada)->assertCreated()->json('data.id');
        $this->assertNull(Simulacion::find($id)->contacto_id);

        $this->putJson("/api/v1/simulaciones/{$id}/prospecto", ['contacto_id' => $contacto->id])->assertOk()
            ->assertJsonPath('data.contacto_nombre', 'María');

        $this->getJson("/api/v1/contactos/{$contacto->id}/simulaciones")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/contactos/{$contacto->id}")->assertOk()
            ->assertJsonPath('data.ultima_simulacion.id', $id);
    }

    public function test_no_se_puede_ligar_a_un_prospecto_de_otro_asesor(): void
    {
        $otro = User::factory()->create(['activo' => true]);
        $otro->assignRole('asesor');
        $ajeno = Contacto::create(['nombre' => 'Ajeno', 'asesor_id' => $otro->id]);

        Sanctum::actingAs($this->asesor);
        $this->postJson('/api/v1/simulaciones', ['modalidad' => 'activo', 'esquema' => 'uma', 'sueldo_base_mensual' => 20000, 'contacto_id' => $ajeno->id])
            ->assertForbidden();
    }

    public function test_el_panel_muestra_las_simulaciones_en_la_ficha_del_prospecto(): void
    {
        $admin = User::factory()->create(['activo' => true]);
        $admin->assignRole('super_admin');
        $contacto = Contacto::create(['nombre' => 'María', 'asesor_id' => $this->asesor->id]);
        $entrada  = ['modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazo' => 30, 'plazas' => [self::SEGUROS_TALON]];
        $r = (new CalculadoraFovissste())->calcular($entrada);
        Simulacion::create([
            'user_id' => $this->asesor->id, 'contacto_id' => $contacto->id, 'modalidad' => 'activo', 'esquema' => 'uma',
            'entrada' => $entrada, 'resultado' => $r, 'sueldo_base_mensual' => $r['sueldo_base_mensual'], 'monto_credito' => $r['monto_credito'],
        ]);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Filament\Resources\ContactoResource\RelationManagers\SimulacionesRelationManager::class, [
                'ownerRecord' => $contacto,
                'pageClass'   => \App\Filament\Resources\ContactoResource\Pages\ViewContacto::class,
            ])
            ->assertSuccessful()
            ->assertSee('Simulaciones de crédito')
            ->assertCanSeeTableRecords(Simulacion::all())
            ->assertSee('1.721.069,49')
            ->mountTableAction('detalle', Simulacion::first())
            ->assertHasNoErrors();

        // Contenido del modal «Ver detalle»: los seguros capturados y el pago máximo
        $html = view('filament.simulacion-detalle', ['sim' => Simulacion::first(), 'seguros' => CalculadoraFovissste::SEGUROS])->render();
        $this->assertStringContainsString('204A Seguro de retiro', $html);
        $this->assertStringContainsString('$718.96', $html);
        $this->assertStringContainsString('Pago máximo (35 %)', $html);
    }

    public function test_sin_seguros_ni_sueldo_pide_datos(): void
    {
        Sanctum::actingAs($this->asesor);
        $this->postJson('/api/v1/simulador/calcular', ['modalidad' => 'activo', 'esquema' => 'uma'])
            ->assertStatus(422)->assertJsonValidationErrors('plazas');
    }
}

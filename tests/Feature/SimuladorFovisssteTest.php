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

    public function test_activo_descuenta_30_por_ciento_en_cada_plaza_y_las_suma(): void
    {
        $r = (new CalculadoraFovissste())->calcular([
            'modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazo' => 30, 'subcuenta' => 150000,
            'plazas' => [self::SEGUROS_TALON, self::SEGUROS_TALON],
        ]);

        $this->assertEqualsWithDelta(23476.14 * 2, $r['sueldo_base_mensual'], 0.05);
        // SOFOM: 30 % al trabajador en cada plaza; la dependencia aporta 5 % más
        $this->assertEqualsWithDelta(7042.84 * 2, $r['pago_maximo_mensual'], 0.05);
        $this->assertEqualsWithDelta(1173.81 * 2, $r['aportacion_dependencia_mensual'], 0.05);
        $this->assertEquals(30, $r['porcentaje_pago']);
        $this->assertEqualsWithDelta(3521.42, $r['plazas'][0]['descuento_quincenal'], 0.01);
        $this->assertLessThanOrEqual($r['tope'], $r['monto_credito']);
        $this->assertEqualsWithDelta($r['monto_credito'] + 150000, $r['valor_vivienda'], 0.01);
    }

    public function test_una_plaza_monto_por_capacidad_a_4_por_ciento_30_anos(): void
    {
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazo' => 30, 'plazas' => [self::SEGUROS_TALON]]);

        // Amortiza con 30 % del trabajador + 5 % de la dependencia = 8,216.65 al mes, 360 meses, 4 % → ≈ 1,721,000
        $this->assertEqualsWithDelta(1721000, $r['monto_por_capacidad'], 2000);
        $this->assertSame($r['monto_por_capacidad'], $r['monto_credito']);           // no llega al tope de 520 UMA
        $this->assertEqualsWithDelta(8216.65, $r['amortizacion_mensual'], 0.05);
        $this->assertEqualsWithDelta(7042.84, $r['mensualidad'], 0.05);               // lo que le descuentan al trabajador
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
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'pensionado', 'esquema' => 'uma', 'pension_mensual' => 20000, 'tasa' => 4]);

        $this->assertEquals(20, $r['porcentaje_pago']);
        $this->assertEquals(4000, $r['pago_maximo_mensual']);
        $this->assertSame(20, $r['plazo_anios']); // SOFOM: pensionados a 20 años
    }

    public function test_tasa_fuera_de_rango_avisa_y_activos_no_tienen_limite_de_edad(): void
    {
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 9, 'plazo' => 30, 'edad' => 68, 'sueldo_base_mensual' => 20000]);

        $this->assertCount(1, $r['avisos']);
        $this->assertStringContainsString('va de 2 % a 6 %', $r['avisos'][0]);
    }

    public function test_programa_mujeres_sugiere_3_5_por_ciento(): void
    {
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'activo', 'esquema' => 'uma', 'programa' => 'mujeres', 'sueldo_base_mensual' => 20000]);

        $this->assertEquals(3.5, $r['tasa_anual']);
        $this->assertSame('mujeres', $r['programa']);
        $this->assertSame([], $r['avisos']);
    }

    public function test_liquidez_se_revisa_en_cada_plaza(): void
    {
        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'activo', 'esquema' => 'uma', 'plazas' => [
            [...self::SEGUROS_TALON, 'neto' => 11436.18],  // le alcanza: descuento 3,521.42
            [...self::SEGUROS_TALON, 'neto' => 2000],      // no le alcanza
        ]]);

        $this->assertTrue($r['plazas'][0]['alcanza']);
        $this->assertFalse($r['plazas'][1]['alcanza']);
        $this->assertFalse($r['liquidez']['alcanza']);
        $this->assertStringContainsString('Sin liquidez en la plaza 2', implode(' ', $r['avisos']));
    }

    public function test_los_parametros_se_editan_desde_el_panel(): void
    {
        Configuracion::set('simulador_descuento_nomina', 25);
        Configuracion::set('simulador_tope_pesos', 1500000);

        $r = (new CalculadoraFovissste())->calcular(['modalidad' => 'activo', 'esquema' => 'pesos', 'tasa' => 10, 'sueldo_base_mensual' => 400000]);

        $this->assertEquals(25, $r['porcentaje_pago']);
        $this->assertEquals(100000, $r['pago_maximo_mensual']);
        $this->assertEquals(1500000, $r['monto_credito']);
    }

    public function test_lector_de_talon_saca_los_5_seguros_del_texto(): void
    {
        $texto = "Quincena: 20 Periodo de Pago: 2026-10-16 al 2026-10-31 PERCEPCIONES 107 SUELDO BASE \$10,500.50 DEDUCCIONES 204B ISSSTE SEGURO DE INVALIDEZ Y VIDA \$73.36 "
            . "204A ISSSTE SEGURO DE RETIRO, CESANTIA EN EDAD AVANZADA Y VEJEZ \$718.96 202A ISSSTE SEGURO DE SALUD TRABAJADORES EN ACTIVO Y \$322.80 "
            . "202B ISSSTE SEGURO DE SALUD TRABAJADORES PENSIONADOS Y \$73.36 204C ISSSTE SERVICIOS SOCIALES Y CULTURALES \$58.69 203 ISSSTE PRESTAMO PERSONAL \$3,351.66 TOTAL DESCUENTOS \$19,341.37 IMPORTE NETO \$11,436.18";

        $t = app(LectorTalon::class)->leerTexto($texto);

        $this->assertSame(self::SEGUROS_TALON, $t['seguros']);
        $this->assertTrue($t['completo']);
        $this->assertSame('20', $t['quincena']);
        $this->assertSame('2026-10-31', $t['periodo_fin']);
        $this->assertSame(11436.18, $t['neto']);
        $this->assertNull(app(LectorTalon::class)->leerTexto('Acta de nacimiento sin seguros'));
    }

    public function test_api_calcula_guarda_y_liga_a_un_prospecto(): void
    {
        Sanctum::actingAs($this->asesor);
        $contacto = Contacto::create(['nombre' => 'María', 'asesor_id' => $this->asesor->id]);
        $entrada  = ['modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazo' => 30, 'plazas' => [self::SEGUROS_TALON]];

        $this->postJson('/api/v1/simulador/calcular', $entrada)->assertOk()
            ->assertJsonPath('data.porcentaje_pago', 30);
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
        $this->assertStringContainsString('Pago máximo (30 %)', $html);
    }

    public function test_pantalla_de_parametros_del_panel_guarda_y_solo_super_admin(): void
    {
        $admin = User::factory()->create(['activo' => true]);
        $admin->assignRole('super_admin');

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Filament\Pages\SimuladorSettings::class)
            ->assertSet('data.descuento_nomina', 30)
            ->assertSet('data.plazo_pensionados', 20)
            ->assertSet('data.tasa_mujeres_default', 3.5)
            ->set('data.descuento_nomina', 28)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(0.28, CalculadoraFovissste::parametros()['descuento_nomina']);
        $this->actingAs($this->asesor);
        $this->assertFalse(\App\Filament\Pages\SimuladorSettings::canAccess());
    }

    public function test_sin_senal_se_sincroniza_suelta_ligada_o_con_un_prospecto_nuevo(): void
    {
        Sanctum::actingAs($this->asesor);
        $existente = Contacto::create(['nombre' => 'Pedro', 'asesor_id' => $this->asesor->id]);
        $entrada   = ['modalidad' => 'activo', 'esquema' => 'uma', 'plazas' => [self::SEGUROS_TALON]];

        $res = $this->postJson('/api/v1/sync', ['operaciones' => [
            ['id_local' => 'a', 'tipo' => 'crear_simulacion', 'datos' => [...$entrada, 'contacto_id' => $existente->id]],
            ['id_local' => 'b', 'tipo' => 'crear_simulacion', 'datos' => $entrada],
            ['id_local' => 'c', 'tipo' => 'crear_contacto',   'datos' => ['nombre' => 'Lucía', 'simulacion' => $entrada]],
            ['id_local' => 'd', 'tipo' => 'crear_simulacion', 'datos' => ['modalidad' => 'activo', 'esquema' => 'uma']], // sin datos
        ]])->assertOk()->json('resultados');

        $this->assertSame(['ok', 'ok', 'ok', 'error'], array_column($res, 'estado'));
        $this->assertSame(1, Simulacion::where('contacto_id', $existente->id)->count());
        $this->assertSame(1, Simulacion::whereNull('contacto_id')->count());
        $lucia = Contacto::where('nombre', 'Lucía')->sole();
        $this->assertSame($this->asesor->id, $lucia->asesor_id);
        $this->assertEqualsWithDelta(23476.14, Simulacion::where('contacto_id', $lucia->id)->sole()->sueldo_base_mensual, 0.05);
    }

    public function test_sync_con_simulacion_invalida_no_crea_el_prospecto_y_no_se_repite(): void
    {
        Sanctum::actingAs($this->asesor);
        $op = ['id_local' => 'x1', 'tipo' => 'crear_contacto', 'datos' => ['nombre' => 'Rosa', 'simulacion' => ['modalidad' => 'activo', 'esquema' => 'uma', 'edad' => 15, 'sueldo_base_mensual' => 20000]]];

        $this->postJson('/api/v1/sync', ['operaciones' => [$op]])->assertJsonPath('resultados.0.estado', 'error');
        $this->assertSame(0, Contacto::where('nombre', 'Rosa')->count()); // antes quedaba creado y se duplicaba al reintentar

        // Lote reenviado tras un timeout: lo que ya se hizo bien no se vuelve a crear
        $ok = ['id_local' => 'x2', 'tipo' => 'crear_contacto', 'datos' => ['nombre' => 'Luis', 'simulacion' => ['modalidad' => 'activo', 'esquema' => 'uma', 'sueldo_base_mensual' => 20000]]];
        $id1 = $this->postJson('/api/v1/sync', ['operaciones' => [$ok]])->json('resultados.0.id_servidor');
        $id2 = $this->postJson('/api/v1/sync', ['operaciones' => [$ok]])->json('resultados.0.id_servidor');
        $this->assertSame($id1, $id2);
        $this->assertSame(1, Contacto::where('nombre', 'Luis')->count());
        $this->assertSame(1, Simulacion::where('contacto_id', $id1)->count());
    }

    public function test_el_servidor_recorta_el_plazo_como_la_app_y_el_neto_solo_no_basta(): void
    {
        Sanctum::actingAs($this->asesor);
        $this->postJson('/api/v1/simulador/calcular', ['modalidad' => 'activo', 'esquema' => 'uma', 'plazo' => 35, 'sueldo_base_mensual' => 20000])
            ->assertOk()->assertJsonPath('data.plazo_anios', 30);
        $this->postJson('/api/v1/simulador/calcular', ['modalidad' => 'pensionado', 'esquema' => 'uma', 'plazo' => 30, 'pension_mensual' => 20000])
            ->assertOk()->assertJsonPath('data.plazo_anios', 20);

        $this->postJson('/api/v1/simulador/calcular', ['modalidad' => 'activo', 'esquema' => 'uma', 'plazas' => [['neto' => 9000]]])
            ->assertStatus(422)->assertJsonValidationErrors('plazas');
    }

    public function test_conyugal_infonavit_fovissste_resta_escrituras_del_credito_infonavit(): void
    {
        Configuracion::set('simulador_infonavit_escrituras', 5);
        $r = (new CalculadoraFovissste())->calcular([
            'modalidad' => 'activo', 'esquema' => 'uma', 'tasa' => 4, 'plazas' => [self::SEGUROS_TALON], 'subcuenta' => 100000,
            'conyuge_infonavit_credito' => 800000, 'conyuge_infonavit_subcuenta' => 50000,
        ]);

        $this->assertEquals(40000, $r['conyugal']['escrituras']);
        $this->assertEquals(760000, $r['conyugal']['infonavit_neto']);
        $this->assertEqualsWithDelta($r['monto_credito'] + 760000, $r['conyugal']['total_creditos'], 0.01);
        $this->assertEqualsWithDelta($r['monto_credito'] + 100000 + 760000 + 50000, $r['valor_vivienda'], 0.01);
    }

    public function test_parametros_con_rangos_invalidos_no_se_guardan(): void
    {
        $admin = User::factory()->create(['activo' => true]);
        $admin->assignRole('super_admin');

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Filament\Pages\SimuladorSettings::class)
            ->set('data.tasa_uma_default', 9)   // fuera de 2–6
            ->set('data.tope_pesos', -5)
            ->call('save')
            ->assertHasErrors(['data.tasa_uma_default', 'data.tope_pesos']);

        $this->assertEquals(4, CalculadoraFovissste::parametros()['tasas']['uma']['default']);
    }

    public function test_simulacion_sin_senal_de_un_prospecto_tambien_creado_sin_senal(): void
    {
        Sanctum::actingAs($this->asesor);
        $entrada = ['modalidad' => 'activo', 'esquema' => 'uma', 'plazas' => [self::SEGUROS_TALON]];

        // Si la simulación llega antes que su prospecto, falla y se reintenta (no se pierde)
        $this->postJson('/api/v1/sync', ['operaciones' => [
            ['id_local' => 's1', 'tipo' => 'crear_simulacion', 'datos' => [...$entrada, 'contacto_local' => 'c1']],
        ]])->assertJsonPath('resultados.0.estado', 'error');

        // Mismo lote, en orden: primero el prospecto, luego la simulación
        $res = $this->postJson('/api/v1/sync', ['operaciones' => [
            ['id_local' => 'c1', 'tipo' => 'crear_contacto',   'datos' => ['nombre' => 'Ana Sin Señal']],
            ['id_local' => 's1', 'tipo' => 'crear_simulacion', 'datos' => [...$entrada, 'contacto_local' => 'c1']],
        ]])->json('resultados');

        $this->assertSame(['ok', 'ok'], array_column($res, 'estado'));
        $ana = Contacto::where('nombre', 'Ana Sin Señal')->sole();
        $this->assertSame(1, Simulacion::where('contacto_id', $ana->id)->count());

        // En un lote posterior también se encuentra
        $this->postJson('/api/v1/sync', ['operaciones' => [
            ['id_local' => 's2', 'tipo' => 'crear_simulacion', 'datos' => [...$entrada, 'contacto_local' => 'c1']],
        ]])->assertJsonPath('resultados.0.estado', 'ok');
        $this->assertSame(2, Simulacion::where('contacto_id', $ana->id)->count());
    }

    public function test_sin_seguros_ni_sueldo_pide_datos(): void
    {
        Sanctum::actingAs($this->asesor);
        $this->postJson('/api/v1/simulador/calcular', ['modalidad' => 'activo', 'esquema' => 'uma'])
            ->assertStatus(422)->assertJsonValidationErrors('plazas');
    }
}

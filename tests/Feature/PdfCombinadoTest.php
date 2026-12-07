<?php

namespace Tests\Feature;

use App\Jobs\ExtractPdfDataJob;
use App\Models\CargaPdf;
use App\Models\Contacto;
use App\Models\DocumentoRequerido;
use App\Models\Expediente;
use App\Models\User;
use App\Notifications\DocumentosPdfSubidos;
use App\Services\PdfCombinado\ClasificadorPaginas;
use App\Services\PdfCombinado\Ghostscript;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * PDF con todos los documentos del cliente: se clasifica cada página por su texto
 * (en cualquier orden), se proponen grupos con miniaturas y, al confirmar, se crea
 * un documento por grupo en el checklist. Datos de prueba ficticios.
 */
class PdfCombinadoTest extends TestCase
{
    use RefreshDatabase;

    private const CURP_TITULAR = 'PEMJ800101HHGRRN05';
    private const CURP_CONYUGE = 'LOSA820202MHGPNN07';

    private User $asesor;
    private User $admin;
    private Expediente $exp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        Notification::fake();

        Role::findOrCreate('asesor', 'web');
        Role::findOrCreate('super_admin', 'web');
        $this->admin  = User::factory()->create(['activo' => true]);
        $this->admin->assignRole('super_admin');
        $this->asesor = User::factory()->create(['activo' => true]);
        $this->asesor->assignRole('asesor');

        $tipo  = \App\Models\TipoTramite::firstOrCreate(['slug' => 'fovissste-tradicional'], ['nombre' => 'FOVISSSTE']);
        $etapa = \App\Models\EtapaTramite::firstOrCreate(['tipo_tramite_id' => $tipo->id, 'orden' => 1], ['nombre' => 'Inicio']);
        foreach ([
            'Acta de nacimiento (2026)', 'Credencial de elector INE vigente (ambos lados)', 'CURP 2026',
            'Constancia de situación fiscal SAT 2026', 'Comprobante de domicilio actual', '3 últimos talones de pago vigentes',
            'Acta de nacimiento 2026 (cónyuge FOVISSSTE)', 'Carta de autorización para consultar la información crediticia',
        ] as $i => $nombre) {
            DocumentoRequerido::create(['tipo_tramite_id' => $tipo->id, 'nombre' => $nombre, 'seccion' => 'acreditado', 'obligatorio' => true, 'orden' => $i + 1]);
        }

        $contacto  = Contacto::create(['nombre' => 'Juan Pérez', 'asesor_id' => $this->asesor->id]);
        $this->exp = Expediente::create([
            'contacto_id' => $contacto->id, 'asesor_id' => $this->asesor->id, 'tipo_tramite_id' => $tipo->id,
            'etapa_tramite_id' => $etapa->id, 'acreditado_nombre' => 'Juan Pérez', 'acreditado_curp' => self::CURP_TITULAR,
        ]);
    }

    private function requiereGhostscript(): void
    {
        if (! app(Ghostscript::class)->disponible()) {
            $this->markTestSkipped('Ghostscript no está instalado.');
        }
    }

    /** PDF de 9 páginas revueltas: talones salteados, acta del cónyuge y una página sin tipo. */
    private function pdfRevuelto(): UploadedFile
    {
        $talon = fn (int $q) => "<h3>RECIBO DE NÓMINA</h3><p>Tipo de Nómina: ORDINARIA Quincena: {$q} Periodo de Pago: 2026-10-16 al 2026-10-31</p><p>CURP " . self::CURP_TITULAR . " PERCEPCIONES 07 SUELDO 9,500.00 DEDUCCIONES PENSIONISSSTE 600.00</p>";
        $paginas = [
            $talon(20),                                                                                        // 1
            '<h2>Acta de Nacimiento</h2><p>Datos de la Persona Registrada JUAN PÉREZ CURP ' . self::CURP_TITULAR . '</p>', // 2
            $talon(21),                                                                                        // 3
            '<p>INSTITUTO NACIONAL ELECTORAL — CREDENCIAL PARA VOTAR — NOMBRE JUAN PÉREZ — DOMICILIO CONOCIDO</p>', // 4
            '<p>Constancia de la Clave Única de Registro de Población (RENAPO) ' . self::CURP_TITULAR . ' JUAN PÉREZ</p>', // 5
            '<h2>Acta de Nacimiento</h2><p>Datos de la Persona Registrada ANA LÓPEZ CURP ' . self::CURP_CONYUGE . '</p>',  // 6 cónyuge
            '<p>Autorizo expresamente a Hipotecaria Hogar a consultar mis antecedentes ante las sociedades... (texto sin palabras clave)</p>', // 7
            $talon(22),                                                                                        // 8
            '<p>COMISIÓN FEDERAL DE ELECTRICIDAD — TOTAL A PAGAR $320 — CONSUMO HISTÓRICO</p>',                // 9
        ];
        $html = '<html><body style="font-family: DejaVu Sans">' . implode('<div style="page-break-after: always"></div>', $paginas) . '</body></html>';

        $ruta = tempnam(sys_get_temp_dir(), 'pdfc') . '.pdf';
        file_put_contents($ruta, Pdf::loadHTML($html)->output());

        return new UploadedFile($ruta, 'expediente completo.pdf', 'application/pdf', null, true);
    }

    private function analizar(): array
    {
        Sanctum::actingAs($this->asesor);

        return $this->post("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado", ['archivo' => $this->pdfRevuelto()], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data');
    }

    private function grupo(array $data, string $tipo, bool $otra = false): ?array
    {
        return collect($data['grupos'])->first(fn ($g) => $g['tipo'] === $tipo && $g['otra_persona'] === $otra);
    }

    public function test_analizar_clasifica_por_contenido_sin_importar_el_orden_y_hace_miniaturas(): void
    {
        $this->requiereGhostscript();
        $data = $this->analizar();

        $this->assertSame(9, $data['total_paginas']);
        $this->assertSame([1, 3, 8], $this->grupo($data, 'talon_pago')['paginas']);
        $this->assertSame('3 últimos talones de pago vigentes', $this->grupo($data, 'talon_pago')['tipo_documento']);
        $this->assertSame([2], $this->grupo($data, 'acta_nacimiento')['paginas']);
        $this->assertSame('Acta de nacimiento (2026)', $this->grupo($data, 'acta_nacimiento')['tipo_documento']);
        $this->assertSame('Credencial de elector INE vigente (ambos lados)', $this->grupo($data, 'ine')['tipo_documento']);
        $this->assertSame('CURP 2026', $this->grupo($data, 'curp')['tipo_documento']);
        $this->assertSame('Comprobante de domicilio actual', $this->grupo($data, 'comprobante_domicilio')['tipo_documento']);

        // El acta del cónyuge no se mezcla con la del titular
        $conyuge = $this->grupo($data, 'acta_nacimiento', true);
        $this->assertSame([6], $conyuge['paginas']);
        $this->assertSame('Acta de nacimiento 2026 (cónyuge FOVISSSTE)', $conyuge['tipo_documento']);

        $this->assertSame([7], $data['sin_identificar']);
        $this->assertContains('Carta de autorización para consultar la información crediticia', array_column($data['opciones'], 'nombre'));

        // Miniatura por página, servida con URL firmada; sin firma no
        $this->assertCount(9, $data['paginas']);
        $this->get($data['paginas'][0]['miniatura_url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/api/pdf-combinado/{$data['id']}/paginas/1")->assertForbidden();

        // Aún no se crea ningún documento: falta que el asesor confirme
        $this->assertSame(0, $this->exp->documentos()->count());
    }

    public function test_confirmar_crea_un_documento_por_grupo_con_sus_paginas(): void
    {
        $this->requiereGhostscript();
        $data = $this->analizar();

        $grupos = collect($data['grupos'])->map(fn ($g) => ['tipo_documento' => $g['tipo_documento'], 'seccion' => $g['seccion'], 'paginas' => $g['paginas']])->all();
        $grupos[] = ['tipo_documento' => 'Carta de autorización para consultar la información crediticia', 'seccion' => 'acreditado', 'paginas' => [7]];

        $this->postJson("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado/{$data['id']}/confirmar", ['grupos' => $grupos])
            ->assertOk()
            // talones, acta, INE, CURP, acta del cónyuge, CFE + la carta que asignó el asesor
            ->assertJsonPath('message', 'Se guardaron 7 documentos.');

        $talones = $this->exp->documentos()->where('tipo', '3 últimos talones de pago vigentes')->sole();
        $this->assertSame('recibido', $talones->estado);
        Storage::disk('local')->assertExists($talones->ruta_archivo);
        $paginas = (new \Smalot\PdfParser\Parser())->parseFile(Storage::disk('local')->path($talones->ruta_archivo))->getPages();
        $this->assertCount(3, $paginas);
        $this->assertStringContainsString('Quincena: 22', $paginas[2]->getText());

        $this->assertTrue($this->exp->documentos()->where('tipo', 'Acta de nacimiento 2026 (cónyuge FOVISSSTE)')->exists());

        // Una sola notificación al admin y una sola lectura automática
        Notification::assertSentToTimes($this->admin, DocumentosPdfSubidos::class, 1);
        Queue::assertPushed(ExtractPdfDataJob::class, 1);

        // La carga queda cerrada y sus archivos temporales se borran
        $carga = CargaPdf::find($data['id']);
        $this->assertSame('confirmado', $carga->estado);
        Storage::disk('local')->assertMissing($carga->rutaMiniatura(1));

        $this->postJson("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado/{$data['id']}/confirmar", ['grupos' => $grupos])
            ->assertStatus(422);
    }

    public function test_confirmar_rechaza_paginas_repetidas_o_que_no_existen(): void
    {
        $this->requiereGhostscript();
        $data = $this->analizar();
        $url  = "/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado/{$data['id']}/confirmar";

        $this->postJson($url, ['grupos' => [
            ['tipo_documento' => 'INE', 'paginas' => [4]],
            ['tipo_documento' => 'CURP 2026', 'paginas' => [4, 5]],
        ]])->assertStatus(422);

        $this->postJson($url, ['grupos' => [['tipo_documento' => 'INE', 'paginas' => [99]]]])->assertStatus(422);

        $this->assertSame(0, $this->exp->documentos()->count());
    }

    public function test_si_ya_hay_uno_del_mismo_tipo_no_lo_pisa(): void
    {
        $this->requiereGhostscript();
        $this->exp->documentos()->create(['tipo' => 'CURP 2026', 'nombre' => 'CURP 2026', 'seccion' => 'acreditado', 'estado' => 'recibido', 'ruta_archivo' => 'x/curp.pdf']);
        $data = $this->analizar();

        $this->postJson("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado/{$data['id']}/confirmar", ['grupos' => [
            ['tipo_documento' => 'CURP 2026', 'seccion' => 'acreditado', 'paginas' => [5]],
        ]])->assertOk();

        $this->assertSame(['CURP 2026', 'CURP 2026 (2)'], $this->exp->documentos()->orderBy('id')->pluck('tipo')->all());
        $this->assertSame('x/curp.pdf', $this->exp->documentos()->where('tipo', 'CURP 2026')->value('ruta_archivo'));
    }

    public function test_con_google_vision_las_paginas_escaneadas_tambien_se_reconocen(): void
    {
        $this->requiereGhostscript();

        // Una página escaneada (sin texto) que Vision lee como la carta de buró
        $this->app->instance(\App\Services\VisionOcr::class, new class extends \App\Services\VisionOcr {
            public array $leidas = [];
            public function disponible(): bool { return true; }
            public function leer(array $imagenes): array
            {
                $this->leidas = array_keys($imagenes);
                return array_map(fn () => 'Autorizo a consultar mi historial ante las Sociedades de Información Crediticia', $imagenes);
            }
        });

        $html = '<html><body><h2>Acta de Nacimiento</h2><p>Datos de la Persona Registrada JUAN PÉREZ ' . self::CURP_TITULAR . '</p>'
            . '<div style="page-break-after: always"></div><div style="width:200px;height:200px;background:#999"></div></body></html>';
        $ruta = tempnam(sys_get_temp_dir(), 'pdfc') . '.pdf';
        file_put_contents($ruta, Pdf::loadHTML($html)->output());

        Sanctum::actingAs($this->asesor);
        $data = $this->post("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado",
            ['archivo' => new UploadedFile($ruta, 'escaneo.pdf', 'application/pdf', null, true)], ['Accept' => 'application/json'])
            ->assertCreated()->json('data');

        $this->assertSame([1], app(\App\Services\VisionOcr::class)->leidas); // solo la página sin texto (índice 1 = pág. 2)
        $this->assertSame([2], $this->grupo($data, 'carta_buro')['paginas']);
        $this->assertSame('Carta de autorización para consultar la información crediticia', $this->grupo($data, 'carta_buro')['tipo_documento']);
        $this->assertSame([], $data['sin_identificar']);
    }

    public function test_vision_acepta_la_credencial_como_json_o_base64(): void
    {
        $json = '{"type":"service_account","project_id":"demo"}';

        config(['services.google_vision.credentials' => $json]);
        $this->assertSame('demo', app(\App\Services\VisionOcr::class)->credenciales()['project_id']);

        config(['services.google_vision.credentials' => base64_encode($json)]);
        $this->assertSame('demo', app(\App\Services\VisionOcr::class)->credenciales()['project_id']);

        config(['services.google_vision.credentials' => '']);
        $this->assertFalse(app(\App\Services\VisionOcr::class)->disponible());
    }

    public function test_una_carga_que_se_esta_procesando_no_se_confirma_dos_veces(): void
    {
        $this->requiereGhostscript();
        $data = $this->analizar();
        CargaPdf::whereKey($data['id'])->update(['estado' => 'procesando']); // otra petición ya la tomó

        $this->postJson("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado/{$data['id']}/confirmar", ['grupos' => [
            ['tipo_documento' => 'CURP 2026', 'seccion' => 'acreditado', 'paginas' => [5]],
        ]])->assertStatus(422);
        $this->assertSame(0, $this->exp->documentos()->count());
    }

    public function test_si_ghostscript_falla_al_separar_no_quedan_archivos_ni_documentos(): void
    {
        $this->requiereGhostscript();
        $data = $this->analizar();
        $antes = count(Storage::disk('local')->allFiles("expedientes/{$this->exp->id}/docs"));

        // Página 1 bien, la «99» hace fallar a Ghostscript después de haber creado el primer PDF
        $this->app->instance(Ghostscript::class, new class extends Ghostscript {
            private int $n = 0;
            public function extraerPaginas(string $pdf, array $paginas, string $destino): void
            {
                if (++$this->n === 2) throw new \RuntimeException('Ghostscript falló');
                parent::extraerPaginas($pdf, $paginas, $destino);
            }
        });

        $this->postJson("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado/{$data['id']}/confirmar", ['grupos' => [
            ['tipo_documento' => 'CURP 2026', 'seccion' => 'acreditado', 'paginas' => [5]],
            ['tipo_documento' => 'INE', 'seccion' => 'acreditado', 'paginas' => [4]],
        ]])->assertStatus(500);

        $this->assertSame($antes, count(Storage::disk('local')->allFiles("expedientes/{$this->exp->id}/docs")));
        $this->assertSame(0, $this->exp->documentos()->count());
        $this->assertSame('analizado', CargaPdf::find($data['id'])->estado); // se puede volver a intentar
    }

    public function test_las_cargas_sin_confirmar_se_borran_al_dia_siguiente(): void
    {
        $this->requiereGhostscript();
        $data  = $this->analizar();
        $carga = CargaPdf::find($data['id']);
        Storage::disk('local')->assertExists($carga->rutaMiniatura(1));

        $this->artisan('cargas-pdf:limpiar')->assertSuccessful();
        $this->assertNotNull(CargaPdf::find($carga->id)); // aún no pasan 24 h

        $this->travel(25)->hours();
        $this->artisan('cargas-pdf:limpiar')->assertSuccessful();
        $this->assertNull(CargaPdf::find($carga->id));
        Storage::disk('local')->assertMissing($carga->rutaMiniatura(1));
    }

    public function test_acepta_secciones_del_checklist_como_tramite(): void
    {
        $this->requiereGhostscript();
        $data = $this->analizar();

        $this->postJson("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado/{$data['id']}/confirmar", ['grupos' => [
            ['tipo_documento' => 'Formato de proceso', 'seccion' => 'tramite', 'paginas' => [7]],
        ]])->assertOk();
        $this->assertSame('tramite', $this->exp->documentos()->value('seccion'));
    }

    public function test_otro_asesor_no_puede_subir_al_expediente(): void
    {
        $otro = User::factory()->create(['activo' => true]);
        $otro->assignRole('asesor');
        Sanctum::actingAs($otro);

        $this->post("/api/v1/expedientes/{$this->exp->id}/documentos/pdf-combinado", [
            'archivo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_el_clasificador_reconoce_documentos_escaneados_cuando_hay_texto(): void
    {
        $c = new ClasificadorPaginas();

        $this->assertSame('afore', $c->tipo('PENSIONISSSTE Estado de cuenta del periodo julio a septiembre, saldo de tu cuenta individual'));
        $this->assertSame('ine', $c->tipo('IDMEX1234567890<<1234 8001019H3012317MEX<03<<12345<4 PEREZ<<JUAN'));
        $this->assertSame('carta_buro', $c->tipo('Por este conducto autorizo a consultar mi historial ante las Sociedades de Información Crediticia que estime conveniente'));
        // El talón menciona PENSIONISSSTE en deducciones, pero es talón
        $this->assertSame('talon_pago', $c->tipo('Tipo de Nómina ORDINARIA Periodo de Pago 2026 PERCEPCIONES SUELDO DEDUCCIONES PENSIONISSSTE'));
        $this->assertNull($c->tipo('AnyScanner'));
    }
}

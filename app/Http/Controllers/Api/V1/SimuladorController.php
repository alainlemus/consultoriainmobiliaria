<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Contacto;
use App\Models\Simulacion;
use App\Services\Simulador\CalculadoraFovissste;
use App\Services\Simulador\LectorTalon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Simulador de crédito FOVISSSTE de la app (mismo cálculo que el panel).
 *
 *   GET  /simulador/parametros               tasas, topes y UMA vigentes
 *   POST /simulador/talon                    lee los 5 seguros ISSSTE de un talón (PDF o foto)
 *   POST /simulador/calcular                 calcula sin guardar
 *   POST /simulaciones                       calcula y guarda (opcional: ligada a un prospecto)
 *   PUT  /simulaciones/{id}/prospecto        la liga a un prospecto (existente o recién creado)
 *   GET  /contactos/{id}/simulaciones        historial del prospecto
 */
class SimuladorController extends Controller
{
    public function __construct(private CalculadoraFovissste $calculadora) {}

    public function parametros(): JsonResponse
    {
        $p   = CalculadoraFovissste::parametros();
        $uma = \App\Services\UmaService::getUmaMensual();

        return response()->json(['data' => [
            'tasas'             => $p['tasas'],
            'programas'         => $p['programas'],
            'plazo_maximo'      => $p['plazo_maximo'],
            'plazo_pensionados' => $p['plazo_pensionados'],
            'descuento_nomina'  => $p['descuento_nomina'] * 100,
            'aportacion'        => $p['aportacion'] * 100,
            'descuento_pension' => $p['descuento_pension'] * 100,
            'seguros'           => CalculadoraFovissste::SEGUROS,
            'uma_mensual'       => $uma,
            'tope_uma'          => round($p['tope_uma_veces'] * $uma, 2),
            'tope_pesos'        => $p['tope_pesos'],
            'tope_pensionados'  => round($p['tope_pensionados_veces'] * $uma, 2),
            'infonavit_escrituras' => $p['infonavit_escrituras'] * 100,
        ]]);
    }

    public function talon(Request $request, LectorTalon $lector): JsonResponse
    {
        $request->validate([
            'archivo' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,heic,webp'],
        ], ['archivo.mimes' => 'Sube el talón en PDF o foto.']);

        $talones = $lector->leerArchivo($request->file('archivo'));

        if (! $talones) {
            return response()->json([
                'message' => 'No encontramos los seguros del ISSSTE en ese archivo. Revisa que sea el talón de pago o captura los importes a mano.',
            ], 422);
        }

        // Se usa el último talón de pago (SOFOM): solo se regresa el más reciente, así la app lo aplica directo
        $ultimo = $talones[0];

        return response()->json(['data' => [[
            ...$ultimo,
            ...CalculadoraFovissste::sueldoBaseDePlaza($ultimo['seguros']),
            'talones_en_archivo' => count($talones),
        ]]]);
    }

    public function calcular(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->calculadora->calcular($this->validar($request))]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $entrada  = $this->validar($request);
        $contacto = $request->filled('contacto_id') ? $this->contacto($request, (int) $request->input('contacto_id')) : null;

        $sim = Simulacion::registrar($request->user(), $entrada, $contacto?->id);

        return response()->json(['data' => $sim->load('contacto:id,nombre', 'user:id,name')->toApiArray()], 201);
    }

    public function vincular(Request $request, int $id): JsonResponse
    {
        $sim = Simulacion::findOrFail($id);
        abort_unless($request->user()->hasRole('super_admin') || $sim->user_id === $request->user()->id, 403);

        $data     = $request->validate(['contacto_id' => ['required', 'integer']]);
        $contacto = $this->contacto($request, (int) $data['contacto_id']);
        $sim->update(['contacto_id' => $contacto->id]);

        return response()->json(['data' => $sim->load('contacto:id,nombre', 'user:id,name')->toApiArray()]);
    }

    public function delProspecto(Request $request, int $id): JsonResponse
    {
        $contacto = $this->contacto($request, $id);

        return response()->json([
            'data' => Simulacion::with('user:id,name')->where('contacto_id', $contacto->id)->latest()->limit(20)->get()
                ->map(fn (Simulacion $s) => $s->setRelation('contacto', $contacto)->toApiArray())->values(),
        ]);
    }

    // ── Internos ──────────────────────────────────────────────────────────────

    private function contacto(Request $request, int $id): Contacto
    {
        $contacto = Contacto::findOrFail($id);
        $user     = $request->user();
        abort_unless($user->hasRole('super_admin') || $contacto->asesor_id === $user->id, 403, 'No tienes permiso para ese prospecto.');

        return $contacto;
    }

    private function validar(Request $request): array
    {
        $datos = CalculadoraFovissste::validar($request->except('contacto_id'));
        $request->validate(['contacto_id' => ['nullable', 'integer']]);

        return $datos;
    }
}

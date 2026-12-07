<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Contacto;
use App\Models\Simulacion;
use App\Services\Simulador\CalculadoraFovissste;
use App\Services\Simulador\LectorTalon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
        return response()->json(['data' => [
            'tasas'          => CalculadoraFovissste::TASAS,
            'plazo_maximo'   => CalculadoraFovissste::PLAZO_MAXIMO,
            'seguros'        => CalculadoraFovissste::SEGUROS,
            'uma_mensual'    => \App\Services\UmaService::getUmaMensual(),
            'tope_uma'       => round(CalculadoraFovissste::TOPE_UMA_VECES * \App\Services\UmaService::getUmaMensual(), 2),
            'tope_pesos'     => CalculadoraFovissste::TOPE_PESOS,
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

        return response()->json(['data' => array_map(fn ($t) => [
            ...$t,
            ...CalculadoraFovissste::sueldoBaseDePlaza($t['seguros']),
        ], $talones)]);
    }

    public function calcular(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->calculadora->calcular($this->validar($request))]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $entrada  = $this->validar($request);
        $contacto = $request->filled('contacto_id') ? $this->contacto($request, (int) $request->input('contacto_id')) : null;

        $resultado = $this->calculadora->calcular($entrada);
        $sim = Simulacion::create([
            'user_id'             => $request->user()->id,
            'contacto_id'         => $contacto?->id,
            'modalidad'           => $resultado['modalidad'],
            'esquema'             => $resultado['esquema'],
            'entrada'             => $entrada,
            'resultado'           => $resultado,
            'sueldo_base_mensual' => $resultado['sueldo_base_mensual'],
            'monto_credito'       => $resultado['monto_credito'],
        ]);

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
        $data = $request->validate([
            'modalidad'                => ['required', Rule::in(['activo', 'pensionado'])],
            'esquema'                  => ['required', Rule::in(['uma', 'pesos'])],
            'plazas'                   => ['nullable', 'array', 'max:10'],
            'plazas.*.retiro'          => ['nullable', 'numeric', 'min:0'],
            'plazas.*.salud_activo'    => ['nullable', 'numeric', 'min:0'],
            'plazas.*.salud_pensionados' => ['nullable', 'numeric', 'min:0'],
            'plazas.*.invalidez'       => ['nullable', 'numeric', 'min:0'],
            'plazas.*.servicios'       => ['nullable', 'numeric', 'min:0'],
            'sueldo_base_mensual'      => ['nullable', 'numeric', 'min:0'],
            'pension_mensual'          => ['nullable', 'numeric', 'min:0', 'required_if:modalidad,pensionado'],
            'subcuenta'                => ['nullable', 'numeric', 'min:0'],
            'tasa'                     => ['nullable', 'numeric', 'min:0', 'max:30'],
            'plazo'                    => ['nullable', 'integer', 'min:1', 'max:' . CalculadoraFovissste::PLAZO_MAXIMO],
            'edad'                     => ['nullable', 'integer', 'min:18', 'max:90'],
        ], [
            'pension_mensual.required_if' => 'Escribe el monto de la pensión mensual.',
        ]);

        if ($data['modalidad'] === 'activo') {
            $haySeguros = collect($data['plazas'] ?? [])->flatten()->filter(fn ($v) => (float) $v > 0)->isNotEmpty();
            if (! $haySeguros && empty($data['sueldo_base_mensual'])) {
                abort(response()->json([
                    'message' => 'Captura los seguros del talón o el sueldo base mensual.',
                    'errors'  => ['plazas' => ['Captura los seguros del talón o el sueldo base mensual.']],
                ], 422));
            }
        }

        return $data;
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CargaPdf;
use App\Models\DocumentoExpediente;
use App\Models\Expediente;
use App\Services\PdfCombinado\SeparadorPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * El asesor sube un PDF con todos los documentos del cliente:
 *   POST .../documentos/pdf-combinado                → analiza y propone (con miniaturas)
 *   POST .../documentos/pdf-combinado/{id}/confirmar → crea un documento por grupo
 */
class PdfCombinadoController extends Controller
{
    public function __construct(private SeparadorPdfService $separador) {}

    private function expediente(Request $request, int $expedienteId): Expediente
    {
        $exp  = Expediente::findOrFail($expedienteId);
        $user = $request->user();
        abort_unless($user->hasRole('super_admin') || $exp->asesor_id === $user->id, 403);

        return $exp;
    }

    public function analizar(Request $request, int $expedienteId): JsonResponse
    {
        $exp = $this->expediente($request, $expedienteId);

        $request->validate([
            'archivo' => ['required', 'file', 'mimes:pdf', 'max:51200'],
        ], [
            'archivo.mimes' => 'Elige un archivo PDF.',
            'archivo.max'   => 'El PDF pesa más de 50 MB.',
        ]);

        $carga = $this->separador->analizar($exp, $request->file('archivo'), $request->user());

        return response()->json(['data' => $this->payload($carga, $exp)], 201);
    }

    public function confirmar(Request $request, int $expedienteId, int $cargaId): JsonResponse
    {
        $exp   = $this->expediente($request, $expedienteId);
        $carga = CargaPdf::where('expediente_id', $exp->id)->findOrFail($cargaId);

        $data = $request->validate([
            'grupos'                  => ['required', 'array', 'min:1', 'max:40'],
            'grupos.*.tipo_documento' => ['required', 'string', 'max:150'],
            // Cualquier sección del checklist del trámite (acreditado, vendedor, vivienda, tramite…)
            'grupos.*.seccion'        => ['nullable', 'string', 'max:30', 'alpha_dash'],
            'grupos.*.paginas'        => ['required', 'array', 'min:1'],
            'grupos.*.paginas.*'      => ['integer'],
        ], [
            'grupos.required' => 'Elige al menos un documento para guardar.',
        ]);

        $docs = $this->separador->confirmar($carga, $data['grupos'], $request->user());

        return response()->json([
            'message' => $docs->count() === 1 ? 'Se guardó 1 documento.' : "Se guardaron {$docs->count()} documentos.",
            'data'    => $docs->map(fn (DocumentoExpediente $d) => ['id' => $d->id, 'tipo' => $d->tipo, 'seccion' => $d->seccion])->values(),
        ]);
    }

    /** Miniatura de una página (URL firmada 2 h, sin token: la abre <Image> en la app). */
    public function miniatura(int $cargaId, int $pagina)
    {
        $carga = CargaPdf::findOrFail($cargaId);
        $ruta  = $carga->rutaMiniatura($pagina);
        abort_unless(Storage::disk('local')->exists($ruta), 404);

        return response()->file(Storage::disk('local')->path($ruta), [
            'Content-Type'  => 'image/jpeg',
            'Cache-Control' => 'private, max-age=1800',
        ]);
    }

    private function payload(CargaPdf $carga, Expediente $exp): array
    {
        $analisis = $carga->analisis;

        return [
            'id'              => $carga->id,
            'total_paginas'   => $carga->paginas,
            'paginas'         => array_map(fn ($p) => [
                ...$p,
                'miniatura_url' => URL::temporarySignedRoute('api.pdf-combinado.miniatura', now()->addHours(2), ['cargaId' => $carga->id, 'pagina' => $p['numero']]),
            ], $analisis['paginas']),
            'grupos'          => $analisis['grupos'],
            'sin_identificar' => $analisis['sin_identificar'],
            'opciones'        => $this->separador->opciones($exp),
        ];
    }
}

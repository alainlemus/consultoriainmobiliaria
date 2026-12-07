<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Contacto;
use App\Models\Expediente;
use App\Models\Simulacion;
use App\Services\Simulador\CalculadoraFovissste;
use App\Models\Ubicacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SyncController extends Controller
{
    /**
     * POST /api/v1/sync
     * Procesa un lote de operaciones generadas offline en la app.
     *
     * Body: { "operaciones": [ { id_local, tipo, datos, timestamp } ] }
     */
    public function batch(Request $request): JsonResponse
    {
        $request->validate([
            'operaciones'              => ['required', 'array', 'min:1', 'max:100'],
            'operaciones.*.id_local'   => ['required', 'string'],
            'operaciones.*.tipo'       => ['required', 'string'],
            'operaciones.*.datos'      => ['nullable', 'array'],
            'operaciones.*.timestamp'  => ['nullable', 'string'],
        ]);

        $user       = $request->user();
        $resultados = [];

        foreach ($request->operaciones as $op) {
            $resultados[] = $this->procesarOperacion($user, $op);
        }

        return response()->json(['resultados' => $resultados]);
    }

    private function procesarOperacion($user, array $op): array
    {
        $idLocal = $op['id_local'];
        $tipo    = $op['tipo'];
        $datos   = $op['datos'] ?? [];

        // Si la respuesta de un lote se perdió (timeout con 2G), la app reenvía la cola:
        // lo que ya se procesó bien se contesta igual sin volver a crearlo.
        $claveYaHecha = "sync-ok:{$user->id}:{$idLocal}";
        if ($previo = \Illuminate\Support\Facades\Cache::get($claveYaHecha)) {
            return $previo;
        }

        try {
            $idServidor = match ($tipo) {
                'crear_contacto'      => $this->crearContacto($user, $datos),
                'actualizar_contacto' => $this->actualizarContacto($user, $datos),
                'crear_expediente'    => $this->crearExpediente($user, $datos),
                'actualizar_expediente' => $this->actualizarExpediente($user, $datos),
                'registrar_ubicacion' => $this->registrarUbicacion($user, $datos),
                'crear_simulacion'    => $this->crearSimulacion($user, $datos),
                default               => throw new \InvalidArgumentException("Tipo desconocido: {$tipo}"),
            };

            $resultado = [
                'id_local'    => $idLocal,
                'estado'      => 'ok',
                'id_servidor' => $idServidor,
            ];
            \Illuminate\Support\Facades\Cache::put($claveYaHecha, $resultado, now()->addDays(14));

            return $resultado;
        } catch (\Throwable $e) {
            return [
                'id_local' => $idLocal,
                'estado'   => 'error',
                'mensaje'  => $e->getMessage(),
            ];
        }
    }

    private function crearContacto($user, array $datos): int
    {
        // La simulación se valida ANTES de crear el prospecto: si no es válida no se crea nada
        // (antes quedaba el prospecto creado, la operación marcaba error y la app la reintentaba)
        $simulacion = (! empty($datos['simulacion']) && is_array($datos['simulacion']))
            ? CalculadoraFovissste::validar($datos['simulacion'])
            : null;

        return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $datos, $simulacion) {
        $contacto = Contacto::create([
            // Datos básicos
            'nombre'                  => $datos['nombre']           ?? '',
            'telefono'                => $datos['telefono']         ?? null,
            'email'                   => $datos['email']            ?? null,
            'curp'                    => isset($datos['curp']) ? strtoupper($datos['curp']) : null,
            'nss'                     => $datos['nss']              ?? null,
            'notas'                   => $datos['notas']            ?? null,
            'estado_prospecto'        => $datos['estado_prospecto'] ?? 'nuevo',
            'servicio'                => isset($datos['servicio'])  ? strtoupper($datos['servicio']) : null,
            // Origen — siempre app_movil para operaciones sync
            'origen'                  => $datos['origen']           ?? 'app_movil',
            // Asesor asignado
            'asesor_id'               => $user->id,
            // Escuela vinculada (maestros FOVISSSTE)
            'escuela_id'              => $datos['escuela_id']       ?? null,
            // Precalificación FOVISSSTE / INFONAVIT
            'estado_uso_credito'      => $datos['estado_uso_credito']      ?? null,
            'municipio_uso_credito'   => $datos['municipio_uso_credito']   ?? null,
            'estado_residencia'       => $datos['estado_residencia']       ?? null,
            'regimen_pensionario'     => $datos['regimen_pensionario']     ?? null,
            'tiene_discapacidad'      => $datos['tiene_discapacidad']      ?? false,
        ]);

        // Prospecto creado sin señal desde el simulador: la simulación viaja con él
        if ($simulacion) {
            Simulacion::registrar($user, $simulacion, $contacto->id);
        }

        return $contacto->id;
        });
    }

    /**
     * Simulación guardada sin señal: suelta, ligada a un prospecto que ya existía
     * (contacto_id) o a uno que también se creó sin señal (contacto_local = su id_local).
     */
    private function crearSimulacion($user, array $datos): int
    {
        $contactoId = isset($datos['contacto_id']) ? (int) $datos['contacto_id'] : null;

        // Prospecto creado sin señal: su operación se procesa antes (mismo lote o uno anterior)
        // y el servidor recuerda qué id le tocó. Si aún no llega, error y la app reintenta.
        if (! $contactoId && ! empty($datos['contacto_local'])) {
            $previo = \Illuminate\Support\Facades\Cache::get("sync-ok:{$user->id}:{$datos['contacto_local']}");
            if (! $previo || empty($previo['id_servidor'])) {
                throw new \RuntimeException('El prospecto de esta simulación aún no se sube; se reintentará.');
            }
            $contactoId = (int) $previo['id_servidor'];
        }
        if ($contactoId) {
            $contacto = Contacto::findOrFail($contactoId);
            if (! $user->hasRole('super_admin') && $contacto->asesor_id !== $user->id) {
                throw new \RuntimeException('Sin permisos sobre ese prospecto.');
            }
        }

        return Simulacion::registrar($user, CalculadoraFovissste::validar(collect($datos)->except(['contacto_id', 'contacto_local'])->all()), $contactoId)->id;
    }

    private function actualizarContacto($user, array $datos): int
    {
        $contacto = Contacto::findOrFail($datos['id']);
        if (! $user->hasRole('super_admin') && $contacto->asesor_id !== $user->id) {
            throw new \RuntimeException('Sin permisos.');
        }
        $contacto->update(collect($datos)->except(['id', 'asesor_id'])->toArray());
        return $contacto->id;
    }

    private function crearExpediente($user, array $datos): int
    {
        // Mismo comportamiento que la API: un prospecto tiene un solo expediente abierto
        [$exp] = app(\App\Services\ExpedienteInicioService::class)->iniciar($user, [
            'contacto_id'     => $datos['contacto_id'],
            'tipo_tramite_id' => $datos['tipo_tramite_id'],
            'estado'          => $datos['estado'] ?? 'en_proceso',
            'monto_credito'   => $datos['monto_credito'] ?? null,
            'notas_internas'  => $datos['notas'] ?? null,
        ]);
        return $exp->id;
    }

    private function actualizarExpediente($user, array $datos): int
    {
        $exp = Expediente::findOrFail($datos['id']);
        if (! $user->hasRole('super_admin') && $exp->asesor_id !== $user->id) {
            throw new \RuntimeException('Sin permisos.');
        }
        $exp->update(collect($datos)->except(['id', 'asesor_id'])->toArray());
        return $exp->id;
    }

    private function registrarUbicacion($user, array $datos): int
    {
        $ubicacion = Ubicacion::create([
            'user_id'      => $user->id,
            'contacto_id'  => $datos['contacto_id']  ?? null,
            'latitud'      => $datos['latitud']       ?? null,
            'longitud'     => $datos['longitud']      ?? null,
            'tipo'         => $datos['tipo']          ?? 'visita_cliente',
            'semaforo'     => $datos['tipo'] === 'escuela' ? 'amarillo' : 'amarillo',
            'nombre_lugar' => $datos['nombre_lugar']  ?? null,
            'direccion'    => $datos['direccion']     ?? null,
            'municipio'    => $datos['municipio']     ?? null,
            'estado'       => $datos['estado']        ?? null,
            'notas'        => $datos['notas']         ?? null,
            'visitado_en'  => $datos['visitado_en']   ?? now(),
        ]);
        return $ubicacion->id;
    }
}

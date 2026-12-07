<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nuevo documento requerido en todos los trámites FOVISSSTE e INFONAVIT:
 * la carta con la que el acreditado autoriza consultar su información crediticia.
 */
return new class extends Migration
{
    public const NOMBRE = 'Carta de autorización para consultar la información crediticia';

    public function up(): void
    {
        $tipos = DB::table('tipo_tramites')
            ->where(fn ($q) => $q->where('slug', 'like', 'fovissste%')
                ->orWhere('slug', 'like', 'infonavit%')
                ->orWhere('slug', 'cofinavit'))
            ->pluck('id');

        foreach ($tipos as $tipoId) {
            $existe = DB::table('documento_requeridos')
                ->where('tipo_tramite_id', $tipoId)->where('seccion', 'acreditado')->where('nombre', self::NOMBRE)->exists();
            if ($existe) continue;

            $orden = (int) DB::table('documento_requeridos')
                ->where('tipo_tramite_id', $tipoId)->where('seccion', 'acreditado')->max('orden');

            DB::table('documento_requeridos')->insert([
                'tipo_tramite_id' => $tipoId,
                'nombre'          => self::NOMBRE,
                'seccion'         => 'acreditado',
                'obligatorio'     => true,
                'orden'           => $orden + 1,
                'descripcion'     => 'Firmada por el acreditado (buró de crédito)',
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('documento_requeridos')->where('nombre', self::NOMBRE)->delete();
    }
};

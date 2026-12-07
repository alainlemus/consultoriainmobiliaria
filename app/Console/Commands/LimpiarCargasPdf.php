<?php

namespace App\Console\Commands;

use App\Models\CargaPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Borra los PDF con varios documentos que se analizaron pero nunca se confirmaron
 * (el asesor salió de la pantalla), con sus miniaturas. Los confirmados ya no tienen
 * archivos temporales: cada documento quedó con su propio PDF en el expediente.
 */
class LimpiarCargasPdf extends Command
{
    protected $signature = 'cargas-pdf:limpiar {--horas=24 : Antigüedad mínima de la carga sin confirmar}';

    protected $description = 'Borra los PDF con varios documentos que no se confirmaron';

    public function handle(): int
    {
        $limite = now()->subHours((int) $this->option('horas'));
        $total  = 0;

        CargaPdf::whereIn('estado', ['analizado', 'procesando'])
            ->where('updated_at', '<', $limite)
            ->each(function (CargaPdf $carga) use (&$total) {
                Storage::disk('local')->deleteDirectory($carga->carpeta());
                $carga->delete();
                $total++;
            });

        $this->info("Cargas sin confirmar borradas: {$total}");

        return self::SUCCESS;
    }
}

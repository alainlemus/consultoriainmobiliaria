<?php

namespace App\Console\Commands;

use App\Models\Anuncio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Borra del disco las fotos de los anuncios con más de N meses de colocados para no
 * llenar el servidor. El anuncio se queda como histórico (ubicación, tipo, asesor y
 * fechas), se marca como retirado y se anota cuándo se depuraron sus fotos.
 * Las fotos de ubicaciones de prospectos NO se tocan.
 */
class DepurarFotosAnuncios extends Command
{
    protected $signature = 'anuncios:depurar-fotos
                            {--meses= : Meses de vida de las fotos (por defecto, lo configurado en el panel)}
                            {--dry-run : Solo dice qué borraría y cuánto espacio liberaría}';

    protected $description = 'Borra las fotos de los anuncios viejos y deja el anuncio como histórico';

    private const DISK = 'local';

    public function handle(): int
    {
        $meses = (int) ($this->option('meses') ?? Anuncio::mesesVidaFotos());
        $dryRun = (bool) $this->option('dry-run');

        if ($meses < 1) {
            $this->info('Depuración de fotos de anuncios desactivada (0 meses).');

            return self::SUCCESS;
        }

        $disco = Storage::disk(self::DISK);
        $anuncios = 0;
        $fotos = 0;
        $bytes = 0;

        Anuncio::paraDepurarFotos($meses)->with('fotos')->chunkById(100, function ($lote) use ($disco, $dryRun, &$anuncios, &$fotos, &$bytes) {
            foreach ($lote as $anuncio) {
                $rutas = $anuncio->fotos->flatMap(fn ($f) => [$f->ruta, $f->ruta_thumb])->filter()->unique();

                foreach ($rutas as $ruta) {
                    if ($disco->exists($ruta)) {
                        $bytes += $disco->size($ruta);
                    }
                }
                $anuncios++;
                $fotos += $anuncio->fotos->count();

                if ($dryRun) {
                    continue;
                }

                $disco->delete($rutas->all());
                $anuncio->fotos()->delete();

                $carpeta = "anuncios/{$anuncio->id}/fotos";
                if ($disco->exists($carpeta) && ! $disco->allFiles($carpeta)) {
                    $disco->deleteDirectory("anuncios/{$anuncio->id}");
                }

                $anuncio->update(['fotos_depuradas_en' => now(), 'estado' => 'retirado']);
            }
        });

        $espacio = round($bytes / 1024 / 1024, 1).' MB';
        $this->info(($dryRun ? '[Prueba] Se depurarían' : 'Depurados').": {$anuncios} anuncios, {$fotos} fotos, {$espacio} (más de {$meses} meses).");

        return self::SUCCESS;
    }
}

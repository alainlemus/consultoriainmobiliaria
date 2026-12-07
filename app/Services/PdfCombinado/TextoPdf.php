<?php

namespace App\Services\PdfCombinado;

use App\Services\VisionOcr;
use Illuminate\Support\Str;

/**
 * Texto de cada página de un PDF (o de una foto). Las páginas con texto digital
 * se leen gratis; las escaneadas se convierten en imagen y se leen con Google
 * Vision si está configurado (si no, se quedan vacías).
 */
class TextoPdf
{
    public function __construct(
        private Ghostscript $gs,
        private VisionOcr $ocr,
    ) {}

    /** @return array<int, string> texto por página (índice 0 = página 1); [] si no se pudo abrir */
    public function paginas(string $rutaPdf, ?int $maxPaginas = null): array
    {
        try {
            $pdf    = (new \Smalot\PdfParser\Parser())->parseFile($rutaPdf);
            $textos = array_map(fn ($pagina) => (string) $pagina->getText(), $pdf->getPages());
        } catch (\Throwable $e) {
            report($e);

            return [];
        }

        if ($maxPaginas !== null && count($textos) > $maxPaginas) {
            return $textos; // quien llama decide qué hacer; no gastamos OCR de más
        }

        return $this->completarConOcr($rutaPdf, $textos);
    }

    /** Texto de una foto (JPG/PNG/HEIC) con Google Vision; '' si no está configurado. */
    public function imagen(string $rutaImagen): string
    {
        if (! $this->ocr->disponible()) return '';

        $contenido = (string) file_get_contents($rutaImagen);

        // HEIC del iPhone: Vision no lo acepta, se pasa a JPG
        $mime = mime_content_type($rutaImagen) ?: '';
        if (str_contains($mime, 'heic') || str_contains($mime, 'heif')) {
            if (! class_exists(\Imagick::class)) return '';
            try {
                $im = new \Imagick($rutaImagen);
                $im->setImageFormat('jpeg');
                $contenido = $im->getImageBlob();
                $im->clear();
            } catch (\Throwable $e) {
                report($e);

                return '';
            }
        }

        return $this->ocr->leer(['img' => $contenido])['img'] ?? '';
    }

    /** Páginas sin texto (escaneos): imagen → Google Vision. Sin Vision quedan como están. */
    private function completarConOcr(string $pdf, array $textos): array
    {
        $vacias = array_keys(array_filter($textos, fn ($t) => mb_strlen(ClasificadorPaginas::normalizar($t)) < 20));
        if (! $vacias || ! $this->ocr->disponible() || ! $this->gs->disponible()) return $textos;

        $tmp = sys_get_temp_dir() . '/ocr_' . Str::random(10);
        @mkdir($tmp, 0700, true);
        $imagenes = [];

        try {
            // Todas las páginas escaneadas a imagen con una sola llamada a Ghostscript
            foreach ($this->gs->paginasParaOcr($pdf, array_map(fn ($i) => $i + 1, $vacias), $tmp) as $pagina => $png) {
                $imagenes[$pagina - 1] = file_get_contents($png);
            }

            foreach ($this->ocr->leer($imagenes) as $i => $texto) {
                if (trim($texto) !== '') $textos[$i] = $texto;
            }
        } catch (\Throwable $e) {
            report($e);
        } finally {
            array_map('unlink', glob("{$tmp}/*") ?: []);
            @rmdir($tmp);
        }

        return $textos;
    }
}

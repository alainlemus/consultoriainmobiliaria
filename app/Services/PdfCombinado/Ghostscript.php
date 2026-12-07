<?php

namespace App\Services\PdfCombinado;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Lo poco que necesitamos de Ghostscript: miniaturas de cada página y un PDF
 * nuevo con solo ciertas páginas. En producción viene en la imagen de Docker.
 */
class Ghostscript
{
    public function binario(): ?string
    {
        $configurado = config('services.ghostscript.bin');
        if ($configurado) return $configurado;

        foreach (['/usr/bin/gs', '/usr/local/bin/gs', '/opt/homebrew/bin/gs'] as $ruta) {
            if (is_executable($ruta)) return $ruta;
        }

        return null;
    }

    public function disponible(): bool
    {
        return $this->binario() !== null;
    }

    /** Una miniatura JPG por página en $carpeta: p1.jpg, p2.jpg… */
    public function miniaturas(string $pdf, string $carpeta, int $dpi = 72): void
    {
        $this->correr([
            '-sDEVICE=jpeg', "-r{$dpi}", '-dJPEGQ=70',
            '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4',
            '-o', rtrim($carpeta, '/') . '/p%d.jpg',
            $pdf,
        ]);
    }

    /** PNG en escala de grises de una página, con resolución suficiente para leer el texto (OCR). */
    public function paginaParaOcr(string $pdf, int $pagina, string $destino, int $dpi = 150): void
    {
        $this->correr([
            '-sDEVICE=pnggray', "-r{$dpi}",
            '-sPageList=' . $pagina,
            '-o', $destino,
            $pdf,
        ]);
    }

    /** PDF nuevo con las páginas indicadas (en orden ascendente). */
    public function extraerPaginas(string $pdf, array $paginas, string $destino): void
    {
        $paginas = array_values(array_unique(array_map('intval', $paginas)));
        sort($paginas);

        $this->correr([
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.6',
            '-sPageList=' . implode(',', $paginas),
            '-o', $destino,
            $pdf,
        ]);

        if (! is_file($destino) || filesize($destino) === 0) {
            throw new RuntimeException('No se pudo generar el PDF con las páginas ' . implode(',', $paginas) . '.');
        }
    }

    private function correr(array $argumentos): void
    {
        $gs = $this->binario();
        if (! $gs) {
            throw new RuntimeException('Ghostscript no está instalado en el servidor.');
        }

        $resultado = Process::timeout(120)->run([$gs, '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', ...$argumentos]);

        if ($resultado->failed()) {
            throw new RuntimeException('Ghostscript falló: ' . mb_substr($resultado->errorOutput() ?: $resultado->output(), 0, 300));
        }
    }
}

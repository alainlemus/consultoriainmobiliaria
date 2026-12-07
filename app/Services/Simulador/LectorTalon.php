<?php

namespace App\Services\Simulador;

use App\Services\PdfCombinado\ClasificadorPaginas;
use App\Services\PdfCombinado\TextoPdf;
use Illuminate\Http\UploadedFile;

/**
 * Saca de un talón de pago ISSSTE los 5 seguros con los que la SOFOM calcula el
 * sueldo base (ver CalculadoraFovissste). Acepta PDF (con texto o escaneado) y fotos.
 * Cada página con seguros cuenta como un talón (p. ej. 3 quincenas en un PDF).
 */
class LectorTalon
{
    /** Concepto => [clave del talón, palabras del renglón]. */
    private const CONCEPTOS = [
        'retiro'            => ['204A', 'SEGURO DE RETIRO'],
        'salud_activo'      => ['202A', 'SALUD TRABAJADORES EN ACTIVO'],
        'salud_pensionados' => ['202B', 'SALUD TRABAJADORES PENSIONADOS'],
        'invalidez'         => ['204B', 'INVALIDEZ Y VIDA'],
        'servicios'         => ['204C', 'SERVICIOS SOCIALES Y CULTURALES'],
    ];

    public function __construct(private TextoPdf $texto) {}

    /** @return array<int, array{pagina:int, quincena:?string, seguros:array<string,?float>, completo:bool}> */
    public function leerArchivo(UploadedFile $archivo): array
    {
        $esPdf  = strtolower($archivo->getClientOriginalExtension()) === 'pdf' || $archivo->getMimeType() === 'application/pdf';
        $textos = $esPdf ? $this->texto->paginas($archivo->getRealPath(), 12) : [$this->texto->imagen($archivo->getRealPath())];

        $talones = [];
        foreach ($textos as $i => $texto) {
            $t = $this->leerTexto($texto);
            if ($t) $talones[] = ['pagina' => $i + 1, ...$t];
        }

        return $talones;
    }

    /** @return array{quincena:?string, seguros:array<string,?float>, completo:bool}|null */
    public function leerTexto(string $texto): ?array
    {
        $t = ClasificadorPaginas::normalizar($texto);
        $seguros = [];

        foreach (self::CONCEPTOS as $clave => [$codigo, $palabras]) {
            $seguros[$clave] = $this->importe($t, '\b' . $codigo . '\b') ?? $this->importe($t, preg_quote($palabras, '/'));
        }

        $encontrados = count(array_filter($seguros, fn ($v) => $v !== null));
        if ($encontrados < 2) return null; // no es un talón ISSSTE (o no se leyó)

        return [
            'quincena' => preg_match('/QUINCENA:?\s*(\d{1,2})/', $t, $m) ? $m[1] : null,
            'seguros'  => $seguros,
            'completo' => $encontrados === count(self::CONCEPTOS),
        ];
    }

    /** Primer importe ($1,234.56) después de la etiqueta, dentro del mismo renglón aproximado. */
    private function importe(string $texto, string $etiqueta): ?float
    {
        if (! preg_match('/' . $etiqueta . '[^$]{0,120}?\$\s?([\d,]+\.\d{2})/', $texto, $m)) return null;

        return (float) str_replace(',', '', $m[1]);
    }
}

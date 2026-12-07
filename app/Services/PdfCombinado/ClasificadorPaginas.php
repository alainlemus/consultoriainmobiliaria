<?php

namespace App\Services\PdfCombinado;

use Illuminate\Support\Str;

/**
 * Reconoce qué documento es una página por lo que dice (nunca por su posición:
 * cada asesor junta los documentos en otro orden). Las reglas salen de
 * expedientes reales; el orden importa porque algunos textos se repiten
 * (el acta trae «Clave Única de Registro de Población», la constancia del SAT
 * trae «sueldos y salarios»…).
 */
class ClasificadorPaginas
{
    /**
     * Tipo => [etiqueta, palabras para encontrarlo en el checklist del trámite].
     * La primera coincidencia del checklist gana.
     */
    public const TIPOS = [
        'acta_nacimiento'     => ['label' => 'Acta de nacimiento',             'checklist' => ['ACTA DE NACIMIENTO']],
        'acta_matrimonio'     => ['label' => 'Acta de matrimonio',             'checklist' => ['ACTA DE MATRIMONIO']],
        'ine'                 => ['label' => 'INE',                            'checklist' => ['INE']],
        'curp'                => ['label' => 'CURP',                           'checklist' => ['CURP']],
        'constancia_fiscal'   => ['label' => 'Constancia de situación fiscal', 'checklist' => ['CONSTANCIA DE SITUACION FISCAL']],
        'talon_pago'          => ['label' => 'Talones de pago',                'checklist' => ['TALONES DE PAGO', 'TALON']],
        'comprobante_domicilio' => ['label' => 'Comprobante de domicilio',     'checklist' => ['COMPROBANTE DE DOMICILIO']],
        'afore'               => ['label' => 'Estado de cuenta AFORE/SAR',     'checklist' => ['AFORE', 'SAR']],
        'carta_mandataria'    => ['label' => 'Carta de elección de mandataria', 'checklist' => ['CARTA DE ELECCION DE MANDATARIA']],
        'formato_aclaracion'  => ['label' => 'Formato Universal de Aclaración', 'checklist' => ['FORMATO UNIVERSAL DE ACLARACION']],
        'carta_buro'          => ['label' => 'Carta de autorización para consultar la información crediticia', 'checklist' => ['INFORMACION CREDITICIA']],
        'nss'                 => ['label' => 'Número de Seguridad Social (NSS)', 'checklist' => ['NSS', 'NUMERO DE SEGURIDAD SOCIAL']],
        'solicitud_infonavit' => ['label' => 'Solicitud de crédito INFONAVIT', 'checklist' => ['SOLICITUD DE CREDITO INFONAVIT']],
        'resolucion_pension'  => ['label' => 'Resolución de pensión ISSSTE',   'checklist' => ['RESOLUCION DE PENSION']],
        'estado_cuenta_banco' => ['label' => 'Estado de cuenta bancario',      'checklist' => ['ESTADOS DE CUENTA BANCARIOS', 'ESTADO DE CUENTA BANCARIA']],
    ];

    public const PATRON_CURP = '/\b([A-Z]{4}\d{6}[HM][A-Z]{5}[A-Z0-9]\d)\b/';

    /** Texto en mayúsculas, sin acentos y con espacios simples, para comparar. */
    public static function normalizar(?string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', strtoupper(Str::ascii((string) $texto))));
    }

    /** @return string|null clave de self::TIPOS o null si no se reconoce */
    public function tipo(string $texto): ?string
    {
        $t = self::normalizar($texto);
        if (mb_strlen($t) < 20) return null;

        $tiene = fn (string ...$frases) => collect($frases)->contains(fn ($f) => str_contains($t, $f));

        return match (true) {
            $tiene('ACTA DE NACIMIENTO', 'DATOS DE LA PERSONA REGISTRADA')            => 'acta_nacimiento',
            $tiene('ACTA DE MATRIMONIO', 'DATOS DE LOS CONTRAYENTES')                => 'acta_matrimonio',
            $tiene('CONSTANCIA DE SITUACION FISCAL', 'CEDULA DE IDENTIFICACION FISCAL') => 'constancia_fiscal',
            $tiene('CARTA DE ELECCION MANDATARIA', 'CARTA DE ELECCION DE MANDATARIA') => 'carta_mandataria',
            $tiene('FORMATO UNIVERSAL DE ACLARACION')                                 => 'formato_aclaracion',
            $tiene('SOCIEDAD DE INFORMACION CREDITICIA', 'SOCIEDADES DE INFORMACION CREDITICIA', 'BURO DE CREDITO', 'CIRCULO DE CREDITO')
                && $tiene('AUTORIZ')                                                  => 'carta_buro',
            $tiene('INSTITUTO NACIONAL ELECTORAL', 'CREDENCIAL PARA VOTAR', 'IDMEX')  => 'ine',
            $tiene('RENAPO', 'REGISTRO NACIONAL DE POBLACION', 'CONSTANCIA DE LA CLAVE UNICA') => 'curp',
            // Talón antes que AFORE: las deducciones del talón mencionan PENSIONISSSTE/SAR
            $tiene('TIPO DE NOMINA', 'PERIODO DE PAGO', 'RECIBO DE NOMINA', 'COMPROBANTE DE PAGO DE NOMINA')
                && $tiene('PERCEPCIONES', 'SUELDO', 'DEDUCCIONES')                    => 'talon_pago',
            $tiene('PENSIONISSSTE', 'AHORRO PARA EL RETIRO', 'AFORE', 'RCV ISSSTE')   => 'afore',
            $tiene('COMISION FEDERAL DE ELECTRICIDAD', 'CONSUMO HISTORICO', 'SUMINISTRADOR', 'TELMEX', 'TELEFONOS DE MEXICO', 'RECIBO DE AGUA', 'AGUA POTABLE') => 'comprobante_domicilio',
            $tiene('SOLICITUD DE INSCRIPCION DE CREDITO', 'SOLICITUD DE CREDITO INFONAVIT') => 'solicitud_infonavit',
            $tiene('NUMERO DE SEGURIDAD SOCIAL') && $tiene('IMSS', 'INSTITUTO MEXICANO DEL SEGURO SOCIAL') => 'nss',
            $tiene('CONCESION DE PENSION', 'RESOLUCION DE PENSION')                   => 'resolucion_pension',
            $tiene('ESTADO DE CUENTA') && $tiene('CLABE', 'SALDO PROMEDIO')           => 'estado_cuenta_banco',
            default                                                                   => null,
        };
    }

    /** CURP que aparece en la página (la primera), o null. */
    public function curp(string $texto): ?string
    {
        return preg_match(self::PATRON_CURP, self::normalizar($texto), $m) ? $m[1] : null;
    }
}

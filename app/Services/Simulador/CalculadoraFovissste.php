<?php

namespace App\Services\Simulador;

use App\Services\UmaService;

/**
 * Simulador del crédito Mi FOVISSSTE (antes Tradicional), igual que la SOFOM.
 *
 * 1. Sueldo base de cotización: los 5 seguros del ISSSTE que aparecen en el talón
 *    son siempre el 10.625 % del sueldo base (6.125 + 2.75 + 0.625 + 0.625 + 0.5).
 *    Suma de los 5 ÷ 0.10625 = sueldo base quincenal. Se suman todas las plazas.
 *    (Hoja «Verificación de montos de salario» de Hipotecaria Hogar.)
 * 2. Pago máximo: 30 % del sueldo base por nómina + 5 % de aportaciones a la
 *    subcuenta de vivienda = 35 %. Pensionados: 20 % de la pensión.
 *    (Presentación oficial «Programas de Crédito FOVISSSTE».)
 * 3. Monto: lo que alcanza ese pago a la tasa y plazo elegidos (hasta 30 años),
 *    con tope de 520 UMA (en UMA) o $1,405,090 (en pesos), más la subcuenta.
 *    (fovissste.gob.mx → Crédito Mi FOVISSSTE.)
 *
 * Por confirmar con la SOFOM: cómo se asigna la tasa dentro del rango, si se restan
 * préstamos vigentes, límite de edad y reglas de cónyuge. Por eso el asesor elige la
 * tasa y el resultado se presenta como estimado.
 */
class CalculadoraFovissste
{
    /** Concepto => porcentaje del sueldo base que se descuenta (orden del talón ISSSTE). */
    public const SEGUROS = [
        'retiro'            => 6.125,  // 204A Seguro de retiro, cesantía en edad avanzada y vejez
        'salud_activo'      => 2.75,   // 202A Seguro de salud trabajadores en activo
        'salud_pensionados' => 0.625,  // 202B Seguro de salud trabajadores pensionados
        'invalidez'         => 0.625,  // 204B Seguro de invalidez y vida
        'servicios'         => 0.5,    // 204C Servicios sociales y culturales
    ];
    public const FACTOR_SEGUROS = 0.10625;

    public const DESCUENTO_NOMINA      = 0.30;
    public const APORTACION_SUBCUENTA  = 0.05;
    public const DESCUENTO_PENSION     = 0.20;

    public const PLAZO_MAXIMO          = 30;
    public const TOPE_UMA_VECES        = 520;      // Mi FOVISSSTE en UMA
    public const TOPE_PESOS            = 1405090;  // Mi FOVISSSTE en pesos
    public const TOPE_PENSIONADOS_VECES = 250;     // por confirmar (publicado en medios, no en la ficha oficial)

    public const TASAS = [
        'uma'   => ['min' => 2.0, 'max' => 6.0,  'default' => 4.0],
        'pesos' => ['min' => 8.0, 'max' => 11.0, 'default' => 10.0],
    ];

    /**
     * Sueldo base quincenal de una plaza a partir de sus 5 seguros (quincenales).
     *
     * @param  array<string, float|int|string|null>  $seguros
     * @return array{sueldo_base_quincenal: float, suma_seguros: float, revisar: bool}
     */
    public static function sueldoBaseDePlaza(array $seguros): array
    {
        $suma = 0.0;
        $bases = [];
        foreach (self::SEGUROS as $clave => $porcentaje) {
            $importe = (float) ($seguros[$clave] ?? 0);
            $suma += $importe;
            if ($importe > 0) $bases[] = $importe / ($porcentaje / 100);
        }

        // Cada seguro, dividido entre su porcentaje, debe dar el mismo sueldo: si no, algún importe está mal capturado
        $revisar = count($bases) >= 2 && (max($bases) - min($bases)) > max($bases) * 0.02;

        return [
            'sueldo_base_quincenal' => round($suma / self::FACTOR_SEGUROS, 2),
            'suma_seguros'          => round($suma, 2),
            'revisar'               => $revisar,
        ];
    }

    /**
     * @param array{
     *   modalidad: 'activo'|'pensionado',
     *   esquema: 'uma'|'pesos',
     *   plazas?: array<int, array<string, float>>,
     *   sueldo_base_mensual?: float|null,
     *   pension_mensual?: float|null,
     *   subcuenta?: float|null,
     *   tasa?: float|null,
     *   plazo?: int|null,
     *   edad?: int|null,
     * } $d
     */
    public function calcular(array $d): array
    {
        $modalidad = $d['modalidad'] ?? 'activo';
        $esquema   = $d['esquema'] ?? 'uma';
        $subcuenta = max(0, (float) ($d['subcuenta'] ?? 0));
        $tasa      = (float) ($d['tasa'] ?? self::TASAS[$esquema]['default']);
        $plazo     = max(1, min(self::PLAZO_MAXIMO, (int) ($d['plazo'] ?? self::PLAZO_MAXIMO)));
        $edad      = isset($d['edad']) ? (int) $d['edad'] : null;
        $avisos    = [];

        // ── Ingreso y pago máximo ──────────────────────────────────────────────
        $plazas = [];
        if ($modalidad === 'pensionado') {
            $ingresoMensual = max(0, (float) ($d['pension_mensual'] ?? 0));
            $pagoMaximo     = $ingresoMensual * self::DESCUENTO_PENSION;
        } else {
            foreach ($d['plazas'] ?? [] as $i => $seguros) {
                $plazas[] = ['plaza' => $i + 1, ...self::sueldoBaseDePlaza($seguros)];
            }
            $quincenal = array_sum(array_column($plazas, 'sueldo_base_quincenal'));
            // Sin talón: el asesor puede escribir directo el sueldo base mensual
            $ingresoMensual = $quincenal > 0 ? $quincenal * 2 : max(0, (float) ($d['sueldo_base_mensual'] ?? 0));
            $pagoMaximo     = $ingresoMensual * (self::DESCUENTO_NOMINA + self::APORTACION_SUBCUENTA);

            if (collect($plazas)->contains('revisar', true)) {
                $avisos[] = 'Los importes de los seguros de alguna plaza no cuadran entre sí. Revisa que estén bien capturados.';
            }
        }

        $rango = self::TASAS[$esquema];
        if ($tasa < $rango['min'] || $tasa > $rango['max']) {
            $avisos[] = "La tasa oficial para crédito en " . ($esquema === 'uma' ? 'UMA' : 'pesos') . " va de {$rango['min']} % a {$rango['max']} %.";
        }
        if ($edad !== null && $edad + $plazo > 70) {
            $avisos[] = "Edad {$edad} + plazo {$plazo} años pasa de 70: confirma con la SOFOM el plazo que le autorizan.";
        }

        // ── Monto que alcanza ese pago ─────────────────────────────────────────
        $i = $tasa / 100 / 12;
        $n = $plazo * 12;
        $montoCapacidad = ($i > 0 && $n > 0) ? $pagoMaximo * (1 - (1 + $i) ** -$n) / $i : $pagoMaximo * $n;

        $umaMensual = UmaService::getUmaMensual();
        $tope = match (true) {
            $modalidad === 'pensionado' => self::TOPE_PENSIONADOS_VECES * $umaMensual,
            $esquema === 'pesos'        => (float) self::TOPE_PESOS,
            default                     => self::TOPE_UMA_VECES * $umaMensual,
        };

        $credito     = min($montoCapacidad, $tope);
        $mensualidad = ($i > 0 && $n > 0) ? $credito * $i / (1 - (1 + $i) ** -$n) : ($n > 0 ? $credito / $n : 0);

        if ($montoCapacidad > $tope) {
            $avisos[] = 'El crédito llegó al tope máximo; la mensualidad real es menor que el pago máximo.';
        }

        return [
            'modalidad'             => $modalidad,
            'esquema'               => $esquema,
            'plazas'                => $plazas,
            'sueldo_base_quincenal' => round($ingresoMensual / 2, 2),
            'sueldo_base_mensual'   => round($ingresoMensual, 2),
            'porcentaje_pago'       => $modalidad === 'pensionado' ? 20 : 35,
            'pago_maximo_mensual'   => round($pagoMaximo, 2),
            'pago_maximo_quincenal' => round($pagoMaximo / 2, 2),
            'tasa_anual'            => $tasa,
            'plazo_anios'           => $plazo,
            'monto_por_capacidad'   => round($montoCapacidad, 2),
            'tope'                  => round($tope, 2),
            'llego_al_tope'         => $montoCapacidad > $tope,
            'monto_credito'         => round($credito, 2),
            'subcuenta'             => round($subcuenta, 2),
            'valor_vivienda'        => round($credito + $subcuenta, 2),
            'mensualidad'           => round($mensualidad, 2),
            'uma_mensual'           => $umaMensual,
            'avisos'                => $avisos,
            'notas'                 => [
                'Estimado. El monto final lo autoriza FOVISSSTE.',
                $modalidad === 'pensionado'
                    ? 'Pago máximo: 20 % de la pensión.'
                    : 'Pago máximo: 30 % del sueldo base por nómina + 5 % de aportaciones a la subcuenta de vivienda.',
                'FOVISSSTE paga el 50 % de los gastos notariales y del Registro Público; el cliente paga el resto.',
            ],
        ];
    }
}

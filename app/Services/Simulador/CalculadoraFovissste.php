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
 * Confirmado por la SOFOM (7-dic-2026): el descuento al trabajador es el 30 % del
 * sueldo base, en dos descuentos quincenales, y el neto del talón debe alcanzar para
 * ese descuento (liquidez). No hay tabla de montos: el crédito se maneja en UMAs, que
 * se actualizan cada febrero, y por eso se termina de pagar en unos 15–18 años aunque
 * el plazo sea de 30. La subcuenta de vivienda se suma al crédito. Para activos no hay
 * límite de edad. La tasa varía por programa (p. ej. FOVISSSTE Mujeres, 3.5 %). El
 * monto oficial lo da FOVISSSTE al inscribir al trabajador; aquí es un estimado.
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
    public const PLAZO_PENSIONADOS     = 20;       // SOFOM: pensionados, crédito a 20 años
    public const TOPE_UMA_VECES        = 520;      // Mi FOVISSSTE en UMA
    public const TOPE_PESOS            = 1405090;  // Mi FOVISSSTE en pesos
    public const TOPE_PENSIONADOS_VECES = 250;     // por confirmar (publicado en medios, no en la ficha oficial)
    public const INFONAVIT_ESCRITURAS  = 5.0;      // % del crédito INFONAVIT del cónyuge que se va a escrituras (por confirmar con la SOFOM)

    public const TASAS = [
        'uma'   => ['min' => 2.0, 'max' => 6.0,  'default' => 4.0],
        'pesos' => ['min' => 8.0, 'max' => 11.0, 'default' => 10.0],
    ];

    /** Programas con tasa especial (crédito en UMA). FOVISSSTE Mujeres: DOF 5-ene-2026, confirmado por la SOFOM. */
    public const PROGRAMAS = [
        'general' => ['label' => 'General',           'tasa' => null],
        'mujeres' => ['label' => 'FOVISSSTE Mujeres', 'tasa' => ['min' => 2.0, 'max' => 3.5, 'default' => 3.5]],
    ];

    /**
     * Parámetros vigentes: lo que se guardó en el panel (Configuración CRM → Simulador
     * FOVISSSTE) o, si no, los valores de las constantes. La UMA se edita aparte (→ UMA).
     *
     * @return array{descuento_nomina: float, aportacion: float, descuento_pension: float, plazo_maximo: int,
     *   tope_uma_veces: float, tope_pesos: float, tope_pensionados_veces: float,
     *   tasas: array<string, array{min: float, max: float, default: float}>, programas: array<string, array>}
     */
    public static function parametros(): array
    {
        // Valor del panel si es un número válido (≥ 0); si no, el de la constante
        $n = fn (string $clave, float|int $defecto) => is_numeric($v = setting("simulador_{$clave}")) && (float) $v >= 0 ? (float) $v : (float) $defecto;
        $rango = fn (string $p, array $d) => ['min' => $n("{$p}_min", $d['min']), 'max' => $n("{$p}_max", $d['max']), 'default' => $n("{$p}_default", $d['default'])];

        return [
            'descuento_nomina'       => $n('descuento_nomina', self::DESCUENTO_NOMINA * 100) / 100,
            'aportacion'             => $n('aportacion', self::APORTACION_SUBCUENTA * 100) / 100,
            'descuento_pension'      => $n('descuento_pension', self::DESCUENTO_PENSION * 100) / 100,
            'plazo_maximo'           => (int) $n('plazo_maximo', self::PLAZO_MAXIMO),
            'plazo_pensionados'      => (int) $n('plazo_pensionados', self::PLAZO_PENSIONADOS),
            'tope_uma_veces'         => $n('tope_uma_veces', self::TOPE_UMA_VECES),
            'tope_pesos'             => $n('tope_pesos', self::TOPE_PESOS),
            'tope_pensionados_veces' => $n('tope_pensionados_veces', self::TOPE_PENSIONADOS_VECES),
            'infonavit_escrituras'   => min(100, $n('infonavit_escrituras', self::INFONAVIT_ESCRITURAS)) / 100,
            'tasas' => [
                'uma'   => $rango('tasa_uma', self::TASAS['uma']),
                'pesos' => $rango('tasa_pesos', self::TASAS['pesos']),
            ],
            'programas' => [
                'general' => self::PROGRAMAS['general'],
                'mujeres' => ['label' => self::PROGRAMAS['mujeres']['label'], 'tasa' => $rango('tasa_mujeres', self::PROGRAMAS['mujeres']['tasa'])],
            ],
        ];
    }

    /** Reglas de validación de la entrada (API y sincronización sin señal). */
    public static function reglas(): array
    {
        $plazoMax = max(self::parametros()['plazo_maximo'], self::parametros()['plazo_pensionados']);

        return [
            'modalidad'                  => ['required', 'in:activo,pensionado'],
            'esquema'                    => ['required', 'in:uma,pesos'],
            'plazas'                     => ['nullable', 'array', 'max:10'],
            'plazas.*.retiro'            => ['nullable', 'numeric', 'min:0'],
            'plazas.*.salud_activo'      => ['nullable', 'numeric', 'min:0'],
            'plazas.*.salud_pensionados' => ['nullable', 'numeric', 'min:0'],
            'plazas.*.invalidez'         => ['nullable', 'numeric', 'min:0'],
            'plazas.*.servicios'         => ['nullable', 'numeric', 'min:0'],
            'plazas.*.neto'              => ['nullable', 'numeric', 'min:0'],
            'neto_quincenal'             => ['nullable', 'numeric', 'min:0'],
            'programa'                   => ['nullable', 'in:' . implode(',', array_keys(self::PROGRAMAS))],
            'sueldo_base_mensual'        => ['nullable', 'numeric', 'min:0'],
            'pension_mensual'            => ['nullable', 'numeric', 'min:0', 'required_if:modalidad,pensionado'],
            'subcuenta'                  => ['nullable', 'numeric', 'min:0'],
            'tasa'                       => ['nullable', 'numeric', 'min:0', 'max:30'],
            'plazo'                      => ['nullable', 'integer', 'min:1', 'max:' . $plazoMax],
            'edad'                       => ['nullable', 'integer', 'min:18', 'max:90'],
            // Conyugal INFONAVIT + FOVISSSTE: el cónyuge INFONAVIT trae su monto de la precalificación
            'conyuge_infonavit_credito'  => ['nullable', 'numeric', 'min:0', 'max:20000000'],
            'conyuge_infonavit_subcuenta' => ['nullable', 'numeric', 'min:0', 'max:20000000'],
        ];
    }

    /**
     * Valida la entrada; lanza ValidationException con mensajes en español.
     *
     * @return array<string, mixed>
     */
    public static function validar(array $datos): array
    {
        // El plazo se recorta igual que en la app (1 a máximo, entero) en lugar de rechazarlo
        if (isset($datos['plazo']) && is_numeric($datos['plazo'])) {
            $p   = self::parametros();
            $max = ($datos['modalidad'] ?? 'activo') === 'pensionado' ? $p['plazo_pensionados'] : $p['plazo_maximo'];
            $datos['plazo'] = max(1, min($max, (int) $datos['plazo']));
        }

        $data = \Illuminate\Support\Facades\Validator::make($datos, self::reglas(), [
            'pension_mensual.required_if' => 'Escribe el monto de la pensión mensual.',
        ])->validate();

        if ($data['modalidad'] === 'activo') {
            // Solo los 5 seguros cuentan (el neto solo no sirve para calcular el sueldo base)
            $haySeguros = collect($data['plazas'] ?? [])
                ->map(fn ($pl) => collect($pl)->only(array_keys(self::SEGUROS))->filter(fn ($v) => (float) $v > 0)->isNotEmpty())
                ->contains(true);
            if (! $haySeguros && empty($data['sueldo_base_mensual'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['plazas' => 'Captura los seguros del talón o el sueldo base mensual.']);
            }
        }

        return $data;
    }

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
        $p         = self::parametros();
        $modalidad = $d['modalidad'] ?? 'activo';
        $esquema   = $d['esquema'] ?? 'uma';
        $programa  = isset($p['programas'][$d['programa'] ?? '']) ? $d['programa'] : 'general';
        $rango     = ($esquema === 'uma' ? $p['programas'][$programa]['tasa'] : null) ?? $p['tasas'][$esquema];
        $subcuenta = max(0, (float) ($d['subcuenta'] ?? 0));
        $tasa      = (float) ($d['tasa'] ?? $rango['default']);
        $plazoMax  = $modalidad === 'pensionado' ? $p['plazo_pensionados'] : $p['plazo_maximo'];
        $plazo     = max(1, min($plazoMax, (int) ($d['plazo'] ?? $plazoMax)));
        $edad      = isset($d['edad']) ? (int) $d['edad'] : null;
        $avisos    = [];

        // ── Ingreso y pago máximo ──────────────────────────────────────────────
        $plazas = [];
        $netoGlobal = null;
        if ($modalidad === 'pensionado') {
            $ingresoMensual  = max(0, (float) ($d['pension_mensual'] ?? 0));
            $descuentoMes    = $ingresoMensual * $p['descuento_pension'];
            $aportacionMes   = 0.0;
        } else {
            // Se suman todas las plazas activas; en cada una se descuenta el 30 % (SOFOM)
            foreach ($d['plazas'] ?? [] as $i => $seguros) {
                $base  = self::sueldoBaseDePlaza($seguros);
                $neto  = is_numeric($seguros['neto'] ?? null) ? (float) $seguros['neto'] : null;
                $desc  = $base['sueldo_base_quincenal'] * $p['descuento_nomina'];
                $plazas[] = [
                    'plaza' => $i + 1,
                    ...$base,
                    'descuento_quincenal' => round($desc, 2),
                    'neto_quincenal'      => $neto,
                    'alcanza'             => $neto === null ? null : $neto >= $desc,
                ];
            }
            $quincenal = array_sum(array_column($plazas, 'sueldo_base_quincenal'));
            // Sin talón: el asesor puede escribir directo el sueldo base mensual
            $ingresoMensual = $quincenal > 0 ? $quincenal * 2 : max(0, (float) ($d['sueldo_base_mensual'] ?? 0));
            $descuentoMes   = $ingresoMensual * $p['descuento_nomina'];
            $aportacionMes  = $ingresoMensual * $p['aportacion'];
            if (is_numeric($d['neto_quincenal'] ?? null)) {
                $netoGlobal = (float) $d['neto_quincenal'];
            }

            if (collect($plazas)->contains('revisar', true)) {
                $avisos[] = 'Los importes de los seguros de alguna plaza no cuadran entre sí. Revisa que estén bien capturados.';
            }
        }

        // Lo que amortiza el crédito: descuento del trabajador + aportación de la dependencia (5 %)
        $pagoMaximo = $descuentoMes + $aportacionMes;

        if ($tasa < $rango['min'] || $tasa > $rango['max']) {
            $avisos[] = 'La tasa ' . ($programa === 'mujeres' ? 'de FOVISSSTE Mujeres' : 'oficial para crédito en ' . ($esquema === 'uma' ? 'UMA' : 'pesos'))
                . " va de {$rango['min']} % a {$rango['max']} %.";
        }
        // Activos: sin límite de edad mientras sigan activos (SOFOM). Pensionados: de 47 a 74 años.
        if ($modalidad === 'pensionado' && $edad !== null && ($edad < 47 || $edad > 74)) {
            $avisos[] = 'El crédito para pensionados es de 47 a 74 años.';
        }

        // Liquidez: en cada plaza, el neto que cobra por quincena tiene que alcanzar para su descuento
        $liquidez = null;
        if ($modalidad === 'activo') {
            $conNeto = collect($plazas)->filter(fn ($pl) => $pl['neto_quincenal'] !== null);
            if ($conNeto->isNotEmpty()) {
                foreach ($conNeto->where('alcanza', false) as $pl) {
                    $avisos[] = 'Sin liquidez' . (count($plazas) > 1 ? " en la plaza {$pl['plaza']}" : '') . ': su neto por quincena ('
                        . self::pesos($pl['neto_quincenal']) . ') no alcanza para el descuento de ' . self::pesos($pl['descuento_quincenal'])
                        . '. Revisa sus préstamos o descuentos vigentes.';
                }
                $neto = $conNeto->sum('neto_quincenal');
                $desc = $conNeto->sum('descuento_quincenal');
                $liquidez = ['neto_quincenal' => round($neto, 2), 'descuento_quincenal' => round($desc, 2), 'le_queda' => round($neto - $desc, 2), 'alcanza' => $conNeto->every('alcanza')];
            } elseif ($netoGlobal !== null) {
                $desc = $descuentoMes / 2;
                $liquidez = ['neto_quincenal' => round($netoGlobal, 2), 'descuento_quincenal' => round($desc, 2), 'le_queda' => round($netoGlobal - $desc, 2), 'alcanza' => $netoGlobal >= $desc];
                if (! $liquidez['alcanza']) {
                    $avisos[] = 'Sin liquidez: su neto por quincena (' . self::pesos($netoGlobal) . ') no alcanza para el descuento de ' . self::pesos($desc) . '. Revisa sus préstamos o descuentos vigentes.';
                }
            }
        }

        // ── Monto que alcanza ese pago ─────────────────────────────────────────
        $i = $tasa / 100 / 12;
        $n = $plazo * 12;
        $montoCapacidad = ($i > 0 && $n > 0) ? $pagoMaximo * (1 - (1 + $i) ** -$n) / $i : $pagoMaximo * $n;

        $umaMensual = UmaService::getUmaMensual();
        $tope = match (true) {
            $modalidad === 'pensionado' => $p['tope_pensionados_veces'] * $umaMensual,
            $esquema === 'pesos'        => $p['tope_pesos'],
            default                     => $p['tope_uma_veces'] * $umaMensual,
        };

        $credito   = min($montoCapacidad, $tope);

        // Conyugal INFONAVIT + FOVISSSTE (SOFOM): FOVISSSTE presta el 100 %; del crédito INFONAVIT
        // del cónyuge se toma una parte para las escrituras
        $conyugal = null;
        $infonavitCredito = (float) ($d['conyuge_infonavit_credito'] ?? 0);
        if ($modalidad === 'activo' && $infonavitCredito > 0) {
            $escrituras = $infonavitCredito * $p['infonavit_escrituras'];
            $conyugal = [
                'infonavit_credito'      => round($infonavitCredito, 2),
                'porcentaje_escrituras'  => round($p['infonavit_escrituras'] * 100, 2),
                'escrituras'             => round($escrituras, 2),
                'infonavit_neto'         => round($infonavitCredito - $escrituras, 2),
                'infonavit_subcuenta'    => round(max(0, (float) ($d['conyuge_infonavit_subcuenta'] ?? 0)), 2),
            ];
            $conyugal['total_creditos'] = round($credito + $conyugal['infonavit_neto'], 2);
        }
        $pagoTotal = ($i > 0 && $n > 0) ? $credito * $i / (1 - (1 + $i) ** -$n) : ($n > 0 ? $credito / $n : 0);
        // Del pago, lo que le descuentan al trabajador (el resto lo pone la dependencia)
        $mensualidad = $pagoMaximo > 0 ? $pagoTotal * ($descuentoMes / $pagoMaximo) : 0;

        if ($montoCapacidad > $tope) {
            $avisos[] = 'El crédito llegó al tope máximo; el descuento real será menor.';
        }

        return [
            'modalidad'             => $modalidad,
            'esquema'               => $esquema,
            'plazas'                => $plazas,
            'sueldo_base_quincenal' => round($ingresoMensual / 2, 2),
            'sueldo_base_mensual'   => round($ingresoMensual, 2),
            'programa'              => $programa,
            // «Pago máximo» = lo que le descuentan al trabajador (30 % activo / 20 % pensionado)
            'porcentaje_pago'       => round(($modalidad === 'pensionado' ? $p['descuento_pension'] : $p['descuento_nomina']) * 100, 2),
            'pago_maximo_mensual'   => round($descuentoMes, 2),
            'pago_maximo_quincenal' => round($descuentoMes / 2, 2),
            'aportacion_dependencia_mensual' => round($aportacionMes, 2),
            'amortizacion_mensual'  => round($pagoMaximo, 2),
            'liquidez'              => $liquidez,
            'tasa_anual'            => $tasa,
            'plazo_anios'           => $plazo,
            'monto_por_capacidad'   => round($montoCapacidad, 2),
            'tope'                  => round($tope, 2),
            'llego_al_tope'         => $montoCapacidad > $tope,
            'monto_credito'         => round($credito, 2),
            'subcuenta'             => round($subcuenta, 2),
            'conyugal'              => $conyugal,
            'valor_vivienda'        => round($credito + $subcuenta + ($conyugal ? $conyugal['infonavit_neto'] + $conyugal['infonavit_subcuenta'] : 0), 2),
            'mensualidad'           => round($mensualidad, 2),
            'uma_mensual'           => $umaMensual,
            'avisos'                => $avisos,
            'notas'                 => array_values(array_filter([
                'Monto estimado: el oficial lo da FOVISSSTE al inscribir al trabajador (sube la captura en el prospecto).',
                $modalidad === 'pensionado'
                    ? 'Descuento: ' . round($p['descuento_pension'] * 100, 2) . ' % de la pensión.'
                    : 'Descuento: ' . round($p['descuento_nomina'] * 100, 2) . ' % del sueldo base' . (count($plazas) > 1 ? ' en cada plaza' : '')
                        . ', en dos descuentos quincenales de ' . self::pesos($descuentoMes / 2)
                        . '. La dependencia aporta además el ' . round($p['aportacion'] * 100, 2) . ' % (' . self::pesos($aportacionMes) . ' al mes), que también abona al crédito.',
                $liquidez && $liquidez['alcanza']
                    ? 'Liquidez: le alcanza; después del descuento le quedan ' . self::pesos($liquidez['le_queda']) . ' por quincena.'
                    : null,
                $modalidad === 'pensionado'
                    ? 'Pensionados: crédito a ' . $plazo . ' años.'
                    : 'Plazo de hasta ' . $plazo . ' años, pero como el crédito está en UMAs (se actualizan cada febrero) normalmente se termina de pagar en 15 a 18 años; los abonos a capital lo acortan.',
                'La subcuenta de vivienda (estado de cuenta AFORE o PENSIONISSSTE) se suma al crédito.',
                $conyugal
                    ? 'Conyugal INFONAVIT + FOVISSSTE: FOVISSSTE presta el 100 %; del crédito INFONAVIT del cónyuge se toma el '
                        . $conyugal['porcentaje_escrituras'] . ' % (' . self::pesos($conyugal['escrituras']) . ') para escrituras. El monto INFONAVIT sale de su precalificación en Mi Cuenta Infonavit.'
                    : null,
                'Gastos aparte: escrituras, avalúo y la comisión de la SOFOM los paga el cliente; FOVISSSTE no los presta.',
            ])),
        ];
    }

    private static function pesos(float $n): string
    {
        return '$' . number_format($n, 2);
    }
}

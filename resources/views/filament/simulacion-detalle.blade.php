@php
    $r = $sim->resultado ?? [];
    $e = $sim->entrada ?? [];
    $m = fn ($v) => '$' . number_format((float) $v, 2);
    $nombres = [
        'retiro' => '204A Seguro de retiro', 'salud_activo' => '202A Salud trabajadores en activo',
        'salud_pensionados' => '202B Salud trabajadores pensionados', 'invalidez' => '204B Invalidez y vida',
        'servicios' => '204C Servicios sociales y culturales',
    ];
@endphp
<div class="space-y-4 text-sm">
    <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
        <div class="text-gray-500 dark:text-gray-400">Crédito estimado</div>
        <div class="text-2xl font-bold">{{ $m($r['monto_credito'] ?? 0) }}</div>
        @if (($r['subcuenta'] ?? 0) > 0)
            <div class="text-gray-500 dark:text-gray-400">+ subcuenta {{ $m($r['subcuenta']) }} = vivienda hasta {{ $m($r['valor_vivienda'] ?? 0) }}</div>
        @endif
    </div>

    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
        <dt class="text-gray-500 dark:text-gray-400">Tipo</dt><dd>{{ ($r['modalidad'] ?? '') === 'pensionado' ? 'Pensionado' : 'Trabajador activo' }} · crédito en {{ ($r['esquema'] ?? 'uma') === 'pesos' ? 'pesos' : 'UMA' }}</dd>
        <dt class="text-gray-500 dark:text-gray-400">{{ ($r['modalidad'] ?? '') === 'pensionado' ? 'Pensión mensual' : 'Sueldo base mensual' }}</dt><dd>{{ $m($r['sueldo_base_mensual'] ?? 0) }}</dd>
        <dt class="text-gray-500 dark:text-gray-400">Pago máximo ({{ $r['porcentaje_pago'] ?? 35 }} %)</dt><dd>{{ $m($r['pago_maximo_mensual'] ?? 0) }} al mes</dd>
        <dt class="text-gray-500 dark:text-gray-400">Mensualidad</dt><dd>{{ $m($r['mensualidad'] ?? 0) }} al mes</dd>
        <dt class="text-gray-500 dark:text-gray-400">Tasa y plazo</dt><dd>{{ $r['tasa_anual'] ?? '—' }} % · {{ $r['plazo_anios'] ?? '—' }} años</dd>
        <dt class="text-gray-500 dark:text-gray-400">Tope del crédito</dt><dd>{{ $m($r['tope'] ?? 0) }}{{ ! empty($r['llego_al_tope']) ? ' (alcanzado)' : '' }}</dd>
        @if (! empty($e['edad']))
            <dt class="text-gray-500 dark:text-gray-400">Edad</dt><dd>{{ $e['edad'] }} años</dd>
        @endif
        <dt class="text-gray-500 dark:text-gray-400">Asesor</dt><dd>{{ $sim->user?->name ?? '—' }}</dd>
    </dl>

    @if (! empty($r['conyugal']))
        <div class="rounded border border-gray-200 p-2 dark:border-white/10">
            <div class="mb-1 font-semibold">Conyugal INFONAVIT + FOVISSSTE</div>
            <div class="flex justify-between"><span>Crédito INFONAVIT del cónyuge</span><span>{{ $m($r['conyugal']['infonavit_credito']) }}</span></div>
            <div class="flex justify-between"><span>Para escrituras ({{ $r['conyugal']['porcentaje_escrituras'] }} %)</span><span>− {{ $m($r['conyugal']['escrituras']) }}</span></div>
            <div class="flex justify-between"><span>Subcuenta INFONAVIT</span><span>{{ $m($r['conyugal']['infonavit_subcuenta']) }}</span></div>
            <div class="flex justify-between font-semibold"><span>Total de los dos créditos</span><span>{{ $m($r['conyugal']['total_creditos']) }}</span></div>
        </div>
    @endif

    @if (! empty($e['plazas']))
        <div>
            <div class="mb-1 font-semibold">Seguros del ISSSTE capturados (por quincena)</div>
            @foreach ($e['plazas'] as $i => $plaza)
                <div class="mb-2 rounded border border-gray-200 p-2 dark:border-white/10">
                    <div class="text-gray-500 dark:text-gray-400">Plaza {{ $i + 1 }} · sueldo base quincenal {{ $m(collect($r['plazas'] ?? [])->firstWhere('plaza', $i + 1)['sueldo_base_quincenal'] ?? 0) }}</div>
                    @foreach ($nombres as $clave => $nombre)
                        <div class="flex justify-between"><span>{{ $nombre }}</span><span>{{ isset($plaza[$clave]) ? $m($plaza[$clave]) : '—' }}</span></div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif

    @foreach ($r['avisos'] ?? [] as $aviso)
        <div class="rounded bg-amber-50 p-2 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">{{ $aviso }}</div>
    @endforeach
    <div class="text-xs text-gray-500 dark:text-gray-400">Estimado. El monto final lo autoriza FOVISSSTE.</div>
</div>

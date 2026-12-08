<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Publica automáticamente los artículos cuya fecha programada ya llegó
Schedule::command('posts:publicar-programados')->everyMinute();

// ── Reportes de gestión para super_admin ──────────────────────────────────
// Diario: lunes a viernes a las 8 PM (cubre el día actual)
Schedule::command('reportes:enviar --tipo=diario')
    ->weekdays()
    ->dailyAt('20:00');

// Semanal: sábados a las 8 AM (cubre la semana lun–vie anterior)
Schedule::command('reportes:enviar --tipo=semanal')
    ->weeklyOn(6, '08:00');

// Mensual: último día del mes a las 8 PM (cubre el mes actual)
Schedule::command('reportes:enviar --tipo=mensual')
    ->lastDayOfMonth('20:00');

// ── Encargos de gestor entregados y sin validar ───────────────────────────
// Lunes a viernes a las 9 AM de México; cada encargo se recuerda cada 2 días.
Schedule::command('encargos:recordar-validacion')
    ->weekdays()
    ->dailyAt('09:00')
    ->timezone('America/Mexico_City');

// ── Prospectos asignados que siguen en «nuevo» después de 24 h ────────────
// Todos los días a las 9 AM de México; cada prospecto se recuerda cada 2 días.
Schedule::command('prospectos:alertar-sin-atender')
    ->dailyAt('09:00')
    ->timezone('America/Mexico_City');

// ── Recordatorios de citas (24 h y 2 h antes) ────────────────────────────
Schedule::command('citas:recordar')->hourly();

// ── Préstamo de vehículos: recordatorios, «no se presentó» y retrasos ─────
Schedule::command('vehiculos:revisar')->everyFiveMinutes();

// PDF con varios documentos que se analizaron y nunca se confirmaron: se borran a diario
Schedule::command('cargas-pdf:limpiar')->dailyAt('03:30');

// Fotos de anuncios con más de N meses (Anuncios → «Vida de las fotos»): se borran y el anuncio queda como histórico
Schedule::command('anuncios:depurar-fotos')->dailyAt('03:45');

// ── Actualización automática de la UMA ────────────────────────────────────
// La UMA se publica el 1 de febrero. Corremos el cron todos los martes
// de enero y febrero para garantizar que capturamos la actualización
// en cuanto INEGI la publique en su API o sitio web.
Schedule::command('uma:actualizar --forzar')
    ->weekly()
    ->mondays()
    ->at('06:00')
    ->when(fn () => in_array(now()->month, [1, 2]));

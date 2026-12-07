<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Correo de Google Play que dejó alguien con Android para recibir el enlace de la app. */
class SolicitudAndroid extends Model
{
    protected $table = 'solicitudes_android';

    protected $fillable = ['email', 'contacto_id', 'codigo_qr_id', 'enlace_enviado_at', 'enviado_por'];

    protected function casts(): array
    {
        return ['enlace_enviado_at' => 'datetime'];
    }

    /** Enlace de la prueba en Play mientras la app no tiene ficha pública. */
    public const URL_PRUEBA_DEFAULT = 'https://play.google.com/apps/testing/com.consultoriainmobiliaria.app';

    public static function urlPrueba(): string
    {
        return (string) (setting('play_testing_url') ?: self::URL_PRUEBA_DEFAULT);
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(Contacto::class);
    }

    public function codigoQr(): BelongsTo
    {
        return $this->belongsTo(CodigoQr::class, 'codigo_qr_id');
    }

    public function scopePendientes(Builder $query): Builder
    {
        return $query->whereNull('enlace_enviado_at');
    }
}

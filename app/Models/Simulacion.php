<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una simulación de crédito FOVISSSTE hecha en la app (ver CalculadoraFovissste). */
class Simulacion extends Model
{
    protected $table = 'simulaciones';

    protected $fillable = ['user_id', 'contacto_id', 'modalidad', 'esquema', 'entrada', 'resultado', 'sueldo_base_mensual', 'monto_credito'];

    protected function casts(): array
    {
        return [
            'entrada'             => 'array',
            'resultado'           => 'array',
            'sueldo_base_mensual' => 'float',
            'monto_credito'       => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(Contacto::class);
    }

    public function toApiArray(): array
    {
        return [
            'id'                  => $this->id,
            'contacto_id'         => $this->contacto_id,
            'contacto_nombre'     => $this->contacto?->nombre,
            'modalidad'           => $this->modalidad,
            'esquema'             => $this->esquema,
            'entrada'             => $this->entrada,
            'resultado'           => $this->resultado,
            'sueldo_base_mensual' => $this->sueldo_base_mensual,
            'monto_credito'       => $this->monto_credito,
            'asesor'              => $this->user?->name,
            'created_at'          => $this->created_at?->toIso8601String(),
        ];
    }
}

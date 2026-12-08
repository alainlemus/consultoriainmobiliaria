<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Anuncio extends Model
{
    protected $table = 'anuncios';

    protected $fillable = [
        'user_id',
        'latitud',
        'longitud',
        'tipo',
        'estado',
        'descripcion',
        'direccion',
        'colonia',
        'municipio',
        'estado_geo',
        'colocado_en',
        'fotos_depuradas_en',
    ];

    protected $casts = [
        'latitud' => 'float',
        'longitud' => 'float',
        'colocado_en' => 'date',
        'fotos_depuradas_en' => 'datetime',
    ];

    /** Meses que se guardan las fotos de un anuncio (0 = nunca se borran). Se cambia en el panel. */
    public const MESES_FOTOS_DEFAULT = 3;

    /** Tipos disponibles con sus etiquetas y emojis */
    public const TIPOS = [
        'lona' => ['label' => 'Lona',              'emoji' => '📢'],
        'hoja_tienda' => ['label' => 'Hoja en tienda',    'emoji' => '🏪'],
        'hoja_poste' => ['label' => 'Hoja en poste',     'emoji' => '📌'],
        'volante' => ['label' => 'Volante / reparto', 'emoji' => '📄'],
        'otro' => ['label' => 'Otro',              'emoji' => '📣'],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(AnuncioFoto::class);
    }

    public static function mesesVidaFotos(): int
    {
        $meses = setting('anuncios_meses_fotos', self::MESES_FOTOS_DEFAULT);

        return is_numeric($meses) && $meses >= 0 ? (int) $meses : self::MESES_FOTOS_DEFAULT;
    }

    /** Anuncios con fotos colocados hace más de $meses meses (o dados de alta, si no tienen fecha). */
    public function scopeParaDepurarFotos(Builder $query, int $meses): Builder
    {
        $limite = now()->subMonths($meses);

        return $query->whereHas('fotos')->where(fn ($q) => $q
            ->where('colocado_en', '<', $limite->toDateString())
            ->orWhere(fn ($q) => $q->whereNull('colocado_en')->where('created_at', '<', $limite)));
    }
}

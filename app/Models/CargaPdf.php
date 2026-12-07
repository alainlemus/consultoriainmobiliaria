<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PDF con varios documentos subido por el asesor. Guarda el análisis por página
 * (miniaturas y propuesta de grupos) hasta que el asesor lo revisa y confirma.
 */
class CargaPdf extends Model
{
    protected $table = 'cargas_pdf';

    protected $fillable = ['expediente_id', 'user_id', 'ruta', 'nombre_original', 'paginas', 'analisis', 'estado', 'confirmado_at'];

    protected function casts(): array
    {
        return ['analisis' => 'array', 'confirmado_at' => 'datetime', 'paginas' => 'integer'];
    }

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(Expediente::class);
    }

    /** Carpeta privada donde viven el original y las miniaturas. */
    public function carpeta(): string
    {
        return "expedientes/{$this->expediente_id}/cargas/{$this->id}";
    }

    public function rutaMiniatura(int $pagina): string
    {
        return $this->carpeta() . "/p{$pagina}.jpg";
    }
}

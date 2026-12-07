<?php

namespace App\Services\PdfCombinado;

use App\Jobs\ExtractPdfDataJob;
use App\Models\CargaPdf;
use App\Models\DocumentoExpediente;
use App\Models\DocumentoRequerido;
use App\Models\Expediente;
use App\Models\User;
use App\Notifications\DocumentosPdfSubidos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Un PDF con todos los documentos del cliente → un documento por tipo.
 *
 * 1. analizar(): guarda el PDF, lee el texto de cada página, hace una miniatura
 *    por página y propone grupos (tipo + páginas). No toca el expediente.
 * 2. confirmar(): con los grupos que revisó el asesor, corta el PDF y crea cada
 *    documento en el checklist, igual que si los hubiera subido uno por uno.
 */
class SeparadorPdfService
{
    private const DISK = 'local';

    public const MAX_PAGINAS = 80;

    public function __construct(
        private ClasificadorPaginas $clasificador,
        private Ghostscript $gs,
        private TextoPdf $texto,
    ) {}

    public function analizar(Expediente $exp, UploadedFile $archivo, User $user): CargaPdf
    {
        // Texto digital de cada página y, para las escaneadas, Google Vision (si está configurado)
        $paginasTexto = $this->texto->paginas($archivo->getRealPath(), self::MAX_PAGINAS);
        $total        = count($paginasTexto);

        if ($total === 0) {
            throw ValidationException::withMessages(['archivo' => 'No pudimos abrir ese PDF. Puede estar dañado o protegido con contraseña.']);
        }
        if ($total > self::MAX_PAGINAS) {
            throw ValidationException::withMessages(['archivo' => 'El PDF tiene ' . $total . ' páginas; el máximo es ' . self::MAX_PAGINAS . '. Divídelo en dos.']);
        }

        $carga = CargaPdf::create([
            'expediente_id'   => $exp->id,
            'user_id'         => $user->id,
            'ruta'            => '',
            'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 250),
            'paginas'         => $total,
            'analisis'        => [],
        ]);

        $disk = Storage::disk(self::DISK);
        try {
            $disk->makeDirectory($carga->carpeta());
            $ruta = $carga->carpeta() . '/original.pdf';
            $disk->putFileAs($carga->carpeta(), $archivo, 'original.pdf');

            $this->gs->miniaturas($disk->path($ruta), $disk->path($carga->carpeta()));

            $carga->update(['ruta' => $ruta, 'analisis' => $this->proponer($exp, $paginasTexto)]);
        } catch (\Throwable $e) {
            // No dejar una carga a medias ni sus archivos
            $disk->deleteDirectory($carga->carpeta());
            $carga->delete();
            throw $e;
        }

        return $carga;
    }

    /**
     * @param  array<int, array{tipo_documento:string, seccion?:?string, paginas:array<int>}>  $grupos
     * @return Collection<int, DocumentoExpediente>
     */
    public function confirmar(CargaPdf $carga, array $grupos, User $user): Collection
    {
        $usadas = [];
        foreach ($grupos as $i => $g) {
            foreach ($g['paginas'] as $p) {
                if ($p < 1 || $p > $carga->paginas) {
                    throw ValidationException::withMessages(["grupos.$i.paginas" => "La página {$p} no existe en el PDF."]);
                }
                if (isset($usadas[$p])) {
                    throw ValidationException::withMessages(["grupos.$i.paginas" => "La página {$p} está en dos documentos."]);
                }
                $usadas[$p] = true;
            }
        }

        // Solo una petición puede tomar la carga: doble toque o reintento por timeout no duplican documentos
        $tomada = CargaPdf::whereKey($carga->id)->where('estado', 'analizado')->update(['estado' => 'procesando']);
        abort_if($tomada === 0, 422, 'Este PDF ya se separó (o se está separando) y sus documentos ya están en el expediente.');

        $disk     = Storage::disk(self::DISK);
        $original = $disk->path($carga->ruta);
        $exp      = $carga->expediente;
        $creados  = collect();
        $archivos = [];

        try {
            // Primero se generan todos los PDF; si uno falla, no se crea nada a medias.
            foreach ($grupos as $g) {
                $nombre     = Str::slug($g['tipo_documento']) . '_' . now()->format('YmdHis') . '_' . Str::lower(Str::random(5)) . '.pdf';
                $ruta       = "expedientes/{$exp->id}/docs/{$nombre}";
                $disk->makeDirectory("expedientes/{$exp->id}/docs");
                $this->gs->extraerPaginas($original, $g['paginas'], $disk->path($ruta));
                $archivos[] = $ruta;
            }

            DB::transaction(function () use ($grupos, $archivos, $exp, $user, $carga, &$creados) {
                foreach ($grupos as $i => $g) {
                    $creados->push($this->crearDocumento($exp, trim($g['tipo_documento']), $g['seccion'] ?? 'acreditado', $archivos[$i], $user));
                }
                $carga->update(['estado' => 'confirmado', 'confirmado_at' => now()]);
            });
        } catch (\Throwable $e) {
            // Nada a medias: se borran los PDF ya generados y la carga vuelve a poder confirmarse
            foreach ($archivos as $ruta) $disk->delete($ruta);
            CargaPdf::whereKey($carga->id)->update(['estado' => 'analizado']);
            throw $e;
        }

        // Las miniaturas y el original ya no hacen falta: cada documento tiene su PDF.
        $disk->deleteDirectory($carga->carpeta());

        if ($creados->isNotEmpty()) {
            User::role('super_admin')->get()->each(fn (User $admin) => $admin->notify(new DocumentosPdfSubidos($exp, $creados->pluck('tipo')->all())));

            if (Cache::add("ocr-expediente-{$exp->id}", true, now()->addMinutes(2))) {
                ExtractPdfDataJob::dispatch($exp->id)->delay(now()->addMinutes(2));
            }
        }

        return $creados;
    }

    /** Opciones de tipo para la pantalla de revisión: el checklist del trámite. */
    public function opciones(Expediente $exp): array
    {
        return $this->checklist($exp)
            ->map(fn (DocumentoRequerido $d) => ['nombre' => $d->nombre, 'seccion' => $d->seccion])
            ->values()->all();
    }

    // ── Internos ──────────────────────────────────────────────────────────────

    private function proponer(Expediente $exp, array $textos): array
    {
        $paginas = [];
        foreach ($textos as $i => $texto) {
            $paginas[] = [
                'numero' => $i + 1,
                'tipo'   => $this->clasificador->tipo($texto),
                'curp'   => $this->clasificador->curp($texto),
            ];
        }

        // El titular: la CURP del expediente o, si no hay, la que más se repite en el PDF.
        $titular = $exp->acreditado_curp
            ?: collect($paginas)->pluck('curp')->filter()->countBy()->sortDesc()->keys()->first();

        $checklist = $this->checklist($exp);
        $grupos    = [];

        foreach ($paginas as &$p) {
            $p['otra_persona'] = $p['curp'] && $titular && $p['curp'] !== strtoupper($titular);
            if (! $p['tipo']) continue;

            $clave = $p['tipo'] . ($p['otra_persona'] ? ':' . $p['curp'] : '');
            if (! isset($grupos[$clave])) {
                [$nombre, $seccion] = $this->nombreEnChecklist($checklist, $p['tipo'], $p['otra_persona']);
                $grupos[$clave] = [
                    'tipo'           => $p['tipo'],
                    'tipo_documento' => $nombre,
                    'seccion'        => $seccion,
                    'otra_persona'   => $p['otra_persona'],
                    'curp'           => $p['otra_persona'] ? $p['curp'] : null,
                    'paginas'        => [],
                ];
            }
            $grupos[$clave]['paginas'][] = $p['numero'];
        }
        unset($p);

        return [
            'paginas'         => array_map(fn ($p) => [
                'numero'       => $p['numero'],
                'tipo'         => $p['tipo'],
                'tipo_label'   => $p['tipo'] ? ClasificadorPaginas::TIPOS[$p['tipo']]['label'] : null,
                'otra_persona' => $p['otra_persona'],
            ], $paginas),
            'grupos'          => array_values($grupos),
            'sin_identificar' => collect($paginas)->whereNull('tipo')->pluck('numero')->values()->all(),
        ];
    }

    /** @return Collection<int, DocumentoRequerido> */
    private function checklist(Expediente $exp): Collection
    {
        if (! $exp->tipo_tramite_id) return collect();

        $orden = ['acreditado' => 0, 'vendedor' => 1, 'vivienda' => 2];

        return DocumentoRequerido::where('tipo_tramite_id', $exp->tipo_tramite_id)
            ->orderBy('orden')
            ->get()
            ->sortBy(fn (DocumentoRequerido $d) => $orden[$d->seccion] ?? 3)
            ->values();
    }

    /**
     * Nombre del checklist que corresponde al tipo detectado. Para el titular evita los
     * de cónyuge/cotitular; para otra persona los prefiere. Sin checklist: la etiqueta genérica.
     *
     * @return array{0:string, 1:string}
     */
    private function nombreEnChecklist(Collection $checklist, string $tipo, bool $otraPersona): array
    {
        $palabras = ClasificadorPaginas::TIPOS[$tipo]['checklist'];
        $esDeOtro = fn (DocumentoRequerido $d) => (bool) preg_match('/CONYUGE|COTITULAR/', ClasificadorPaginas::normalizar($d->nombre));

        $candidatos = $checklist->filter(function (DocumentoRequerido $d) use ($palabras) {
            $n = ClasificadorPaginas::normalizar($d->nombre);

            return collect($palabras)->contains(fn ($w) => (bool) preg_match('/\b' . preg_quote($w, '/') . '\b/', $n));
        });

        $elegido = $otraPersona
            ? ($candidatos->first($esDeOtro) ?? $candidatos->first())
            : ($candidatos->reject($esDeOtro)->first() ?? null);

        // El asesor lo verá en la revisión: si no hay match en el checklist, la etiqueta genérica en «acreditado»
        return $elegido
            ? [$elegido->nombre, $elegido->seccion]
            : [ClasificadorPaginas::TIPOS[$tipo]['label'], 'acreditado'];
    }

    /**
     * Igual que la subida de un documento desde la app: nunca pisa uno existente con archivo
     * (se guarda como «INE (2)»), pero sí llena el lugar de uno solicitado que aún no tenía archivo.
     */
    private function crearDocumento(Expediente $exp, string $tipo, string $seccion, string $ruta, User $user): DocumentoExpediente
    {
        $vacio = DocumentoExpediente::where('expediente_id', $exp->id)
            ->where('tipo', $tipo)->where('seccion', $seccion)->whereNull('ruta_archivo')->first();

        if ($vacio) {
            $vacio->update(['ruta_archivo' => $ruta, 'estado' => 'recibido', 'subido_por_id' => $user->id]);

            return $vacio;
        }

        $final = $tipo;
        for ($n = 2; DocumentoExpediente::where('expediente_id', $exp->id)->where('tipo', $final)->where('seccion', $seccion)->exists(); $n++) {
            $final = "{$tipo} ({$n})";
        }

        return DocumentoExpediente::create([
            'expediente_id' => $exp->id,
            'subido_por_id' => $user->id,
            'tipo'          => $final,
            'nombre'        => $final,
            'seccion'       => $seccion,
            'estado'        => 'recibido',
            'notas'         => 'Separado de un PDF con varios documentos',
            'ruta_archivo'  => $ruta,
        ]);
    }
}

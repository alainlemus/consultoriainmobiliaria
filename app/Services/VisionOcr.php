<?php

namespace App\Services;

use Google\Cloud\Vision\V1\AnnotateImageRequest;
use Google\Cloud\Vision\V1\BatchAnnotateImagesRequest;
use Google\Cloud\Vision\V1\Client\ImageAnnotatorClient;
use Google\Cloud\Vision\V1\Feature;
use Google\Cloud\Vision\V1\Feature\Type;
use Google\Cloud\Vision\V1\Image;
use Illuminate\Support\Facades\Log;

/**
 * Lee el texto de una imagen con Google Cloud Vision (páginas escaneadas o fotos).
 *
 * GOOGLE_VISION_CREDENTIALS acepta: la ruta al JSON de la cuenta de servicio, el JSON
 * pegado tal cual o el JSON en base64 (cómodo para pegarlo en el panel de Dokploy).
 * Sin credenciales, disponible() es false y nadie llama a Google.
 */
class VisionOcr
{
    /** @return array<string, mixed>|string|null */
    public function credenciales(): array|string|null
    {
        $valor = trim((string) config('services.google_vision.credentials'));
        if ($valor === '') return null;

        if (str_starts_with($valor, '{')) {
            return json_decode($valor, true) ?: null;
        }

        if (is_file($valor)) {
            return $valor;
        }

        $decodificado = base64_decode($valor, true);
        if ($decodificado && str_starts_with(trim($decodificado), '{')) {
            return json_decode($decodificado, true) ?: null;
        }

        return null;
    }

    public function disponible(): bool
    {
        return $this->credenciales() !== null && class_exists(ImageAnnotatorClient::class);
    }

    /**
     * Texto de varias imágenes en una sola llamada (máx. 16 por llamada).
     *
     * @param  array<int|string, string>  $imagenes  clave => contenido binario (PNG/JPG)
     * @return array<int|string, string>  clave => texto ('' si no se leyó nada)
     */
    public function leer(array $imagenes): array
    {
        $resultado = array_fill_keys(array_keys($imagenes), '');
        if (! $imagenes || ! $this->disponible()) return $resultado;

        try {
            $client = new ImageAnnotatorClient(['credentials' => $this->credenciales()]);

            // Vision acepta hasta 16 imágenes por llamada: los grupos se mandan todos a la vez
            // (en paralelo) para que un PDF grande no tarde la suma de todas las llamadas.
            $lotes    = array_chunk($imagenes, 16, true);
            $promesas = [];
            foreach ($lotes as $n => $lote) {
                $requests = array_map(fn ($blob) => (new AnnotateImageRequest())
                    ->setImage((new Image())->setContent($blob))
                    ->setFeatures([(new Feature())->setType(Type::DOCUMENT_TEXT_DETECTION)]), array_values($lote));

                $promesas[$n] = $client->batchAnnotateImagesAsync((new BatchAnnotateImagesRequest())->setRequests($requests));
            }

            foreach (\GuzzleHttp\Promise\Utils::settle($promesas)->wait() as $n => $estado) {
                if ($estado['state'] !== 'fulfilled') {
                    Log::warning('Google Vision OCR error en un grupo: ' . ($estado['reason'] instanceof \Throwable ? $estado['reason']->getMessage() : 'desconocido'));
                    continue;
                }
                $respuestas = $estado['value']->getResponses();
                foreach (array_keys($lotes[$n]) as $i => $clave) {
                    $r = $respuestas[$i] ?? null;
                    $resultado[$clave] = ($r && $r->getFullTextAnnotation()) ? $r->getFullTextAnnotation()->getText() : '';
                }
            }

            $client->close();
        } catch (\Throwable $e) {
            Log::warning('Google Vision OCR error: ' . $e->getMessage());
        }

        return $resultado;
    }
}

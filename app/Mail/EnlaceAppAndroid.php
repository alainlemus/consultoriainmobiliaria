<?php

namespace App\Mail;

use App\Models\SolicitudAndroid;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Enlace para instalar la app en Android a quien lo pidió desde el formulario del QR. */
class EnlaceAppAndroid extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public SolicitudAndroid $solicitud) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tu enlace para descargar la app — ' . config('app.name', 'Consultoría Inmobiliaria'),
        );
    }

    public function content(): Content
    {
        $nombre = $this->solicitud->contacto?->nombre;

        return new Content(
            view: 'emails.enlace-app-android',
            with: [
                'nombre' => $nombre ? explode(' ', trim($nombre))[0] : null,
                'link'   => SolicitudAndroid::urlPrueba(),
                'asesor' => $this->solicitud->codigoQr?->asesor?->name,
            ],
        );
    }
}

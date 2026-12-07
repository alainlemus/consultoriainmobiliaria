@extends('emails.layouts.base')
@section('title', 'Tu enlace para descargar la app')
@section('alert', '📱 Ya puedes descargar la app')
@section('alert-class', 'gold')
@php $preheader = 'Abre este correo en tu celular Android para instalar la app.'; @endphp

@section('content')
    <h2>Hola{{ $nombre ? ', ' . $nombre : '' }}.</h2>
    <p>
        Ya te dimos acceso a la app de <strong>Consultoría Inmobiliaria</strong> para Android.
        Desde ahí ves el avance de tu trámite, subes tus documentos y hablas con
        {{ $asesor ? 'tu asesor, ' . $asesor : 'tu asesor' }}.
    </p>

    <p><strong>Cómo instalarla:</strong></p>
    <ol>
        <li>Abre este correo <strong>en tu celular Android</strong>, con la misma cuenta de Google que usas en Play Store.</li>
        <li>Toca el botón y luego <strong>«Convertirte en tester»</strong> (o «Aceptar invitación»).</li>
        <li>Toca <strong>«Descargar en Google Play»</strong> e instala la app.</li>
    </ol>

    <div class="cta">
        <a href="{{ $link }}">Descargar la app</a>
    </div>

    <div class="notice">
        Si Play Store dice que la app no está disponible, espera unos minutos y vuelve a intentarlo:
        a veces el acceso tarda un poco en activarse.
    </div>

    <hr class="divider">

    <p class="small">Si el botón no funciona, copia y pega este enlace en tu navegador:</p>
    <p style="font-size:13px; word-break:break-all; background:#faf8f3; border:1px solid #ede8db; padding:12px 16px; border-radius:14px; font-family:monospace;">{{ $link }}</p>
@endsection

@extends('qr.layout')
@section('titulo', 'Gracias')
@section('contenido')
@php $asesor = $qr->asesor; $tel = preg_replace('/\D/', '', (string) ($asesor?->telefono ?? '')); @endphp
<div class="card">
  <h2>¡Listo{{ $contacto ? ', ' . explode(' ', trim($contacto->nombre))[0] : '' }}!</h2>
  <p class="muted">Ya quedaste registrado. <strong>{{ $asesor?->name ?? 'Tu asesor' }}</strong> se pondrá en contacto contigo para empezar tu trámite.</p>

  @if ($asesor)
    <div class="asesor">
      <div class="ini">{{ mb_strtoupper(mb_substr($asesor->name, 0, 1)) }}</div>
      <div>
        <div style="font-weight:700;">{{ $asesor->name }}</div>
        <div class="muted" style="font-size:13px;">Tu asesor · código <span class="codigo">{{ $qr->codigo }}</span></div>
      </div>
    </div>
    @if ($tel)
      <a class="btn btn-verde" href="https://wa.me/52{{ $tel }}?text={{ urlencode('Hola, acabo de registrarme con tu código ' . $qr->codigo . '. Quiero información de mi crédito.') }}">Escribirle por WhatsApp</a>
      <a class="btn btn-claro" href="tel:{{ $tel }}">Llamarle</a>
    @endif
  @endif

  <h2 style="margin-top:26px; font-size:17px;">Sigue tu trámite desde la app</h2>
  <p class="muted">Ahí ves el avance, subes tus documentos y hablas con tu asesor.</p>
  {{-- En el celular solo su tienda; en computadora (otro) las dos. --}}
  @php
    $verIos     = in_array($plataforma, ['ios', 'otro'], true);
    $verAndroid = in_array($plataforma, ['android', 'otro'], true);
  @endphp
  @if ($verIos && $appStore)
    <a class="btn btn-oscuro" href="{{ $appStore }}">Descargar en App Store</a>
  @elseif ($plataforma === 'ios')
    <a class="btn btn-oscuro" href="{{ route('descargar.app', ['codigo' => $qr->codigo]) }}">Descargar la app</a>
  @endif
  @if ($verAndroid && $playStore)
    <a class="btn btn-oscuro" href="{{ $playStore }}">Descargar en Google Play</a>
  @elseif ($verAndroid)
    {{-- Aún no está publicada en Google Play: pedimos el correo para darlo de alta y mandarle el enlace. --}}
    <div style="margin-top:18px; background:#fdf9f0; border:1px solid #e8d9a8; border-radius:12px; padding:14px;">
      @if ($androidListo)
        <div class="ok">¡Gracias! Te enviaremos a tu correo el enlace para descargar la app en tu Android.</div>
      @else
        <div style="font-weight:700;">{{ $plataforma === 'otro' ? '¿Tienes Android?' : 'La app para Android' }}</div>
        <p class="muted" style="margin:6px 0 0;">Escribe el correo de tu cuenta de Google Play (el que usas en tu celular, normalmente termina en @gmail.com). Te damos acceso y te enviamos el enlace de descarga.</p>
        @error('email_play')
          <div class="error" style="margin-top:10px;">{{ $message }}</div>
        @enderror
        <form method="post" action="{{ route('qr.android', ['codigo' => $qr->codigo]) }}">
          @csrf
          <label for="email_play">Correo de Google Play</label>
          <input id="email_play" type="email" name="email_play" value="{{ old('email_play', $contacto?->email) }}" required autocomplete="email" placeholder="tucorreo@gmail.com">
          <button class="btn btn-oro" type="submit">Enviarme el enlace</button>
        </form>
      @endif
    </div>
  @endif

  @if ($cuentaLista)
    <div class="ok" style="margin-top:18px;">Tu cuenta quedó lista. Descarga la app y entra con tu correo y contraseña: tu asesor ya aparece ahí.</div>
  @elseif ($contacto)
    <details {{ $errors->hasAny(['email', 'password']) ? 'open' : '' }}>
      <summary>Crear mi contraseña para entrar a la app (opcional)</summary>
      <p class="muted" style="margin-top:8px;">Si prefieres, también puedes crear tu cuenta después, desde la app, con este mismo teléfono.</p>
      @if ($errors->hasAny(['email', 'password']))
        <div class="error">{{ $errors->first('email') ?: $errors->first('password') }}</div>
      @endif
      <form method="post" action="{{ route('qr.cuenta', ['codigo' => $qr->codigo]) }}">
        @csrf
        <label for="email">Correo (será tu usuario)</label>
        <input id="email" type="email" name="email" value="{{ old('email', $contacto->email) }}" required autocomplete="email">
        <label for="password">Contraseña (mínimo 8 caracteres)</label>
        <input id="password" type="password" name="password" required autocomplete="new-password">
        <label for="password_confirmation">Repite la contraseña</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
        <button class="btn btn-oro" type="submit">Crear mi cuenta</button>
      </form>
    </details>
  @endif
</div>
@endsection

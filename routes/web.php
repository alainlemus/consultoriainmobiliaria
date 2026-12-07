<?php

use Illuminate\Support\Facades\Route;
use App\Support\AppVersion;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\ContactoController;
use App\Http\Controllers\PropiedadController;
use App\Http\Controllers\ContratosController;
use App\Http\Controllers\ContratoGeneradoWordController;
use App\Http\Controllers\TestimonioPublicoController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\FovisssteController;
use App\Http\Controllers\PaginaSeoController;
use App\Http\Controllers\QrAsesorController;
use App\Http\Controllers\QrProspectoController;
use App\Http\Controllers\EnlacesAppController;
use App\Models\UbicacionFoto;
use Illuminate\Support\Facades\Storage;

use App\Http\Controllers\CargaMasivaController;
use App\Http\Controllers\ExpedienteZipController;

// Alias para que el middleware 'auth' de Laravel redirija al login de Filament
Route::redirect('/login', '/admin/login', 302)->name('login');

// Ruta requerida por Password::sendResetLink() — redirige al reset de Filament con el token
Route::get('/admin/password-reset/reset/{token}', function (string $token) {
    $email = request('email');
    return redirect("/admin/password-reset/reset?token={$token}&email={$email}");
})->name('password.reset');

// Página principal
Route::get('/', [HomeController::class, 'index'])->name('home');

// Sitemap XML
// Versión del despliegue, para monitoreo (sin datos sensibles).
Route::get('/version.json', fn () => response()->json(AppVersion::toArray()))->name('version');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

// Blog / ConsulTips
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

// Contacto (POST) — throttle para frenar envíos masivos de bots
Route::post('/contacto', [ContactoController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contacto.store');

// Landing FOVISSSTE — captación de prospectos (tráfico pagado / orgánico)
Route::get('/fovissste', [FovisssteController::class, 'index'])->name('fovissste.index');
Route::post('/fovissste', [FovisssteController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('fovissste.store');

// Páginas de servicio y de zona (SEO) — contenido en App\Support\PaginasSeo
Route::prefix('servicios')->name('servicios.')->group(function () {
    Route::get('/avaluos-inmobiliarios',    [PaginaSeoController::class, 'servicio'])->defaults('slug', 'avaluos-inmobiliarios')->name('avaluos');
    Route::get('/credito-infonavit',        [PaginaSeoController::class, 'servicio'])->defaults('slug', 'credito-infonavit')->name('infonavit');
    Route::get('/escrituracion-y-gestoria', [PaginaSeoController::class, 'servicio'])->defaults('slug', 'escrituracion-y-gestoria')->name('escrituracion');
});
Route::prefix('consultoria-inmobiliaria')->name('zonas.')->group(function () {
    Route::get('/huejutla-hidalgo',     [PaginaSeoController::class, 'zona'])->defaults('slug', 'huejutla-hidalgo')->name('huejutla');
    Route::get('/pachuca-hidalgo',      [PaginaSeoController::class, 'zona'])->defaults('slug', 'pachuca-hidalgo')->name('pachuca');
    Route::get('/huasteca-veracruzana', [PaginaSeoController::class, 'zona'])->defaults('slug', 'huasteca-veracruzana')->name('veracruz');
    Route::get('/san-luis-potosi',      [PaginaSeoController::class, 'zona'])->defaults('slug', 'san-luis-potosi')->name('slp');
});

// Propiedades
Route::get('/propiedades', [PropiedadController::class, 'index'])->name('propiedades.index');
Route::get('/propiedades/{slug}', [PropiedadController::class, 'show'])->name('propiedades.show');

// Aviso de privacidad
Route::view('/aviso-de-privacidad', 'pages.aviso-privacidad')->name('aviso.privacidad');

// Eliminación de datos (requerido por Google Play)
Route::view('/eliminacion-de-datos', 'pages.eliminacion-datos')->name('datos.eliminacion');

// Descarga de la app móvil (asesores y clientes)
Route::view('/descargar-app', 'pages.descargar-app')->name('descargar.app');

// QR de asesor impreso en publicidad: cuenta el escaneo y manda a la tienda
Route::get('/a/{codigo}', [QrAsesorController::class, 'redirigir'])->name('qr.asesor');

// Para que la liga del QR abra la app ya instalada (iOS universal links / Android app links)
Route::get('/.well-known/apple-app-site-association', [EnlacesAppController::class, 'apple'])->name('enlaces.apple');
Route::get('/.well-known/assetlinks.json',            [EnlacesAppController::class, 'android'])->name('enlaces.android');

// Formulario del prospecto al que manda el QR (sin instalar nada) y su página de gracias
Route::get('/qr/{codigo}',          [QrProspectoController::class, 'formulario'])->name('qr.formulario');
Route::post('/qr/{codigo}',         [QrProspectoController::class, 'store'])->middleware('throttle:5,1')->name('qr.formulario.store');
Route::get('/qr/{codigo}/gracias',  [QrProspectoController::class, 'gracias'])->name('qr.gracias');
Route::post('/qr/{codigo}/cuenta',  [QrProspectoController::class, 'cuenta'])->middleware('throttle:5,1')->name('qr.cuenta');
Route::post('/qr/{codigo}/android', [QrProspectoController::class, 'android'])->middleware('throttle:5,1')->name('qr.android');

// Descargas del QR para imprenta (panel, autenticado)
Route::middleware(['web', 'auth'])->prefix('admin/qr-asesor')->name('qr.asesor.')->group(function () {
    Route::get('/{codigoQr}/png', [QrAsesorController::class, 'png'])->name('png');
    Route::get('/{codigoQr}/svg', [QrAsesorController::class, 'svg'])->name('svg');
    Route::get('/{codigoQr}/pdf', [QrAsesorController::class, 'pdf'])->name('pdf');
});

// Reportes KPIs (solo super_admin — protegido en el controller)

// Contratos PDF por expediente
// Pagaré (PDF o Word) con los datos del acreditado
Route::middleware(['web', 'auth'])->prefix('admin/pagare')->name('pagare.')->group(function () {
    Route::get('/expediente/{expediente}', [\App\Http\Controllers\PagareController::class, 'expediente'])->name('expediente');
    Route::get('/contrato-generado/{contrato}', [\App\Http\Controllers\PagareController::class, 'contratoGenerado'])->name('contrato_generado');
    Route::get('/contrato-generado/{contrato}/regresion-fases', [\App\Http\Controllers\PagareController::class, 'regresionFases'])->name('regresion_fases');
});

Route::middleware(['web', 'auth'])->prefix('admin/contratos')->name('contratos.')->group(function () {
    Route::get('/{expediente}/prestacion-servicios',[ContratosController::class, 'prestacionServicios'])->name('prestacion_servicios');
    Route::get('/{expediente}/convenio-honorarios', [ContratosController::class, 'convenioHonorarios'])->name('convenio_honorarios');
    Route::get('/{expediente}/carta-mandato',       [ContratosController::class, 'cartaMandato'])->name('carta_mandato');
});

// Exportación a Word de contratos generados desde la app
Route::middleware(['web', 'auth'])->prefix('admin/contratos-generados')->name('contratos_generados.')->group(function () {
    Route::get('/{contratoGenerado}/word', [ContratoGeneradoWordController::class, 'export'])->name('word');
});

// Formulario de testimonio con token de un solo uso (7 días de vigencia)
// Solo accesible con el link único enviado por email al acreditado
Route::get('/testimonio/gracias',     [TestimonioPublicoController::class, 'gracias'])->name('testimonio.gracias');
Route::get('/testimonio/{token}',     [TestimonioPublicoController::class, 'show'])->name('testimonio.show');
Route::post('/testimonio/{token}',    [TestimonioPublicoController::class, 'store'])->name('testimonio.store');

// Fotos de visitas — solo super_admin autenticado en Filament
Route::middleware(['web', 'auth'])->get('/admin/ubicaciones/fotos/{fotoId}', function (int $fotoId) {
    abort_unless(auth()->user()?->hasRole('super_admin'), 403);

    $foto = UbicacionFoto::findOrFail($fotoId);

    if (! Storage::disk('local')->exists($foto->ruta)) {
        abort(404);
    }

    return response()->file(
        Storage::disk('local')->path($foto->ruta),
        ['Content-Type' => $foto->mime ?? 'image/jpeg']
    );
})->name('admin.ubicacion.foto');

// Carga masiva de carpeta → crea expediente
Route::middleware(['web', 'auth'])
    ->post('/admin/expedientes/upload-carpeta', [CargaMasivaController::class, 'store'])
    ->name('filament.admin.resources.expedientes.crear-desde-carpeta.upload');

// Subida individual de archivo (paso 1 del proceso de carga masiva)
Route::middleware(['web', 'auth'])
    ->post('/admin/expedientes/upload-archivo', [CargaMasivaController::class, 'uploadArchivo'])
    ->name('filament.admin.resources.expedientes.crear-desde-carpeta.upload-archivo');

// Descargar carpeta completa del expediente como ZIP
Route::middleware(['web', 'auth'])
    ->get('/admin/expedientes/{expediente}/descargar-zip', [ExpedienteZipController::class, 'descargar'])
    ->name('expediente.descargar.zip');

// Misma carpeta, con enlace firmado y temporal (llega por correo al administrador desde la app)
Route::middleware(['web', 'signed'])
    ->get('/carpeta-expediente/{expediente}/descargar', [ExpedienteZipController::class, 'descargarFirmado'])
    ->name('expediente.carpeta.firmada');

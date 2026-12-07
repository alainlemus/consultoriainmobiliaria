<?php

namespace Tests\Feature;

use App\Filament\Resources\SolicitudAndroidResource;
use App\Mail\EnlaceAppAndroid;
use App\Models\CodigoQr;
use App\Models\Configuracion;
use App\Models\SolicitudAndroid;
use App\Models\User;
use App\Notifications\SolicitudAndroidNueva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Página de gracias del QR: muestra solo la tienda del celular y, mientras la app
 * no está en Google Play, pide el correo de Google Play a quien tiene Android.
 */
class QrAccesoAndroidTest extends TestCase
{
    use RefreshDatabase;

    private const UA_ANDROID = 'Mozilla/5.0 (Linux; Android 13; SM-A135M) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36';
    private const UA_IPHONE  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';
    private const UA_PC      = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Safari/605.1.15';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake(); Mail::fake(); Http::fake();

        Role::firstOrCreate(['name' => 'asesor', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['activo' => true]);
        $this->admin->assignRole('super_admin');
        $juan = User::factory()->create(['activo' => true, 'name' => 'Juan Pérez']);
        $juan->assignRole('asesor');
        CodigoQr::create(['asesor_id' => $juan->id, 'codigo' => 'JUAN01', 'medio' => 'todos']);

        $this->tiendas(play: null, app: 'https://apps.apple.com/mx/app/ci/id123');
    }

    private function tiendas(?string $play, ?string $app): void
    {
        Configuracion::set('play_store_url', $play ?? 'https://google.com.mx');
        Configuracion::set('app_store_url', $app ?? 'https://google.com.mx');
        Cache::flush();
    }

    private function registrarse(): void
    {
        $this->post('/qr/JUAN01', [
            'nombre' => 'María Hernández', 'telefono' => '7719998888', 'credito' => 'FOVISSSTE', 'privacidad' => '1',
        ]);
    }

    private function gracias(string $ua): string
    {
        return $this->withHeader('User-Agent', $ua)->get('/qr/JUAN01/gracias')->assertOk()->getContent();
    }

    public function test_iphone_solo_ve_app_store(): void
    {
        $html = $this->gracias(self::UA_IPHONE);

        $this->assertStringContainsString('Descargar en App Store', $html);
        $this->assertStringNotContainsString('Correo de Google Play', $html);
        $this->assertStringNotContainsString('Descargar en Google Play', $html);
    }

    public function test_android_sin_play_store_ve_el_formulario_del_correo(): void
    {
        $html = $this->gracias(self::UA_ANDROID);

        $this->assertStringContainsString('Correo de Google Play', $html);
        $this->assertStringNotContainsString('Descargar en App Store', $html);
    }

    public function test_android_con_play_store_ve_el_boton_normal_y_no_el_formulario(): void
    {
        $this->tiendas(play: 'https://play.google.com/store/apps/details?id=com.consultoriainmobiliaria.app', app: null);

        $html = $this->gracias(self::UA_ANDROID);

        $this->assertStringContainsString('Descargar en Google Play', $html);
        $this->assertStringNotContainsString('Correo de Google Play', $html);
    }

    public function test_en_computadora_ve_app_store_y_el_formulario_de_android(): void
    {
        $html = $this->gracias(self::UA_PC);

        $this->assertStringContainsString('Descargar en App Store', $html);
        $this->assertStringContainsString('¿Tienes Android?', $html);
    }

    public function test_dejar_el_correo_guarda_la_solicitud_ligada_al_prospecto_y_avisa_al_admin(): void
    {
        $this->registrarse();

        $this->withHeader('User-Agent', self::UA_ANDROID)
            ->post('/qr/JUAN01/android', ['email_play' => ' Maria@Gmail.com '])
            ->assertRedirect(route('qr.gracias', ['codigo' => 'JUAN01']));

        $solicitud = SolicitudAndroid::sole();
        $this->assertSame('maria@gmail.com', $solicitud->email);
        $this->assertSame('María Hernández', $solicitud->contacto?->nombre);
        $this->assertNull($solicitud->enlace_enviado_at);
        Notification::assertSentTo($this->admin, SolicitudAndroidNueva::class);

        // Pedirlo otra vez no duplica ni vuelve a avisar
        $this->post('/qr/JUAN01/android', ['email_play' => 'maria@gmail.com']);
        $this->assertSame(1, SolicitudAndroid::count());
        Notification::assertSentToTimes($this->admin, SolicitudAndroidNueva::class, 1);
    }

    public function test_correo_invalido_no_guarda_nada(): void
    {
        $this->post('/qr/JUAN01/android', ['email_play' => 'no-es-correo'])->assertSessionHasErrors('email_play');
        $this->assertSame(0, SolicitudAndroid::count());
    }

    public function test_enviar_enlace_manda_el_correo_y_marca_como_enviada(): void
    {
        Configuracion::set('play_testing_url', 'https://play.google.com/apps/testing/com.consultoriainmobiliaria.app');
        $solicitud = SolicitudAndroid::create(['email' => 'maria@gmail.com']);

        $this->actingAs($this->admin);
        $this->assertTrue(SolicitudAndroidResource::enviarEnlace($solicitud));

        Mail::assertSent(EnlaceAppAndroid::class, fn ($m) => $m->hasTo('maria@gmail.com'));
        $this->assertNotNull($solicitud->fresh()->enlace_enviado_at);
        $this->assertSame($this->admin->id, $solicitud->fresh()->enviado_por);
        $this->assertStringContainsString(
            'play.google.com/apps/testing/com.consultoriainmobiliaria.app',
            (new EnlaceAppAndroid($solicitud))->render()
        );
    }

    public function test_solo_el_super_admin_ve_la_lista(): void
    {
        $this->actingAs($this->admin)->get('/admin/solicitudes-android')->assertOk();

        $asesor = User::role('asesor')->first();
        $this->actingAs($asesor)->get('/admin/solicitudes-android')->assertForbidden();
    }
}

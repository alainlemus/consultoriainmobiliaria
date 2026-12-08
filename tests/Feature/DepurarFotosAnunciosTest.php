<?php

namespace Tests\Feature;

use App\Filament\Resources\AnuncioResource\Pages\ListAnuncios;
use App\Models\Anuncio;
use App\Models\AnuncioFoto;
use App\Models\Configuracion;
use App\Models\Ubicacion;
use App\Models\UbicacionFoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Fotos de anuncios con más de N meses: se borran del disco y el anuncio queda como histórico.
 */
class DepurarFotosAnunciosTest extends TestCase
{
    use RefreshDatabase;

    private User $asesor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->asesor = User::factory()->create(['activo' => true]);
    }

    private function anuncio(string $colocado): Anuncio
    {
        $a = Anuncio::create([
            'user_id' => $this->asesor->id, 'latitud' => 20.1, 'longitud' => -98.7,
            'tipo' => 'lona', 'estado' => 'activo', 'colocado_en' => $colocado,
        ]);
        foreach ([1, 2] as $n) {
            Storage::disk('local')->put("anuncios/{$a->id}/fotos/f{$n}.jpg", str_repeat('x', 1000));
            Storage::disk('local')->put("anuncios/{$a->id}/fotos/thumbs/f{$n}.jpg", 'x');
            AnuncioFoto::create([
                'anuncio_id' => $a->id, 'ruta' => "anuncios/{$a->id}/fotos/f{$n}.jpg",
                'ruta_thumb' => "anuncios/{$a->id}/fotos/thumbs/f{$n}.jpg", 'mime' => 'image/jpeg',
            ]);
        }

        return $a;
    }

    public function test_borra_las_fotos_viejas_y_deja_el_anuncio_como_historico(): void
    {
        $viejo = $this->anuncio(now()->subMonths(4)->toDateString());
        $nuevo = $this->anuncio(now()->subMonths(2)->toDateString());

        $this->artisan('anuncios:depurar-fotos')->assertSuccessful();

        $viejo->refresh();
        $this->assertNotNull($viejo->fotos_depuradas_en);
        $this->assertSame('retirado', $viejo->estado);
        $this->assertSame(0, $viejo->fotos()->count());
        $this->assertFalse(Storage::disk('local')->exists("anuncios/{$viejo->id}"));

        $nuevo->refresh();
        $this->assertNull($nuevo->fotos_depuradas_en);
        $this->assertSame('activo', $nuevo->estado);
        $this->assertSame(2, $nuevo->fotos()->count());
        $this->assertTrue(Storage::disk('local')->exists("anuncios/{$nuevo->id}/fotos/f1.jpg"));
    }

    public function test_prueba_no_borra_nada_y_respeta_los_meses_del_panel(): void
    {
        $a = $this->anuncio(now()->subMonths(4)->toDateString());

        $this->artisan('anuncios:depurar-fotos --dry-run')
            ->expectsOutputToContain('[Prueba] Se depurarían: 1 anuncios, 2 fotos')
            ->assertSuccessful();
        $this->assertSame(2, $a->fotos()->count());

        Configuracion::set('anuncios_meses_fotos', '6');
        $this->artisan('anuncios:depurar-fotos')->assertSuccessful();
        $this->assertSame(2, $a->fotos()->count());

        Configuracion::set('anuncios_meses_fotos', '0'); // desactivado
        $this->artisan('anuncios:depurar-fotos --meses=0')->expectsOutputToContain('desactivada')->assertSuccessful();
        $this->assertSame(2, $a->fotos()->count());
    }

    public function test_no_toca_las_fotos_de_ubicaciones(): void
    {
        $u = Ubicacion::create(['user_id' => $this->asesor->id, 'latitud' => 20.1, 'longitud' => -98.7]);
        $u->forceFill(['created_at' => now()->subYear()])->save();
        Storage::disk('local')->put('ubicaciones/1/f.jpg', 'x');
        UbicacionFoto::create(['ubicacion_id' => $u->id, 'ruta' => 'ubicaciones/1/f.jpg', 'mime' => 'image/jpeg']);
        $this->anuncio(now()->subYear()->toDateString());

        $this->artisan('anuncios:depurar-fotos')->assertSuccessful();

        $this->assertSame(1, UbicacionFoto::count());
        $this->assertTrue(Storage::disk('local')->exists('ubicaciones/1/f.jpg'));
    }

    public function test_el_super_admin_cambia_los_meses_en_el_panel(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create(['activo' => true]);
        $admin->assignRole('super_admin');
        Permission::firstOrCreate(['name' => 'ViewAny:Anuncio', 'guard_name' => 'web']);
        $admin->givePermissionTo('ViewAny:Anuncio');
        $this->actingAs($admin);

        Livewire::test(ListAnuncios::class)
            ->callAction('vida_fotos', ['meses' => 6])
            ->assertHasNoActionErrors();

        $this->assertSame(6, Anuncio::mesesVidaFotos());
    }

    public function test_el_mapa_de_la_app_avisa_que_las_fotos_se_depuraron(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $this->asesor->assignRole('super_admin');
        $this->anuncio(now()->subMonths(4)->toDateString());
        $this->artisan('anuncios:depurar-fotos');

        Sanctum::actingAs($this->asesor);
        $this->getJson('/api/v1/anuncios/mapa')->assertOk()
            ->assertJsonPath('data.0.fotos', [])
            ->assertJsonPath('data.0.fotos_depuradas_en', now()->toDateString());
    }
}

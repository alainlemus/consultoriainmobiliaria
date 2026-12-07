<?php

namespace App\Filament\Pages;

use App\Models\Configuracion;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

class AppMovilSettings extends Page
{
    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasRole('super_admin');
    }

    protected static string | \BackedEnum | null $navigationIcon  = 'heroicon-o-device-phone-mobile';
    protected static ?string $navigationLabel = 'App móvil';
    protected static ?string $title           = 'App móvil — Tiendas de descarga';
    protected static string | \UnitEnum | null $navigationGroup = 'Configuración del sitio';
    protected static ?int    $navigationSort  = 13;
    protected string $view = 'filament.pages.app-movil-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            // Genéricas mientras la app no esté publicada en las tiendas —
            // actualizar aquí en cuanto se suba a producción.
            'app_store_url'  => setting('app_store_url', 'https://google.com.mx'),
            'play_store_url' => setting('play_store_url', 'https://google.com.mx'),
            'play_testing_url' => setting('play_testing_url', \App\Models\SolicitudAndroid::URL_PRUEBA_DEFAULT),
            'screenshot_login_ios'      => setting('screenshot_login_ios'),
            'screenshot_cliente_android' => setting('screenshot_cliente_android'),
            'apple_team_id'   => setting('apple_team_id', '7CKS7PY2UG'),
            'android_sha256'  => setting('android_sha256', \App\Http\Controllers\EnlacesAppController::ANDROID_SHA256),
            ...collect(\App\Support\SeguimientoExpediente::PASOS)
                ->mapWithKeys(fn ($p, $k) => ["seguimiento_msg_{$k}" => setting("seguimiento_msg_{$k}", $p['mensaje'])])
                ->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                \Filament\Schemas\Components\Section::make('Enlaces de descarga')
                    ->description('URLs que se muestran en la página pública de descarga de la app. Mientras la app no esté publicada, deja una URL genérica (ej. https://google.com.mx) para que los botones no queden rotos; actualízalas en cuanto la app esté disponible en cada tienda.')
                    ->schema([
                        Forms\Components\TextInput::make('app_store_url')
                            ->label('App Store (iOS)')
                            ->url()
                            ->required()
                            ->prefix('🍎')
                            ->placeholder('https://apps.apple.com/mx/app/tu-app/idXXXXXXXXX')
                            ->maxLength(255)
                            ->validationMessages([
                                'required' => 'La URL de App Store es obligatoria.',
                                'url'      => 'Debe ser una URL válida.',
                            ]),

                        Forms\Components\TextInput::make('play_store_url')
                            ->label('Google Play (Android)')
                            ->url()
                            ->required()
                            ->prefix('🤖')
                            ->placeholder('https://play.google.com/store/apps/details?id=com.tu.app')
                            ->maxLength(255)
                            ->validationMessages([
                                'required' => 'La URL de Google Play es obligatoria.',
                                'url'      => 'Debe ser una URL válida.',
                            ]),

                        Forms\Components\TextInput::make('play_testing_url')
                            ->label('Enlace de prueba de Google Play (mientras no esté publicada)')
                            ->url()
                            ->required()
                            ->prefix('🧪')
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->helperText('Mientras «Google Play (Android)» tenga la URL genérica, el formulario del QR pide el correo de Google Play a quien tiene Android (CRM → Acceso Android) y este es el enlace que se le envía. Play Console → Probar y lanzar → Prueba → (tu canal) → Testers → «Copiar vínculo». En cuanto pongas la URL real de Google Play, el formulario muestra el botón de descarga normal.'),
                    ])->columns(2),

                \Filament\Schemas\Components\Section::make('Capturas de pantalla')
                    ->description('Se muestran en los mockups de teléfono de la página pública de descarga. Sube una captura vertical de pantalla completa (relación ~9:19); si dejas alguna vacía, se usa la más reciente ya publicada.')
                    ->schema([
                        Forms\Components\FileUpload::make('screenshot_login_ios')
                            ->label('Captura — iPhone (pantalla de acceso)')
                            ->image()
                            ->imagePreviewHeight('280')
                            ->disk('public')
                            ->directory('site/app-screenshots')
                            ->helperText('Formato PNG o JPG. Se recorta desde arriba dentro del marco del teléfono.'),

                        Forms\Components\FileUpload::make('screenshot_cliente_android')
                            ->label('Captura — Android (portal del cliente)')
                            ->image()
                            ->imagePreviewHeight('280')
                            ->disk('public')
                            ->directory('site/app-screenshots')
                            ->helperText('Formato PNG o JPG. Se recorta desde arriba dentro del marco del teléfono.'),
                    ])->columns(2),

                \Filament\Schemas\Components\Section::make('Abrir la app desde la liga del QR')
                    ->description('Con estos datos, quien ya tiene la app instalada y escanea un QR de asesor abre la app directo en vez del navegador. Se publican en /.well-known/ del dominio; iOS y Android los leen al instalar la app.')
                    ->schema([
                        Forms\Components\TextInput::make('apple_team_id')
                            ->label('Team ID de Apple')
                            ->placeholder('7CKS7PY2UG')
                            ->maxLength(10)
                            ->rule('regex:/^[A-Z0-9]{10}$/')
                            ->validationMessages(['regex' => 'Son 10 letras o números en mayúsculas, como aparece en developer.apple.com → Membership.'])
                            ->helperText('developer.apple.com → Account → Membership details → Team ID.'),

                        Forms\Components\Textarea::make('android_sha256')
                            ->label('Huella SHA-256 de la clave de firma (Google Play)')
                            ->rows(3)
                            ->placeholder('A1:B2:C3:… (32 pares separados por dos puntos)')
                            ->helperText('Play Console → Probar y lanzar → Configuración → Integridad de la app → Firma de apps → «Certificado de la clave de firma de la app». Si hay más de una, una por línea. Vacío: la liga abre el navegador en Android.'),
                    ])->columns(2),

                \Filament\Schemas\Components\Section::make('Mensajes al acreditado por paso del trámite')
                    ->description('El seguimiento del trámite tiene 7 pasos fijos que avanzan solos. Al llegar a cada paso, el acreditado recibe este texto como notificación y lo ve como guía en su app. Edítalo con tus palabras.')
                    ->schema(
                        collect(\App\Support\SeguimientoExpediente::PASOS)->map(fn ($p, $k) =>
                            Forms\Components\Textarea::make("seguimiento_msg_{$k}")
                                ->label(\App\Support\SeguimientoExpediente::orden($k) . '. ' . $p['nombre'])
                                ->rows(2)
                                ->maxLength(500)
                                ->required()
                        )->values()->all()
                    )->columns(1),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        foreach ($state as $clave => $valor) {
            Configuracion::set($clave, $valor);
        }

        foreach (array_keys($state) as $clave) {
            Cache::forget("config_{$clave}");
        }

        Notification::make()
            ->title('URLs de las tiendas guardadas correctamente.')
            ->success()
            ->send();
    }

    protected function getFormActions(): array
    {
        return [];
    }
}

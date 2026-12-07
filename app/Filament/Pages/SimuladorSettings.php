<?php

namespace App\Filament\Pages;

use App\Models\Configuracion;
use App\Services\Simulador\CalculadoraFovissste;
use App\Services\UmaService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Parámetros del simulador FOVISSSTE (app y panel). Cambian con las reglas de
 * FOVISSSTE y la SOFOM, así que se editan aquí sin tocar código. La UMA tiene su
 * propia página (Configuración CRM → UMA) y se actualiza sola en enero-febrero.
 */
class SimuladorSettings extends Page
{
    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasRole('super_admin');
    }

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';
    protected static ?string $navigationLabel                = 'Simulador FOVISSSTE';
    protected static ?string $title                          = 'Simulador FOVISSSTE — parámetros';
    protected static string|\UnitEnum|null $navigationGroup  = 'Configuración CRM';
    protected static ?int $navigationSort                    = 11;
    protected string $view = 'filament.pages.simulador-settings';

    public ?array $data = [];

    /** Campo del formulario => [clave en parametros(), multiplicador para mostrar]. */
    private const CAMPOS = [
        'descuento_nomina'       => 100,
        'aportacion'             => 100,
        'descuento_pension'      => 100,
        'plazo_maximo'           => 1,
        'plazo_pensionados'      => 1,
        'tope_uma_veces'         => 1,
        'tope_pesos'             => 1,
        'tope_pensionados_veces' => 1,
        'infonavit_escrituras'   => 100,
    ];

    public function mount(): void
    {
        $p = CalculadoraFovissste::parametros();
        $datos = [];
        foreach (self::CAMPOS as $campo => $mult) {
            $datos[$campo] = round($p[$campo] * $mult, 4);
        }
        foreach (['uma' => $p['tasas']['uma'], 'pesos' => $p['tasas']['pesos'], 'mujeres' => $p['programas']['mujeres']['tasa']] as $clave => $r) {
            foreach (['min', 'max', 'default'] as $k) {
                $datos["tasa_{$clave}_{$k}"] = $r[$k];
            }
        }
        $this->form->fill($datos);
    }

    public function form(Schema $schema): Schema
    {
        $pct = fn (string $campo, string $label, string $ayuda) => Forms\Components\TextInput::make($campo)
            ->label($label)->numeric()->suffix('%')->minValue(0)->maxValue(100)->required()->helperText($ayuda);
        $tasa = fn (string $prefijo, string $titulo) => Section::make($titulo)->columns(3)->schema([
            Forms\Components\TextInput::make("{$prefijo}_min")->label('Mínima')->numeric()->suffix('%')->minValue(0)->maxValue(30)->required(),
            Forms\Components\TextInput::make("{$prefijo}_max")->label('Máxima')->numeric()->suffix('%')->minValue(0)->maxValue(30)->required()
                ->gte("{$prefijo}_min")->validationMessages(['gte' => 'La máxima no puede ser menor que la mínima.']),
            Forms\Components\TextInput::make("{$prefijo}_default")->label('Sugerida')->numeric()->suffix('%')->required()
                ->gte("{$prefijo}_min")->lte("{$prefijo}_max")
                ->validationMessages(['gte' => 'La sugerida debe estar entre la mínima y la máxima.', 'lte' => 'La sugerida debe estar entre la mínima y la máxima.']),
        ]);

        return $schema->schema([
            Section::make('Descuentos')
                ->description('Confirmado por la SOFOM: al trabajador se le descuenta el 30 % del sueldo base en cada plaza activa (dos descuentos quincenales) y su neto debe alcanzar para ese descuento. La dependencia aporta además el 5 % a la subcuenta, que también abona al crédito.')
                ->columns(3)
                ->schema([
                    $pct('descuento_nomina', 'Descuento al trabajador', 'Del sueldo base de cotización.'),
                    $pct('aportacion', 'Aportación de la dependencia', 'Se suma al pago para calcular el monto.'),
                    $pct('descuento_pension', 'Descuento a pensionados', 'De la pensión mensual.'),
                ]),

            Section::make('Plazo y topes')
                ->description(fn () => 'UMA mensual vigente: $' . number_format(UmaService::getUmaMensual(), 2) . ' (se cambia en Configuración CRM → UMA).')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('plazo_maximo')->label('Plazo máximo (activos)')->numeric()->suffix('años')->minValue(1)->maxValue(40)->required(),
                    Forms\Components\TextInput::make('plazo_pensionados')->label('Plazo para pensionados')->numeric()->suffix('años')->minValue(1)->maxValue(40)->required(),
                    Forms\Components\TextInput::make('tope_uma_veces')->label('Tope del crédito en UMA')->numeric()->minValue(1)->suffix('veces UMA mensual')->required()
                        ->helperText(fn ($state) => is_numeric($state) ? '= $' . number_format($state * UmaService::getUmaMensual(), 2) : null),
                    Forms\Components\TextInput::make('tope_pesos')->label('Tope del crédito en pesos')->numeric()->minValue(1)->prefix('$')->required(),
                    Forms\Components\TextInput::make('tope_pensionados_veces')->label('Tope para pensionados')->numeric()->minValue(1)->suffix('veces UMA mensual')->required()
                        ->helperText('Por confirmar: publicado en medios, no en la ficha oficial.'),
                ]),

            Section::make('Crédito conyugal INFONAVIT + FOVISSSTE')
                ->description('FOVISSSTE presta el 100 %; del crédito INFONAVIT del cónyuge se toma una parte para las escrituras (SOFOM).')
                ->schema([
                    $pct('infonavit_escrituras', 'Parte del crédito INFONAVIT que se va a escrituras', 'Por confirmar con la SOFOM.'),
                ]),

            $tasa('tasa_uma', 'Tasa — crédito en UMA (general)'),
            $tasa('tasa_pesos', 'Tasa — crédito en pesos'),
            $tasa('tasa_mujeres', 'Tasa — FOVISSSTE Mujeres (crédito en UMA)'),
        ])->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        // Los porcentajes se guardan tal cual (30 = 30 %); parametros() los divide entre 100
        foreach ($state as $clave => $valor) {
            Configuracion::set("simulador_{$clave}", $valor);
        }

        Notification::make()->title('Parámetros del simulador guardados.')->body('La app y el panel ya calculan con estos valores.')->success()->send();
    }
}

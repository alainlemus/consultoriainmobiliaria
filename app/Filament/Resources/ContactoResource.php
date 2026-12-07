<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContactoResource\Actions\EnviarEmailMasivoBulkAction;
use App\Filament\Resources\ContactoResource\Pages;
use App\Models\Contacto;
use App\Models\Expediente;
use App\Models\User;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Notifications\Notification;
use Filament\Actions\Action as NotifAction;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ContactoResource extends Resource
{
    public static function canViewAny(): bool
    {
        return auth()->check() && auth()->user()->can('ViewAny:Contacto');
    }

    protected static ?string $model = Contacto::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationLabel = 'Prospectos';
    protected static string | \UnitEnum | null $navigationGroup = 'CRM';
    protected static ?int $navigationSort = 1;
    protected static ?string $modelLabel = 'Prospecto';
    protected static ?string $pluralModelLabel = 'Prospectos';

    public static function getGloballySearchableAttributes(): array
    {
        return ['nombre', 'email', 'telefono', 'curp', 'mensaje'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->nombre ?: 'Prospecto sin nombre';
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Email'    => $record->email ?? '—',
            'Teléfono' => $record->telefono ?? '—',
            'Servicio' => ucfirst($record->servicio ?? '—'),
            'Estado'   => ucfirst(str_replace('_', ' ', $record->estado_prospecto ?? '—')),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        if ($record->estado_prospecto === 'convertido') {
            return static::getUrl('view', ['record' => $record]);
        }
        return static::getUrl('edit', ['record' => $record]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        // Solo el asesor ve únicamente sus propios prospectos
        if (Auth::check() && Auth::user()->hasRole('asesor')) {
            $query->where('asesor_id', Auth::id());
        }

        // Excluir prospectos que ya no son prospectos activos (los que ya son
        // cliente viven en Expedientes).
        $query->whereNotIn('estado_prospecto', ['convertido', 'descartado'])
              ->whereDoesntHave('expedientes');

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        // Igual que en Expedientes: muestra el total de prospectos activos
        // que aparecen en el listado (respeta el alcance por asesor).
        $count = static::getEloquentQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return Auth::user()?->hasRole('asesor') ? 'warning' : 'danger';
    }

    /* ──────────────────────────────────────────────────────────── FORM ── */

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            // ── Aviso de campos obligatorios (solo al crear) ──────────────
            Forms\Components\Placeholder::make('_aviso_campos_requeridos')
                ->label('')
                ->columnSpanFull()
                ->visible(fn ($livewire) => $livewire instanceof \App\Filament\Resources\ContactoResource\Pages\CreateContacto)
                ->content(new \Illuminate\Support\HtmlString(
                    '<div style="display:flex;align-items:flex-start;gap:10px;background:#fefce8;border:1px solid #fde047;border-radius:8px;padding:12px 16px;">'
                    . '<svg xmlns="http://www.w3.org/2000/svg" style="width:20px;height:20px;flex-shrink:0;color:#ca8a04;margin-top:1px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>'
                    . '<div>'
                    . '<p style="font-size:13px;font-weight:600;color:#92400e;margin:0 0 4px 0;">Campos obligatorios <span style="color:#dc2626;">*</span></p>'
                    . '<p style="font-size:12px;color:#78350f;margin:0;">Los campos marcados con <strong style="color:#dc2626;">*</strong> son obligatorios para guardar el prospecto: <strong>Nombre</strong> y <strong>Teléfono</strong>.</p>'
                    . '</div>'
                    . '</div>'
                )),

            \Filament\Schemas\Components\Section::make('Datos del Prospecto')
                ->description('Información de contacto y gestión.')
                ->schema([
                    Forms\Components\TextInput::make('nombre')
                        ->label('Nombre')->required()->live(onBlur: true)->maxLength(255)
                        ->validationMessages([
                            'required' => 'El nombre del prospecto es obligatorio.',
                            'max'      => 'El nombre no puede superar los 255 caracteres.',
                        ]),
                    Forms\Components\TextInput::make('curp')
                        ->label('CURP (opcional)')
                        ->nullable()
                        ->maxLength(18)
                        ->placeholder('LOHA850101HDFPLN02')
                        ->columnSpanFull()
                        ->rules([
                            fn (?Contacto $record): \Closure =>
                                function (string $attribute, $value, \Closure $fail) use ($record) {
                                    if (blank($value)) {
                                        return;
                                    }
                                    $duplicado = Contacto::buscarDuplicado(null, $value, $record?->id);
                                    if ($duplicado) {
                                        $fail("Ya existe un prospecto con esta CURP: \"{$duplicado->nombre}\"" . ($duplicado->asesor?->name ? " (asignado a {$duplicado->asesor->name})" : '') . '.');
                                    }
                                },
                        ]),
                    Forms\Components\FileUpload::make('foto')
                        ->label('Foto del prospecto')
                        ->image()
                        ->disk('public')
                        ->directory('contactos/fotos')
                        ->imagePreviewHeight('120')
                        ->nullable()
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('telefono')
                        ->label('Teléfono')->required()->live(onBlur: true)->tel()
                        ->regex('/^\d{10}$/')->maxLength(10)
                        ->rules([
                            fn (?Contacto $record): \Closure =>
                                function (string $attribute, $value, \Closure $fail) use ($record) {
                                    $duplicado = Contacto::buscarDuplicado($value, null, $record?->id);
                                    if ($duplicado) {
                                        $fail("Ya existe un prospecto con este teléfono: \"{$duplicado->nombre}\"" . ($duplicado->asesor?->name ? " (asignado a {$duplicado->asesor->name})" : '') . '.');
                                    }
                                },
                        ])
                        ->validationMessages([
                            'required' => 'El teléfono es obligatorio.',
                            'regex'    => 'El teléfono debe tener exactamente 10 dígitos.',
                            'max'      => 'El teléfono no puede superar los 10 dígitos.',
                        ]),
                    Forms\Components\TextInput::make('email')
                        ->label('Correo')->email()->maxLength(150)
                        ->validationMessages([
                            'email' => 'Ingresa un correo electrónico válido (ej: usuario@dominio.com).',
                            'max'   => 'El correo no puede superar los 150 caracteres.',
                        ]),
                    // El servicio de interés es siempre Crédito FOVISSSTE: valor fijo, también en prospectos existentes.
                    Forms\Components\Select::make('servicio')
                        ->label('Servicio de interés')
                        ->options(['FOVISSSTE' => 'Crédito FOVISSSTE'])
                        ->default('FOVISSSTE')
                        ->formatStateUsing(fn () => 'FOVISSSTE')
                        ->disabled()
                        ->dehydrated()
                        ->dehydrateStateUsing(fn () => 'FOVISSSTE')
                        ->live(),
                    Forms\Components\TextInput::make('nss')
                        ->label('NSS (Número de Seguridad Social)')
                        ->nullable()
                        ->maxLength(15)
                        ->placeholder('12345678901')
                        ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => strtolower((string)($get('servicio') ?? '')) === 'infonavit')
                        ->columnSpanFull(),
                    Forms\Components\Select::make('estado_prospecto')
                        ->label('Estado del prospecto')
                        ->options([
                            'nuevo'            => 'Nuevo',
                            'contactado'       => 'Contactado',
                            'precalificado'    => 'Precalificado',
                            'pendiente_cierre' => 'Pendiente de cierre (con gestor)',
                            'contrato_firmado' => 'Contrato firmado',
                            'convertido'       => 'Convertido a expediente',
                            'descartado'       => 'Descartado',
                        ])
                        ->default('nuevo')
                        ->hint('Actualiza conforme avance el proceso'),
                    Forms\Components\Select::make('estado')
                        ->label('Estado (interno)')
                        ->options([
                            'nuevo'      => 'Nuevo',
                            'en_proceso' => 'En proceso',
                            'atendido'   => 'Atendido',
                        ])
                        ->default('nuevo')
                        ->hidden(),
                    Forms\Components\Select::make('origen')
                        ->label('Origen')
                        ->options([
                            'sitio_web'         => 'Sitio web',
                            'landing_fovissste' => 'Landing FOVISSSTE',
                            'admin'             => 'Admin (super_admin)',
                            'asesor'            => 'Asesor',
                            'campo'             => 'Campo / visita directa',
                            'referido'          => 'Referido',
                            'whatsapp'          => 'WhatsApp',
                            'app_movil'         => 'App móvil — Asesor',
                            'app_acreditado'    => 'App móvil — Acreditado',
                        'qr'                => 'QR impreso',
                            'qr'                => 'QR impreso (lona, tarjeta…)',
                            'otro'              => 'Otro',
                        ])
                        ->default(function () {
                            $user = Auth::user();
                            if (! $user) return 'otro';
                            return $user->hasRole('super_admin') ? 'admin' : 'asesor';
                        })
                        ->disabled(fn ($livewire) => $livewire instanceof \Filament\Resources\Pages\EditRecord)
                        ->dehydrated(fn ($livewire) => ! ($livewire instanceof \Filament\Resources\Pages\EditRecord))
                        ->hint(fn ($livewire) => ($livewire instanceof \Filament\Resources\Pages\EditRecord)
                            ? 'El origen no se puede cambiar una vez creado el prospecto.'
                            : null
                        ),
                    Forms\Components\Select::make('asesor_id')
                        ->label('Asesor asignado')
                        ->options(User::where('activo', true)->role('asesor')->pluck('name', 'id'))
                        ->searchable()
                        ->nullable()
                        ->default(fn () => Auth::user()?->hasRole('asesor') ? Auth::id() : null)
                        ->disabled(fn () => Auth::user()?->hasRole('asesor'))
                        ->dehydrated(fn ($livewire) => ! (
                            Auth::user()?->hasRole('asesor') &&
                            $livewire instanceof \Filament\Resources\Pages\EditRecord
                        ))
                        ->visible(fn () => Auth::user()?->hasAnyRole(['super_admin', 'asesor'])),
                    Forms\Components\DatePicker::make('fecha_primer_contacto')
                        ->label('Fecha primer contacto')
                        ->default(now())
                        ->beforeOrEqual('today')
                        ->validationMessages([
                            'before_or_equal' => 'La fecha de primer contacto no puede ser futura.',
                        ]),
                    Forms\Components\Textarea::make('mensaje')
                        ->label('Mensaje')->rows(3)->columnSpanFull()
                        ->hint('Mensaje del prospecto (sitio web, WhatsApp u otro canal)'),
                    Forms\Components\Textarea::make('notas')
                        ->label('Notas internas')->rows(3)->columnSpanFull(),
                ])->columns(2),

            // ── Sección visible solo cuando está pendiente de cierre ──────
            \Filament\Schemas\Components\Section::make('Cierre con el gestor')
                ->description('Indica cómo el gestor debe contactar o reunirse con el prospecto para cerrar.')
                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => in_array($get('estado_prospecto'), ['pendiente_cierre', 'contrato_firmado', 'convertido']))
                ->schema([
                    Forms\Components\Select::make('modalidad_cierre')
                        ->label('Modalidad de cierre')
                        ->options([
                            'telefono'        => 'Llamada telefónica',
                            'cita_oficina'    => 'Cita en oficina',
                            'visita_domicilio'=> 'Visita a domicilio',
                            'whatsapp'        => 'WhatsApp',
                        ])
                        ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('estado_prospecto') === 'pendiente_cierre')
                        ->validationMessages([
                            'required' => 'La modalidad de cierre es obligatoria cuando el estado es "Pendiente de cierre".',
                        ]),
                    Forms\Components\Placeholder::make('fecha_envio_dueno_display')
                        ->label('Enviado al gestor')
                        ->content(fn ($record) => $record?->fecha_envio_dueno?->format('d/m/Y H:i') ?? '—'),
                    Forms\Components\Textarea::make('notas_cierre')
                        ->label('Notas para el gestor')
                        ->rows(3)->columnSpanFull()
                        ->hint('Ej: vive en col. Magisterio, disponible de 6pm en adelante, ya revisó su crédito FOVISSSTE'),
                ])->columns(2)->collapsible(),

            // ── Precalificación FOVISSSTE ────────────────────────────────
            \Filament\Schemas\Components\Section::make('Precalificación FOVISSSTE')
                ->description('Datos del simulador FOVISSSTE para estimar el crédito disponible.')
                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => strtolower((string)($get('servicio') ?? '')) === 'fovissste')
                ->schema([
                    Forms\Components\Select::make('estado_uso_credito')
                        ->label('Estado donde usará el crédito')
                        ->options(self::estadosMexico())
                        ->searchable()->nullable(),
                    Forms\Components\TextInput::make('municipio_uso_credito')
                        ->label('Municipio donde usará el crédito')
                        ->nullable()->maxLength(100),
                    Forms\Components\Select::make('estado_residencia')
                        ->label('Estado de residencia actual')
                        ->options(self::estadosMexico())
                        ->searchable()->nullable(),
                    Forms\Components\Select::make('regimen_pensionario')
                        ->label('Régimen pensionario')
                        ->options([
                            'decimo_transitorio' => 'Décimo Transitorio (anterior a 2007)',
                            'cuenta_individual'  => 'Cuenta Individual (posterior a 2007)',
                        ])
                        ->nullable()->placeholder('Seleccionar régimen'),
                    Forms\Components\Toggle::make('tiene_discapacidad')
                        ->label('¿Tiene alguna discapacidad?')
                        ->default(false),

                    Forms\Components\Placeholder::make('link_fovissste')
                        ->label('Simulador oficial')->columnSpanFull()
                        ->content(function (\Filament\Schemas\Components\Utilities\Get $get): \Illuminate\Support\HtmlString {
                            $curp = strtoupper(trim($get('curp') ?? ''));
                            $hint = $curp
                                ? "<span class='text-xs text-gray-500 ml-2'>CURP: <strong>{$curp}</strong></span>"
                                : "<span class='text-xs text-gray-400 ml-2'>Captura la CURP en los datos del prospecto</span>";
                            return new \Illuminate\Support\HtmlString(
                                '<div class="flex flex-wrap gap-3 items-center">'
                                .'<a href="https://inscripcioncontinua.fovissste.gob.mx/simulador/" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold text-white bg-green-700 hover:bg-green-800 transition-colors shadow-sm">Abrir Simulador FOVISSSTE</a>'
                                .$hint.'</div>'
                            );
                        }),

                    Forms\Components\FileUpload::make('simulador_screenshot')
                        ->label('Captura del simulador')
                        ->image()->disk('public')->directory('contactos/simulador')
                        ->imagePreviewHeight('220')->nullable()
                        ->helperText('Captura de pantalla del resultado del Simulador FOVISSSTE.')
                        ->columnSpanFull(),
                ])->columns(2)->collapsible(),

            // ── Precalificación INFONAVIT ────────────────────────────────
            \Filament\Schemas\Components\Section::make('Precalificación INFONAVIT')
                ->description('Datos para estimar el crédito INFONAVIT del prospecto.')
                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => strtolower((string)($get('servicio') ?? '')) === 'infonavit')
                ->schema([
                    Forms\Components\Select::make('estado_uso_credito')
                        ->label('Estado donde usará el crédito')
                        ->options(self::estadosMexico())
                        ->searchable()->nullable(),
                    Forms\Components\TextInput::make('municipio_uso_credito')
                        ->label('Municipio donde usará el crédito')
                        ->nullable()->maxLength(100),

                    Forms\Components\Placeholder::make('link_infonavit')
                        ->label('Portal oficial')->columnSpanFull()
                        ->content(function (\Filament\Schemas\Components\Utilities\Get $get): \Illuminate\Support\HtmlString {
                            $nss = trim($get('nss') ?? '');
                            $hint = $nss
                                ? "<span class='text-xs text-gray-500 ml-2'>NSS: <strong>{$nss}</strong></span>"
                                : "<span class='text-xs text-gray-400 ml-2'>Captura el NSS en los datos del prospecto</span>";
                            return new \Illuminate\Support\HtmlString(
                                '<div class="flex flex-wrap gap-3 items-center">'
                                .'<a href="https://micuenta.infonavit.org.mx/" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold text-white bg-red-700 hover:bg-red-800 transition-colors shadow-sm">Abrir Mi Cuenta INFONAVIT</a>'
                                .$hint.'</div>'
                            );
                        }),

                    Forms\Components\FileUpload::make('simulador_screenshot')
                        ->label('Captura del portal')
                        ->image()->disk('public')->directory('contactos/simulador')
                        ->imagePreviewHeight('220')->nullable()
                        ->helperText('Captura de pantalla del resultado de Mi Cuenta INFONAVIT.')
                        ->columnSpanFull(),
                ])->columns(2)->collapsible(),
        ]);
    }

    /* ─────────────────────────────────────────────────────────── TABLE ── */

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('foto')
                    ->label('')
                    ->disk('public')
                    ->circular()
                    ->defaultImageUrl(fn () => null)
                    ->width(36)->height(36)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('nombre')
                    ->label('Nombre')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('telefono')
                    ->label('Teléfono'),
                Tables\Columns\TextColumn::make('email')
                    ->label('Correo')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('curp')
                    ->label('CURP')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->fontFamily('mono')
                    ->placeholder('Sin CURP')
                    ->copyable()
                    ->copyMessage('CURP copiada'),
                Tables\Columns\BadgeColumn::make('origen')
                    ->label('Origen')
                    ->colors([
                        'gray'    => 'sitio_web',
                        'danger'  => 'landing_fovissste',
                        'primary' => 'campo',
                        'success' => 'referido',
                        'warning' => 'whatsapp',
                        'info'    => 'admin',
                        'info'    => 'asesor',
                        'primary' => 'app_movil',
                        'success' => 'app_acreditado',
                        'warning' => 'qr',
                    ])
                    ->formatStateUsing(fn ($state, $record) => match($state) {
                        'sitio_web'         => 'Sitio web',
                        'landing_fovissste' => '🎯 Landing FOVISSSTE',
                        'campo'             => 'Campo',
                        'referido'          => 'Referido',
                        'whatsapp'          => 'WhatsApp',
                        'app_movil'         => '📱 App — ' . ($record->asesor?->name ?? 'Asesor'),
                        'app_acreditado'    => '👤 App — Acreditado',
                        'qr'                => '🔳 QR ' . ($record->codigoQr?->codigo ?? '') . ' — ' . ($record->asesor?->name ?? 'Asesor'),
                        'admin'             => 'CRM — ' . ($record->asesor?->name ?? 'Admin'),
                        'asesor'            => 'CRM — ' . ($record->asesor?->name ?? 'Asesor'),
                        default             => 'Otro',
                    }),
                Tables\Columns\BadgeColumn::make('estado_prospecto')
                    ->label('Estado')
                    ->colors([
                        'gray'    => 'nuevo',
                        'primary' => 'contactado',
                        'warning' => 'precalificado',
                        'danger'  => 'pendiente_cierre',
                        'info'    => 'contrato_firmado',
                        'success' => 'convertido',
                        'gray'    => 'descartado',
                    ])
                    ->formatStateUsing(fn ($state) => match($state) {
                        'nuevo'            => 'Nuevo',
                        'contactado'       => 'Contactado',
                        'precalificado'    => 'Precalificado',
                        'pendiente_cierre' => '⏳ Pendiente cierre',
                        'contrato_firmado' => 'Contrato firmado',
                        'convertido'       => 'Convertido',
                        'descartado'       => 'Descartado',
                        default            => $state,
                    }),
                Tables\Columns\TextColumn::make('estado_ubicacion')
                    ->label('Entidad')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('simulador_screenshot')
                    ->label('Captura')
                    ->formatStateUsing(fn ($state) => $state ? '📸 Sí' : '—')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('asesor.name')
                    ->label('Asesor')
                    ->placeholder('Sin asesor asignado')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Fecha')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('conflicto')
                    ->label('Conflicto de asesor')
                    ->placeholder('Todos')
                    ->trueLabel('Solo con conflicto')
                    ->falseLabel('Sin conflicto')
                    ->queries(
                        true:  fn (Builder $q) => $q->whereNotNull('asesor_conflicto_id'),
                        false: fn (Builder $q) => $q->whereNull('asesor_conflicto_id'),
                    )
                    ->visible(fn () => Auth::user()?->hasRole('super_admin')),
                Tables\Filters\SelectFilter::make('estado_prospecto')
                    ->label('Estado')
                    ->options([
                        'nuevo'            => 'Nuevo',
                        'contactado'       => 'Contactado',
                        'precalificado'    => 'Precalificado',
                        'pendiente_cierre' => 'Pendiente de cierre',
                        'contrato_firmado' => 'Contrato firmado',
                        'convertido'       => 'Convertido',
                        'descartado'       => 'Descartado',
                    ]),
                Tables\Filters\SelectFilter::make('origen')
                    ->label('Origen')
                    ->options([
                        'sitio_web'         => 'Sitio web',
                        'landing_fovissste' => 'Landing FOVISSSTE',
                        'campo'             => 'Campo',
                        'referido'          => 'Referido',
                        'whatsapp'          => 'WhatsApp',
                        'app_movil'         => 'App móvil — Asesor',
                        'app_acreditado'    => 'App móvil — Acreditado',
                        'qr'                => 'QR impreso',
                        'admin'             => 'CRM — Admin',
                        'asesor'            => 'CRM — Asesor',
                        'otro'              => 'Otro',
                    ]),
                Tables\Filters\SelectFilter::make('asesor_id')
                    ->label('Asesor')
                    ->options(User::pluck('name', 'id'))
                    ->visible(fn () => Auth::user()?->hasRole('super_admin')),
            ])
            ->actions([
                // ── Conflicto: el acreditado llegó con el QR de otro asesor ──
                \Filament\Actions\Action::make('resolver_conflicto')
                    ->label('Resolver conflicto')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('warning')
                    ->visible(fn (Contacto $record) => Auth::user()?->hasRole('super_admin') && $record->asesor_conflicto_id)
                    ->modalHeading('¿A quién corresponde este prospecto?')
                    ->modalDescription(fn (Contacto $record) => "Está asignado a {$record->asesor?->name}, pero se registró en la app con el código QR de {$record->asesorConflicto?->name}.")
                    ->form(fn (Contacto $record) => [
                        Forms\Components\Radio::make('decision')
                            ->label('Decisión')
                            ->options([
                                'mantener' => 'Mantener a ' . ($record->asesor?->name ?? 'el asesor actual'),
                                'cambiar'  => 'Pasarlo a ' . ($record->asesorConflicto?->name ?? 'el asesor del QR'),
                            ])
                            ->default('mantener')
                            ->required(),
                    ])
                    ->action(function (Contacto $record, array $data) {
                        app(\App\Services\AsignacionAsesorQr::class)->resolverConflicto($record, $data['decision']);
                        \Filament\Notifications\Notification::make()->title('Conflicto resuelto.')->success()->send();
                    }),
                // ── Acción principal del asesor: iniciar gestión ──────────
                \Filament\Actions\Action::make('enviar_dueno')
                    ->label('Iniciar expediente')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->visible(fn (Contacto $record) =>
                        Auth::user()?->hasRole('asesor') &&
                        in_array($record->estado_prospecto, ['nuevo', 'contactado', 'precalificado'])
                    )
                    ->modalHeading('Iniciar expediente del prospecto')
                    ->modalDescription('Se registrará el inicio de la gestión comercial con el prospecto.')
                    ->modalSubmitActionLabel('Sí, iniciar')
                    ->form([
                        Forms\Components\Select::make('modalidad_cierre')
                            ->label('Modalidad de contacto')
                            ->options([
                                'telefono'         => 'Llamada telefónica',
                                'cita_oficina'     => 'Cita en oficina',
                                'visita_domicilio' => 'Visita a domicilio',
                                'whatsapp'         => 'WhatsApp',
                            ])
                            ->required()
                            ->validationMessages([
                                'required' => 'Debes seleccionar una modalidad de contacto.',
                            ]),
                        Forms\Components\Textarea::make('notas_cierre')
                            ->label('Notas de gestión')
                            ->rows(3)
                            ->placeholder('Ej: vive en col. Magisterio, disponible por las tardes, ya revisó su crédito FOVISSSTE…')
                            ->helperText('Cualquier detalle relevante sobre el prospecto.'),
                    ])
                    ->action(function (Contacto $record, array $data) {
                        $record->update([
                            'estado_prospecto'  => 'pendiente_cierre',
                            'modalidad_cierre'  => $data['modalidad_cierre'],
                            'notas_cierre'      => $data['notas_cierre'] ?? null,
                            'fecha_envio_dueno' => now(),
                        ]);

                        $modalidadLabel = match($data['modalidad_cierre']) {
                            'telefono'         => 'Llamada telefónica',
                            'cita_oficina'     => 'Cita en oficina',
                            'visita_domicilio' => 'Visita a domicilio',
                            'whatsapp'         => 'WhatsApp',
                            default            => $data['modalidad_cierre'],
                        };

                        $asesorNombre = Auth::user()->name;

                        // Notificar a todos los super_admin usando clase de notificación
                        $admins = User::role('super_admin')->get();
                        foreach ($admins as $admin) {
                            $admin->notify(new \App\Notifications\ProspectoIniciandoGestion(
                                $record,
                                $modalidadLabel,
                                $data['notas_cierre'] ?? null,
                                $asesorNombre,
                            ));
                        }

                        Notification::make()
                            ->title('Gestión iniciada')
                            ->body('El prospecto ' . $record->nombre . ' ha sido marcado como pendiente de cierre.')
                            ->success()
                            ->send();
                    }),

                // Botones solo para super_admin
                \Filament\Actions\Action::make('iniciar_expediente')
                    ->label('Iniciar Expediente')
                    ->icon('heroicon-o-document-plus')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('¿Iniciar expediente con este prospecto?')
                    ->modalDescription('Se creará un nuevo expediente vinculado a este contacto.')
                    ->action(function (Contacto $record) {
                        // Evitar duplicados
                        if (Expediente::where('contacto_id', $record->id)->exists()) {
                            Notification::make()
                                ->title('Ya existe un expediente para este prospecto.')
                                ->warning()
                                ->send();
                            return;
                        }
                        Expediente::create([
                            'contacto_id'         => $record->id,
                            'asesor_id'           => $record->asesor_id ?? Auth::id(),
                            'acreditado_nombre'   => $record->nombre,
                            'acreditado_telefono' => $record->telefono,
                            'acreditado_email'    => $record->email,
                            'acreditado_curp'     => $record->curp,
                            'tipo_tramite_id'     => 1,
                            'etapa_tramite_id'    => 1,
                            'estado'              => 'en_proceso',
                        ]);
                        $record->update(['estado_prospecto' => 'convertido']);
                        Notification::make()
                            ->title('Expediente creado correctamente.')
                            ->success()
                            ->send();
                    })
                    ->visible(fn (Contacto $record) => Auth::user()?->hasRole('super_admin')
                        && ! in_array($record->estado_prospecto, ['convertido', 'descartado'])),

                \Filament\Actions\ActionGroup::make([

                \Filament\Actions\Action::make('descartar')
                    ->label('No cerró')
                    ->icon('heroicon-o-x-circle')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('¿El prospecto no cerró?')
                    ->modalDescription('El prospecto regresará a estado "Descartado".')
                    ->action(fn (Contacto $record) => $record->update(['estado_prospecto' => 'descartado']))
                    ->visible(fn () => Auth::user()?->hasRole('super_admin')),
                \Filament\Actions\DeleteAction::make()
                    ->visible(fn () => Auth::user()?->hasRole('super_admin')),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Más acciones'),

                \Filament\Actions\EditAction::make()
                    ->visible(fn (Contacto $record) =>
                        Auth::user()?->hasRole('super_admin') ||
                        ! in_array($record->estado_prospecto, ['pendiente_cierre', 'contrato_firmado', 'convertido'])
                    ),
            ])
            ->bulkActions([
                \Filament\Actions\BulkActionGroup::make([
                    EnviarEmailMasivoBulkAction::make(),
                    \Filament\Actions\DeleteBulkAction::make()
                        ->visible(fn () => Auth::user()?->hasRole('super_admin')),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            ContactoResource\RelationManagers\SimulacionesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListContactos::route('/'),
            'create' => Pages\CreateContacto::route('/create'),
            'view'   => Pages\ViewContacto::route('/{record}'),
            'edit'   => Pages\EditContacto::route('/{record}/edit'),
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function estadosMexico(): array
    {
        return [
            'Aguascalientes'     => 'Aguascalientes',
            'Baja California'    => 'Baja California',
            'Baja California Sur'=> 'Baja California Sur',
            'Campeche'           => 'Campeche',
            'Chiapas'            => 'Chiapas',
            'Chihuahua'          => 'Chihuahua',
            'Ciudad de México'   => 'Ciudad de México',
            'Coahuila'           => 'Coahuila',
            'Colima'             => 'Colima',
            'Durango'            => 'Durango',
            'Guanajuato'         => 'Guanajuato',
            'Guerrero'           => 'Guerrero',
            'Hidalgo'            => 'Hidalgo',
            'Jalisco'            => 'Jalisco',
            'México'             => 'Estado de México',
            'Michoacán'          => 'Michoacán',
            'Morelos'            => 'Morelos',
            'Nayarit'            => 'Nayarit',
            'Nuevo León'         => 'Nuevo León',
            'Oaxaca'             => 'Oaxaca',
            'Puebla'             => 'Puebla',
            'Querétaro'          => 'Querétaro',
            'Quintana Roo'       => 'Quintana Roo',
            'San Luis Potosí'    => 'San Luis Potosí',
            'Sinaloa'            => 'Sinaloa',
            'Sonora'             => 'Sonora',
            'Tabasco'            => 'Tabasco',
            'Tamaulipas'         => 'Tamaulipas',
            'Tlaxcala'           => 'Tlaxcala',
            'Veracruz'           => 'Veracruz',
            'Yucatán'            => 'Yucatán',
            'Zacatecas'          => 'Zacatecas',
        ];
    }
}

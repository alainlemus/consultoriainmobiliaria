<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SolicitudAndroidResource\Pages;
use App\Mail\EnlaceAppAndroid;
use App\Models\SolicitudAndroid;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Personas con Android que pidieron la app desde el formulario del QR mientras no
 * está publicada en Google Play. El super admin agrega el correo a los testers en
 * Play Console y desde aquí les manda el enlace de descarga.
 */
class SolicitudAndroidResource extends Resource
{
    protected static ?string $model = SolicitudAndroid::class;
    protected static ?string $slug = 'solicitudes-android';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-device-phone-mobile';
    protected static ?string $navigationLabel = 'Acceso Android';
    protected static string | \UnitEnum | null $navigationGroup = 'CRM';
    protected static ?int $navigationSort = 6;
    protected static ?string $modelLabel = 'solicitud de Android';
    protected static ?string $pluralModelLabel = 'Acceso Android';

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pendientes = SolicitudAndroid::pendientes()->count();

        return $pendientes > 0 ? (string) $pendientes : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Manda el enlace y marca como enviada. Devuelve false si el correo falló. */
    public static function enviarEnlace(SolicitudAndroid $solicitud): bool
    {
        try {
            Mail::to($solicitud->email)->send(new EnlaceAppAndroid($solicitud));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        $solicitud->update(['enlace_enviado_at' => now(), 'enviado_por' => auth()->id()]);

        return true;
    }

    private const AVISO_TESTERS = 'Antes de enviar, agrega el correo a la lista de testers en Play Console (Probar y lanzar → Prueba → tu canal → Testers). Si no está en la lista, el enlace le dirá que la app no está disponible.';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('email')
                    ->label('Correo de Google Play')
                    ->copyable()
                    ->copyMessage('Correo copiado')
                    ->searchable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('contacto.nombre')
                    ->label('Prospecto')
                    ->placeholder('—')
                    ->searchable(),

                Tables\Columns\TextColumn::make('codigoQr.asesor.name')
                    ->label('Asesor (QR)')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Pidió')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('enlace_enviado_at')
                    ->label('Enlace enviado')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Pendiente')
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'warning')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('enviado')
                    ->label('Enlace')
                    ->placeholder('Todas')
                    ->trueLabel('Enviado')
                    ->falseLabel('Pendiente')
                    ->queries(
                        true: fn ($q) => $q->whereNotNull('enlace_enviado_at'),
                        false: fn ($q) => $q->whereNull('enlace_enviado_at'),
                    ),
            ])
            ->actions([
                Action::make('enviar')
                    ->label(fn (SolicitudAndroid $record) => $record->enlace_enviado_at ? 'Reenviar enlace' : 'Enviar enlace')
                    ->icon('heroicon-o-paper-airplane')
                    ->color(fn (SolicitudAndroid $record) => $record->enlace_enviado_at ? 'gray' : 'primary')
                    ->requiresConfirmation()
                    ->modalHeading(fn (SolicitudAndroid $record) => 'Enviar enlace a ' . $record->email)
                    ->modalDescription(self::AVISO_TESTERS)
                    ->modalSubmitActionLabel('Ya lo agregué, enviar')
                    ->action(function (SolicitudAndroid $record) {
                        if (self::enviarEnlace($record)) {
                            Notification::make()->title('Enlace enviado a ' . $record->email)->success()->send();
                        } else {
                            Notification::make()->title('No se pudo enviar el correo. Intenta de nuevo.')->danger()->send();
                        }
                    }),

                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkAction::make('enviarSeleccionados')
                    ->label('Enviar enlace')
                    ->icon('heroicon-o-paper-airplane')
                    ->requiresConfirmation()
                    ->modalDescription(self::AVISO_TESTERS)
                    ->modalSubmitActionLabel('Ya los agregué, enviar')
                    ->action(function (Collection $records) {
                        $ok = $records->filter(fn (SolicitudAndroid $s) => self::enviarEnlace($s))->count();
                        $fallos = $records->count() - $ok;

                        Notification::make()
                            ->title("Enlace enviado a {$ok} " . ($ok === 1 ? 'persona' : 'personas') . ($fallos ? " · {$fallos} con error" : ''))
                            ->color($fallos ? 'warning' : 'success')
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSolicitudesAndroid::route('/'),
        ];
    }
}

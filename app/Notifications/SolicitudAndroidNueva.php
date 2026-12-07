<?php

namespace App\Notifications;

use App\Models\SolicitudAndroid;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** A los super_admin: alguien con Android pidió la app desde el formulario del QR. */
class SolicitudAndroidNueva extends Notification
{
    use Queueable;

    public function __construct(public SolicitudAndroid $solicitud) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $nombre = $this->solicitud->contacto?->nombre ?? 'Una persona';

        return FilamentNotification::make()
            ->title('📱 Pidieron la app para Android')
            ->body("**{$nombre}** dejó su correo de Google Play: {$this->solicitud->email}. Agrégalo a los testers en Play Console y envíale el enlace.")
            ->info()
            ->icon('heroicon-o-device-phone-mobile')
            ->actions([
                Action::make('ver')
                    ->label('Ver solicitudes')
                    ->url(url('/admin/solicitudes-android'))
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }
}

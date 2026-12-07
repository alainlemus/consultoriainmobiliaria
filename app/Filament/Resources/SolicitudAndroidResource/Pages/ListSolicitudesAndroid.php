<?php

namespace App\Filament\Resources\SolicitudAndroidResource\Pages;

use App\Filament\Resources\SolicitudAndroidResource;
use Filament\Resources\Pages\ListRecords;

class ListSolicitudesAndroid extends ListRecords
{
    protected static string $resource = SolicitudAndroidResource::class;

    public function getSubheading(): ?string
    {
        return 'Personas con Android que pidieron la app desde el formulario del QR. Agrega su correo a los testers en Play Console y luego envíales el enlace.';
    }
}

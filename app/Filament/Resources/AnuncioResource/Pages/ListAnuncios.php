<?php

namespace App\Filament\Resources\AnuncioResource\Pages;

use App\Filament\Resources\AnuncioResource;
use App\Models\Anuncio;
use App\Models\Configuracion;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListAnuncios extends ListRecords
{
    protected static string $resource = AnuncioResource::class;

    protected function getHeaderActions(): array
    {
        // Los anuncios se crean solo desde la app móvil; aquí solo se ajusta cuánto viven sus fotos.
        return [
            Action::make('vida_fotos')
                ->label('Vida de las fotos')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->visible(fn () => auth()->user()?->hasRole('super_admin'))
                ->modalHeading('Vida de las fotos de los anuncios')
                ->modalDescription(function () {
                    $meses = Anuncio::mesesVidaFotos();
                    if ($meses < 1) {
                        return 'Ahora las fotos no se borran nunca.';
                    }

                    $pendientes = Anuncio::paraDepurarFotos($meses)->count();

                    return "Cada noche se borran las fotos de los anuncios colocados hace más de {$meses} meses. "
                        .'El anuncio queda como histórico (ubicación, tipo, asesor y fechas) y se marca como retirado. '
                        ."Hoy hay {$pendientes} anuncios con fotos que ya pasaron ese tiempo. "
                        .'Las fotos de ubicaciones de prospectos no se tocan.';
                })
                ->fillForm(fn () => ['meses' => Anuncio::mesesVidaFotos()])
                ->form([
                    TextInput::make('meses')
                        ->label('Meses que se guardan las fotos')
                        ->helperText('0 = no borrar nunca. Borrar fotos no tiene vuelta atrás.')
                        ->numeric()->integer()->minValue(0)->maxValue(60)->required(),
                ])
                ->action(function (array $data) {
                    Configuracion::set('anuncios_meses_fotos', (string) (int) $data['meses']);
                    Notification::make()->title('Guardado')->success()->send();
                }),
        ];
    }
}

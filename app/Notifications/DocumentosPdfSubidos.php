<?php

namespace App\Notifications;

use App\Channels\PushChannel;
use App\Models\Expediente;
use App\Notifications\Concerns\SendsPushNotification;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Al super_admin: un asesor subió un PDF con varios documentos y ya quedaron separados. */
class DocumentosPdfSubidos extends Notification
{
    use Queueable;
    use SendsPushNotification;

    /** @param array<int, string> $tipos */
    public function __construct(public Expediente $expediente, public array $tipos) {}

    public function via(object $notifiable): array
    {
        return array_filter(['database', $this->viaPush() ? PushChannel::class : null]);
    }

    private function resumen(): string
    {
        $n = count($this->tipos);

        return $n === 1 ? '1 documento' : "{$n} documentos";
    }

    public function toDatabase(object $notifiable): array
    {
        $folio = $this->expediente->folio ?? "#{$this->expediente->id}";

        return FilamentNotification::make()
            ->title('📄 Documentos recibidos (' . $this->resumen() . ')')
            ->body("Se subieron para el expediente {$folio} ({$this->expediente->acreditado_nombre}): " . implode(', ', $this->tipos) . '.')
            ->info()
            ->icon('heroicon-o-paper-clip')
            ->actions([
                Action::make('ver')
                    ->label('Ver expediente')
                    ->url(url("/admin/expedientes/{$this->expediente->id}/edit"))
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    protected function pushTitle(): string
    {
        return '📄 ' . ucfirst($this->resumen()) . ' recibidos — ' . ($this->expediente->folio ?? "#{$this->expediente->id}");
    }

    protected function pushBody(): string
    {
        return "{$this->expediente->acreditado_nombre}: " . implode(', ', $this->tipos);
    }

    protected function pushData(): array
    {
        return ['screen' => 'expedientes', 'expediente_id' => (string) $this->expediente->id];
    }
}

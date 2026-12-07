<?php

namespace App\Filament\Resources\ContactoResource\RelationManagers;

use App\Models\Simulacion;
use App\Services\Simulador\CalculadoraFovissste;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Simulaciones de crédito que el asesor hizo en la app para este prospecto (solo lectura). */
class SimulacionesRelationManager extends RelationManager
{
    protected static string $relationship = 'simulaciones';
    protected static ?string $title       = 'Simulaciones de crédito';
    protected static ?string $modelLabel  = 'simulación';

    public function isReadOnly(): bool { return true; }
    public function canCreate(): bool { return false; }
    public function canEdit(Model $record): bool { return false; }
    public function canDelete(Model $record): bool { return false; }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Simulaciones de crédito')
            ->description('Hechas en la app con el talón del cliente. Sueldo base y pago máximo igual que la SOFOM; el monto es estimado.')
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('user.name')->label('Asesor')->placeholder('—'),
                Tables\Columns\TextColumn::make('modalidad')->label('Tipo')->badge()
                    ->formatStateUsing(fn ($state) => $state === 'pensionado' ? 'Pensionado' : 'Activo')
                    ->color(fn ($state) => $state === 'pensionado' ? 'info' : 'gray'),
                Tables\Columns\TextColumn::make('sueldo_base_mensual')->label('Sueldo base / pensión')->money('MXN'),
                Tables\Columns\TextColumn::make('resultado.pago_maximo_mensual')->label('Pago máximo')->money('MXN'),
                Tables\Columns\TextColumn::make('monto_credito')->label('Crédito estimado')->money('MXN')->weight('bold'),
                Tables\Columns\TextColumn::make('resultado.valor_vivienda')->label('Vivienda hasta')->money('MXN'),
                Tables\Columns\TextColumn::make('resultado.tasa_anual')->label('Tasa / plazo')
                    ->formatStateUsing(fn ($state, Simulacion $record) => "{$state} % · " . ($record->resultado['plazo_anios'] ?? '—') . ' años'),
            ])
            ->actions([
                Action::make('detalle')
                    ->label('Ver detalle')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (Simulacion $record) => 'Simulación del ' . $record->created_at->format('d/m/Y H:i'))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (Simulacion $record) => view('filament.simulacion-detalle', [
                        'sim'     => $record,
                        'seguros' => CalculadoraFovissste::SEGUROS,
                    ])),
            ])
            ->emptyStateHeading('Sin simulaciones')
            ->emptyStateDescription('El asesor las hace en la app con «Simular crédito» desde este prospecto.');
    }
}

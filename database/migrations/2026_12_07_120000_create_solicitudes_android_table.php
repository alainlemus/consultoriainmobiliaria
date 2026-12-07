<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personas con Android que piden la app mientras no está publicada en Google Play:
 * dejan el correo de su cuenta de Google, se agrega a los testers en Play Console
 * y desde el panel se les manda el enlace de descarga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_android', function (Blueprint $table) {
            $table->id();
            $table->string('email', 150);
            $table->foreignId('contacto_id')->nullable()->constrained('contactos')->nullOnDelete();
            $table->foreignId('codigo_qr_id')->nullable()->constrained('codigos_qr')->nullOnDelete();
            $table->timestamp('enlace_enviado_at')->nullable();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('enlace_enviado_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_android');
    }
};

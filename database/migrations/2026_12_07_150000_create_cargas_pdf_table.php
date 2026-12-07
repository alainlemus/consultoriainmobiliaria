<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PDF con varios documentos que sube el asesor: se analiza página por página,
 * se propone cómo separarlo y, al confirmar, se crea un documento por grupo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cargas_pdf', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expediente_id')->constrained('expedientes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ruta');
            $table->string('nombre_original')->nullable();
            $table->unsignedSmallInteger('paginas');
            $table->json('analisis');
            $table->string('estado', 20)->default('analizado'); // analizado | confirmado
            $table->timestamp('confirmado_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cargas_pdf');
    }
};

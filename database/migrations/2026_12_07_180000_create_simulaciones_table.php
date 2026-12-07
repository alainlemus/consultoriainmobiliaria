<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Simulaciones de crédito hechas por el asesor en la app. Se pueden quedar sueltas
 * o ligarse a un prospecto (desde el prospecto, o después desde el inicio).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('contacto_id')->nullable()->constrained('contactos')->nullOnDelete();
            $table->string('modalidad', 20);   // activo | pensionado
            $table->string('esquema', 10);     // uma | pesos
            $table->json('entrada');
            $table->json('resultado');
            $table->decimal('sueldo_base_mensual', 12, 2)->default(0);
            $table->decimal('monto_credito', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['contacto_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulaciones');
    }
};

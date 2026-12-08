<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anuncios', function (Blueprint $table) {
            // Cuándo se borraron las fotos por antigüedad (el anuncio queda como histórico)
            $table->timestamp('fotos_depuradas_en')->nullable()->after('colocado_en');
        });
    }

    public function down(): void
    {
        Schema::table('anuncios', function (Blueprint $table) {
            $table->dropColumn('fotos_depuradas_en');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periodos', function (Blueprint $table) {
            $table->dateTime('data_inicio_analise')->nullable()->after('data_fim_inscricao');
            $table->dateTime('data_fim_analise')->nullable()->after('data_inicio_analise');
            $table->dateTime('data_inicio_aceite')->nullable()->after('data_fim_analise');
        });
    }

    public function down(): void
    {
        Schema::table('periodos', function (Blueprint $table) {
            $table->dropColumn([
                'data_inicio_analise',
                'data_fim_analise',
                'data_inicio_aceite',
            ]);
        });
    }
};

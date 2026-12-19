<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periodos', function (Blueprint $table) {
            $table->dateTime('data_inicio_analise_secretaria')->nullable()->after('data_fim_inscricao');
            $table->dateTime('data_fim_analise_secretaria')->nullable()->after('data_inicio_analise_secretaria');
            $table->dateTime('data_inicio_analise_professor')->nullable()->after('data_fim_analise_secretaria');
            $table->dateTime('data_fim_analise_professor')->nullable()->after('data_inicio_analise_professor');
        });

        DB::table('periodos')->update([
            'data_inicio_analise_secretaria' => DB::raw('data_inicio_analise'),
            'data_fim_analise_secretaria' => DB::raw('data_fim_analise'),
            'data_inicio_analise_professor' => DB::raw('data_inicio_analise'),
            'data_fim_analise_professor' => DB::raw('data_fim_analise'),
        ]);

        Schema::table('periodos', function (Blueprint $table) {
            $table->dropColumn([
                'data_inicio_analise',
                'data_fim_analise',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('periodos', function (Blueprint $table) {
            $table->dateTime('data_inicio_analise')->nullable()->after('data_fim_inscricao');
            $table->dateTime('data_fim_analise')->nullable()->after('data_inicio_analise');
        });

        DB::table('periodos')->update([
            'data_inicio_analise' => DB::raw('data_inicio_analise_secretaria'),
            'data_fim_analise' => DB::raw('data_fim_analise_secretaria'),
        ]);

        Schema::table('periodos', function (Blueprint $table) {
            $table->dropColumn([
                'data_inicio_analise_secretaria',
                'data_fim_analise_secretaria',
                'data_inicio_analise_professor',
                'data_fim_analise_professor',
            ]);
        });
    }
};

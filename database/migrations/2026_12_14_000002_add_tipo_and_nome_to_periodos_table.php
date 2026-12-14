<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periodos', function (Blueprint $table) {
            $table->string('tipo', 20)->default('regular')->after('semestre');
            $table->string('nome', 100)->nullable()->after('tipo');
        });

        Schema::table('periodos', function (Blueprint $table) {
            $table->dropUnique(['ano', 'semestre']);
            $table->unique(['ano', 'semestre', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::table('periodos', function (Blueprint $table) {
            $table->dropUnique(['ano', 'semestre', 'tipo']);
            $table->unique(['ano', 'semestre']);
        });

        Schema::table('periodos', function (Blueprint $table) {
            $table->dropColumn(['tipo', 'nome']);
        });
    }
};

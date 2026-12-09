<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disciplinas_ofertadas', function (Blueprint $table) {
            $table->json('ministrantes_replicado')->nullable()->after('professor_atribuicao_origem');
            $table->timestamp('docentes_sincronizados_em')->nullable()->after('ministrantes_replicado');
        });
    }

    public function down(): void
    {
        Schema::table('disciplinas_ofertadas', function (Blueprint $table) {
            $table->dropColumn(['ministrantes_replicado', 'docentes_sincronizados_em']);
        });
    }
};

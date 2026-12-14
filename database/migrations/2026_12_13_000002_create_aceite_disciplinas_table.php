<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aceite_disciplinas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aceite_inscricao_id')->constrained('aceites_inscricoes')->cascadeOnDelete();
            $table->string('slot', 20);
            $table->foreignId('disciplina_ofertada_id')->nullable()
                ->constrained('disciplinas_ofertadas')->nullOnDelete();
            $table->string('decisao', 20);
            $table->timestamps();

            $table->unique(['aceite_inscricao_id', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aceite_disciplinas');
    }
};

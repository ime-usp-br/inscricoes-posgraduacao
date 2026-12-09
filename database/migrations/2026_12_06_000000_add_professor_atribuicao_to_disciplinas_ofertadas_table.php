<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disciplinas_ofertadas', function (Blueprint $table) {
            $table->integer('professor_codpes')->nullable()->index();
            $table->string('professor_atribuicao_origem', 20)->nullable();
        });

        DB::table('disciplinas_ofertadas')
            ->select(['id', 'professor_email'])
            ->whereNotNull('professor_email')
            ->whereRaw("TRIM(professor_email) <> ''")
            ->chunkById(100, function (Collection $disciplinas): void {
                foreach ($disciplinas as $disciplina) {
                    $dados = get_object_vars($disciplina);
                    $professorEmail = $dados['professor_email'] ?? null;

                    if (! is_string($professorEmail)) {
                        continue;
                    }

                    $email = strtolower(trim($professorEmail));
                    $codpes = DB::table('users')
                        ->whereNotNull('codpes')
                        ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                        ->orderBy('id')
                        ->value('codpes');

                    DB::table('disciplinas_ofertadas')
                        ->where('id', $dados['id'] ?? null)
                        ->update([
                            'professor_codpes' => is_numeric($codpes) ? (int) $codpes : null,
                            'professor_atribuicao_origem' => 'manual',
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('disciplinas_ofertadas', function (Blueprint $table) {
            $table->dropIndex(['professor_codpes']);
            $table->dropColumn(['professor_codpes', 'professor_atribuicao_origem']);
        });
    }
};

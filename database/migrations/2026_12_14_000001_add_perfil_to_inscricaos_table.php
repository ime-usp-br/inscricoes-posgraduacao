<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inscricaos', function (Blueprint $table) {
            $table->string('perfil', 30)->nullable()->index()->after('aluno_usp');
        });

        DB::table('inscricaos')
            ->select(['id', 'aluno_usp', 'dados_etapa_2'])
            ->orderBy('id')
            ->chunkById(100, function ($inscricoes): void {
                foreach ($inscricoes as $inscricao) {
                    $dadosInscricao = (array) $inscricao;
                    $id = $dadosInscricao['id'] ?? null;
                    $idNormalizado = null;

                    if (is_int($id)) {
                        $idNormalizado = $id;
                    } elseif (is_string($id) && ctype_digit($id)) {
                        $idNormalizado = (int) $id;
                    }

                    if ($idNormalizado === null) {
                        continue;
                    }

                    $dados = is_string($dadosInscricao['dados_etapa_2'] ?? null)
                        ? json_decode($dadosInscricao['dados_etapa_2'], true)
                        : null;

                    $perfil = 'publico_externo';
                    $alunoUsp = filter_var($dadosInscricao['aluno_usp'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    if ($alunoUsp) {
                        $perfil = 'aluno_usp_regular';
                    } elseif (is_array($dados) && ($dados['formado_graduacao_usp'] ?? null) === 'sim') {
                        $perfil = 'ex_aluno_usp_regular';
                    }

                    DB::table('inscricaos')
                        ->where('id', $idNormalizado)
                        ->update(['perfil' => $perfil]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('inscricaos', function (Blueprint $table) {
            $table->dropIndex(['perfil']);
            $table->dropColumn('perfil');
        });
    }
};

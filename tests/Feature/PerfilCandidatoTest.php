<?php

namespace Tests\Feature;

use App\Enums\PerfilCandidato;
use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PerfilCandidatoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function somente_publico_externo_e_sujeito_a_pagamento(): void
    {
        $periodo = Periodo::factory()->create();

        $aluno = Inscricao::factory()->alunoUspRegular()->create(['periodo_id' => $periodo->id]);
        $exAluno = Inscricao::factory()->exAlunoUspRegular()->create(['periodo_id' => $periodo->id]);
        $externo = Inscricao::factory()->publicoExterno()->create(['periodo_id' => $periodo->id]);

        $this->assertFalse($aluno->isCandidatoSujeitoAPagamento());
        $this->assertFalse($exAluno->isCandidatoSujeitoAPagamento());
        $this->assertTrue($externo->isCandidatoSujeitoAPagamento());
    }

    #[Test]
    public function registros_antigos_sem_perfil_continuam_funcionando(): void
    {
        $periodo = Periodo::factory()->create();

        $alunoLegado = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'perfil' => null,
            'aluno_usp' => true,
            'dados_etapa_2' => null,
        ]);

        $exAlunoLegado = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'perfil' => null,
            'aluno_usp' => false,
            'dados_etapa_2' => ['formado_graduacao_usp' => 'sim'],
        ]);

        $externoLegado = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'perfil' => null,
            'aluno_usp' => false,
            'dados_etapa_2' => ['formado_graduacao_usp' => 'nao'],
        ]);

        $this->assertSame(PerfilCandidato::AlunoUspRegular, $alunoLegado->perfilEfetivo());
        $this->assertSame(PerfilCandidato::ExAlunoUspRegular, $exAlunoLegado->perfilEfetivo());
        $this->assertSame(PerfilCandidato::PublicoExterno, $externoLegado->perfilEfetivo());
        $this->assertFalse($alunoLegado->isCandidatoSujeitoAPagamento());
        $this->assertFalse($exAlunoLegado->isCandidatoSujeitoAPagamento());
        $this->assertTrue($externoLegado->isCandidatoSujeitoAPagamento());
    }
}

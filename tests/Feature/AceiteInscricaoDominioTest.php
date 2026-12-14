<?php

namespace Tests\Feature;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AceiteInscricaoDominioTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function elegibilidade_exige_resolucao_completa_do_professor_e_aprovacao_dupla(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
            ]);

        $this->assertFalse($inscricao->temResolucaoProfessorCompleta());
        $this->assertFalse($inscricao->podeReceberConviteAceite());

        $inscricao->update([
            'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Reprovado,
            'aprovacao_opcional_2_professor' => AprovacaoProfessorDisciplina::Reprovado,
        ]);

        $inscricao->refresh();

        $this->assertTrue($inscricao->temResolucaoProfessorCompleta());
        $this->assertTrue($inscricao->podeReceberConviteAceite());
        $this->assertCount(1, $inscricao->disciplinasElegiveisParaAceite());
        $this->assertSame('obrigatoria', $inscricao->disciplinasElegiveisParaAceite()[0]['slot']);
    }

    #[Test]
    public function scope_elegivel_retorna_somente_inscricoes_prontas(): void
    {
        $periodo = Periodo::factory()->create();

        $elegivel = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
            ]);

        Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);

        Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Reprovado,
            ]);

        $ids = Inscricao::query()
            ->elegivelParaConviteAceite()
            ->pluck('id')
            ->all();

        $this->assertSame([$elegivel->id], $ids);
    }

    #[Test]
    public function resolucao_final_distingue_aprovacao_reprovacao_e_pendencia(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
                'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Reprovado,
                'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
            ]);

        $porSlot = collect($inscricao->disciplinasComResolucaoFinal())->keyBy('slot');

        $this->assertSame('aprovada', $porSlot['obrigatoria']['resultado']);
        $this->assertSame('reprovada_professor', $porSlot['opcional_1']['resultado']);
        $this->assertSame('reprovada_secretaria', $porSlot['opcional_2']['resultado']);
    }
}

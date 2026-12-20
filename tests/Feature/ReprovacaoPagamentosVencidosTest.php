<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\SolicitacaoIsencao;
use App\Services\ReprovacaoPagamentosVencidosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReprovacaoPagamentosVencidosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function inscricao_com_pagamento_pendente_vencido_e_reprovada(): void
    {
        [$periodo, $inscricao] = $this->criarInscricaoPublicaComPagamentoPendente();

        $this->artisan('pagamentos:reprovar-vencidos')->assertSuccessful();

        $inscricao->refresh();

        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);
        $this->assertSame(
            ReprovacaoPagamentosVencidosService::JUSTIFICATIVA,
            $inscricao->justificativa_reprovacao_secretaria
        );
        $this->assertSame(
            AprovacaoSecretariaDisciplina::Reprovado,
            $inscricao->aprovacao_obrigatoria_secretaria
        );
        $this->assertSame(
            AprovacaoSecretariaDisciplina::Reprovado,
            $inscricao->aprovacao_opcional_1_secretaria
        );
        $this->assertSame(
            AprovacaoSecretariaDisciplina::Reprovado,
            $inscricao->aprovacao_opcional_2_secretaria
        );
    }

    #[Test]
    public function inscricao_paga_nao_e_reprovada(): void
    {
        [$periodo, $inscricao] = $this->criarInscricaoPublicaComPagamentoPendente();

        $inscricao->pagamentos_disciplinas = collect($inscricao->pagamentos_disciplinas)
            ->map(fn (): string => PagamentoDisciplinaStatus::Pago->value)
            ->all();
        $inscricao->save();

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();

        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function ex_aluno_usp_nao_e_reprovado_por_pagamento(): void
    {
        $periodo = $this->criarPeriodoEncerrado();
        $inscricao = Inscricao::factory()
            ->exAlunoUspRegular()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create();

        $inscricao->sincronizarPagamentosDisciplinas();
        $inscricao->save();

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();

        $this->assertNull($inscricao->pagamentos_disciplinas);
        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
    }

    #[Test]
    public function inscricao_com_isencao_pendente_nao_e_reprovada_automaticamente(): void
    {
        [$periodo, $inscricao] = $this->criarInscricaoPublicaComPagamentoPendente();

        SolicitacaoIsencao::factory()->for($inscricao)->create();

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();

        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
    }

    #[Test]
    public function isencao_decidida_respeita_prazo_estendido(): void
    {
        [$periodo, $inscricao] = $this->criarInscricaoPublicaComPagamentoPendente();

        $solicitacao = SolicitacaoIsencao::factory()
            ->for($inscricao)
            ->reprovada()
            ->create([
                'prazo_pagamento_em' => now()->addDays(5),
            ]);

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);

        $solicitacao->update(['prazo_pagamento_em' => now()->subDay()->endOfDay()]);

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);
    }

    #[Test]
    public function periodo_ainda_dentro_do_prazo_nao_e_reprovado(): void
    {
        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
        ]);

        $inscricao = Inscricao::factory()
            ->publicoExterno()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create();

        $inscricao->sincronizarPagamentosDisciplinas();
        $inscricao->save();

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();

        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
    }

    #[Test]
    public function dry_run_nao_altera_status(): void
    {
        [$periodo, $inscricao] = $this->criarInscricaoPublicaComPagamentoPendente();

        $this->artisan('pagamentos:reprovar-vencidos', [
            '--periodo' => $periodo->id,
            '--dry-run' => true,
        ])->assertSuccessful();

        $inscricao->refresh();

        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
    }

    #[Test]
    public function pagamento_tardio_nao_reverte_a_reprovacao_automaticamente(): void
    {
        [$periodo, $inscricao] = $this->criarInscricaoPublicaComPagamentoPendente();

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);

        $inscricao->pagamentos_disciplinas = collect($inscricao->pagamentos_disciplinas)
            ->map(fn (): string => PagamentoDisciplinaStatus::Pago->value)
            ->all();
        $inscricao->save();

        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->refresh()->status);
    }

    #[Test]
    public function apenas_disciplinas_com_taxa_sao_reprovadas_quando_ha_disciplina_sem_taxa_aprovada(): void
    {
        $periodo = $this->criarPeriodoEncerrado();

        $semTaxa = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Disciplina sem taxa',
        ]);
        $comTaxa = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAC',
            'codigo' => '0202',
            'nome' => 'Disciplina com taxa',
        ]);

        $inscricao = Inscricao::factory()
            ->publicoExterno()
            ->concluida()
            ->create([
                'periodo_id' => $periodo->id,
                'disciplina_obrigatoria_id' => $semTaxa->id,
                'justificativa_disciplina_obrigatoria' => 'Justificativa da obrigatória.',
                'disciplina_opcional_1_id' => $comTaxa->id,
                'justificativa_disciplina_opcional_1' => 'Justificativa da opcional.',
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);
        $inscricao->sincronizarPagamentosDisciplinas();
        $inscricao->save();

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();

        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Reprovado, $inscricao->aprovacao_opcional_1_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_2_secretaria);
        $this->assertSame(InscricaoStatus::AprovadoSecretaria, $inscricao->status);
        $this->assertSame(
            ReprovacaoPagamentosVencidosService::JUSTIFICATIVA,
            $inscricao->justificativa_reprovacao_secretaria
        );
    }

    #[Test]
    public function disciplina_com_taxa_paga_nao_e_reprovada(): void
    {
        [$periodo, $inscricao] = $this->criarInscricaoPublicaComPagamentoPendente();

        $inscricao->pagamentos_disciplinas = [
            'obrigatoria' => PagamentoDisciplinaStatus::Pago->value,
            'opcional_1' => PagamentoDisciplinaStatus::Pendente->value,
            'opcional_2' => PagamentoDisciplinaStatus::Pendente->value,
        ];
        $inscricao->save();

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();

        $this->assertNull($inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Reprovado, $inscricao->aprovacao_opcional_1_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Reprovado, $inscricao->aprovacao_opcional_2_secretaria);
        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
    }

    #[Test]
    public function candidato_que_nao_precisa_pagar_nao_e_reprovado_mesmo_com_pagamentos_pendentes_legados(): void
    {
        $periodo = $this->criarPeriodoEncerrado();
        $inscricao = Inscricao::factory()
            ->exAlunoUspRegular()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'pagamentos_disciplinas' => [
                    'obrigatoria' => PagamentoDisciplinaStatus::Pendente->value,
                    'opcional_1' => PagamentoDisciplinaStatus::Pendente->value,
                    'opcional_2' => PagamentoDisciplinaStatus::Pendente->value,
                ],
            ]);

        $this->artisan('pagamentos:reprovar-vencidos', ['--periodo' => $periodo->id])->assertSuccessful();

        $inscricao->refresh();

        $this->assertNull($inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_1_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_2_secretaria);
        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    /**
     * @return array{0: Periodo, 1: Inscricao}
     */
    private function criarInscricaoPublicaComPagamentoPendente(): array
    {
        $periodo = $this->criarPeriodoEncerrado();

        $inscricao = Inscricao::factory()
            ->publicoExterno()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create();

        $inscricao->sincronizarPagamentosDisciplinas();
        $inscricao->save();

        return [$periodo, $inscricao];
    }

    private function criarPeriodoEncerrado(): Periodo
    {
        return Periodo::factory()->create([
            'data_inicio_inscricao' => now()->subMonth(),
            'data_fim_inscricao' => now()->subDay(),
            'data_inicio_analise_secretaria' => now()->subMonth(),
            'data_inicio_analise_professor' => now()->subMonth(),
            'data_fim_analise_secretaria' => now()->subDay(),
            'data_fim_analise_professor' => now()->subDay(),
            'data_inicio_aceite' => now()->subMonth(),
            'data_fim_aceite' => now()->subDay(),
        ]);
    }
}

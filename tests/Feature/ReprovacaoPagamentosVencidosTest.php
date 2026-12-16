<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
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
            'data_inicio_analise' => now()->subMonth(),
            'data_fim_analise' => now()->subDay(),
            'data_inicio_aceite' => now()->subMonth(),
            'data_fim_aceite' => now()->subDay(),
        ]);
    }
}

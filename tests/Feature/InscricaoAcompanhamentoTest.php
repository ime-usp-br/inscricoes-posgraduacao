<?php

namespace Tests\Feature;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
use App\Models\AceiteInscricao;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Notifications\AnaliseInscricaoAtualizadaNotification;
use App\Notifications\InscricaoEnviadaNotification;
use App\Notifications\PagamentoConfirmadoNotification;
use App\Support\LinksInscricao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InscricaoAcompanhamentoTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function link_sem_assinatura_e_rejeitado(): void
    {
        $inscricao = $this->criarInscricaoConcluida();

        $this->get(route('inscricao.acompanhar', $inscricao))
            ->assertForbidden();
    }

    #[Test]
    public function acompanhamento_exibe_dados_e_status_sem_depender_da_sessao(): void
    {
        $inscricao = $this->criarInscricaoConcluida();

        $this->withSession([])
            ->get(LinksInscricao::acompanhamento($inscricao))
            ->assertOk()
            ->assertSeeText('Acompanhamento da inscrição')
            ->assertSeeText($inscricao->nome_completo)
            ->assertSeeText('#'.$inscricao->id)
            ->assertSeeText($inscricao->periodo->nomeExibicao())
            ->assertSeeText($inscricao->disciplinaObrigatoria->codigo_completo)
            ->assertSeeText($inscricao->disciplinaObrigatoria->nome)
            ->assertSeeText('Aprovada')
            ->assertDontSeeText('Continuar inscrição');
    }

    #[Test]
    public function acompanhamento_de_inscricao_em_andamento_permite_retomar(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Candidato Em Andamento',
            'etapa_concluida' => 2,
        ]);

        $this->get(LinksInscricao::acompanhamento($inscricao))
            ->assertOk()
            ->assertSeeText('Continuar inscrição')
            ->assertSee(route('inscricao.acompanhar.retomar', $inscricao), false)
            ->assertSee('signature=', false);

        $this->get(LinksInscricao::retomar($inscricao))
            ->assertRedirect(route('home'))
            ->assertSessionHas('inscricao_id', $inscricao->id);
    }

    #[Test]
    public function retomar_inscricao_fora_do_periodo_e_bloqueado(): void
    {
        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => now()->subMonths(2),
            'data_fim_inscricao' => now()->subMonth(),
            'data_inicio_analise_secretaria' => now()->subWeeks(3),
            'data_fim_analise_secretaria' => now()->subWeeks(2),
            'data_inicio_analise_professor' => now()->subWeeks(3),
            'data_fim_analise_professor' => now()->subWeeks(2),
            'data_inicio_aceite' => now()->subWeek(),
            'data_fim_aceite' => now()->addWeek(),
        ]);
        $inscricao = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'etapa_concluida' => 2,
        ]);

        $this->get(LinksInscricao::acompanhamento($inscricao))
            ->assertOk()
            ->assertDontSeeText('Continuar inscrição');

        $this->get(LinksInscricao::retomar($inscricao))
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('periodo')
            ->assertSessionMissing('inscricao_id');
    }

    #[Test]
    public function acompanhamento_exibe_links_de_pagamento_e_aceite_quando_disponiveis(): void
    {
        config(['aceite.habilitado' => true]);

        $periodo = Periodo::factory()->create([
            'data_inicio_aceite' => now()->subDay(),
            'data_fim_aceite' => now()->addDays(5),
        ]);
        $disciplina = $this->criarDisciplina($periodo);
        $inscricao = Inscricao::factory()->publicoExterno()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Candidato Com Ações',
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
        ]);

        AceiteInscricao::factory()->paraInscricao($inscricao)->create([
            'status' => \App\Enums\AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => now()->addDays(5),
        ]);

        $this->get(LinksInscricao::acompanhamento($inscricao))
            ->assertOk()
            ->assertSeeText('Pagar inscrição')
            ->assertSee(route('inscricao.pagamento.assinada', $inscricao), false)
            ->assertSeeText('Acessar aceite de disciplinas')
            ->assertSee(route('inscricao.aceite.show', $inscricao), false);
    }

    #[Test]
    public function notificacoes_transacionais_incluem_link_de_acompanhamento(): void
    {
        $inscricao = $this->criarInscricaoConcluida();

        $notificacoes = [
            new InscricaoEnviadaNotification($inscricao),
            new PagamentoConfirmadoNotification($inscricao),
            new AnaliseInscricaoAtualizadaNotification($inscricao),
        ];

        foreach ($notificacoes as $notificacao) {
            $message = $notificacao->toMail($inscricao);
            $this->assertStringContainsString(
                '/inscricao/'.$inscricao->id.'/acompanhar',
                implode("\n", $message->introLines),
            );
        }
    }

    private function criarInscricaoConcluida(): Inscricao
    {
        $periodo = Periodo::factory()->create();
        $disciplina = $this->criarDisciplina($periodo);

        return Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Candidata Acompanhamento',
            'email' => 'candidata@example.com',
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
            'status' => InscricaoStatus::AprovadoProfessor,
        ]);
    }

    private function criarDisciplina(Periodo $periodo): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Disciplina de Acompanhamento',
        ]);
    }
}

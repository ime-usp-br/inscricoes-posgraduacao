<?php

namespace Tests\Feature;

use App\Enums\AceiteDisciplinaDecisao;
use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Jobs\EnviarLembreteAceiteJob;
use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Services\AceiteInscricaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AceiteLembreteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'aceite.habilitado' => true,
            'aceite.envio_automatico' => true,
            'aceite.prazo_dias' => 5,
        ]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    #[Test]
    public function lembrete_e_enviado_no_ultimo_dia_para_quem_ainda_nao_respondeu(): void
    {
        Queue::fake();

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = $this->criarAceiteComPrazoHoje($inscricao);

        $resultado = app(AceiteInscricaoService::class)->enviarLembretes($periodo);

        $this->assertSame(1, $resultado['agendados']);
        Queue::assertPushed(EnviarLembreteAceiteJob::class, 1);

        $aceite->refresh();
        $this->assertSame(AceiteNotificacaoStatus::Agendada, $aceite->lembrete_status);
    }

    #[Test]
    public function lembrete_nao_e_enviado_para_quem_ja_confirmou_tudo(): void
    {
        Queue::fake();

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = $this->criarAceiteComPrazoHoje($inscricao);

        $aceite = app(AceiteInscricaoService::class)->responder(
            $aceite,
            ['obrigatoria', 'opcional_1', 'opcional_2']
        );

        $this->marcarNotificacaoComoEnviada($aceite);

        $resultado = app(AceiteInscricaoService::class)->enviarLembretes($periodo);

        $this->assertSame(0, $resultado['agendados']);
        Queue::assertNotPushed(EnviarLembreteAceiteJob::class);
    }

    #[Test]
    public function lembrete_e_enviado_quando_surge_nova_disciplina_aprovada(): void
    {
        Queue::fake();

        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
            ]);

        $aceite = $this->criarAceiteComPrazoHoje($inscricao);
        $aceite = app(AceiteInscricaoService::class)->responder($aceite, ['obrigatoria']);
        $this->marcarNotificacaoComoEnviada($aceite);

        $inscricao->update([
            'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Aprovado,
        ]);
        app(AceiteInscricaoService::class)->sincronizarDecisoesComAprovacoes($inscricao);

        $resultado = app(AceiteInscricaoService::class)->enviarLembretes($periodo);

        $this->assertSame(1, $resultado['agendados']);
        Queue::assertPushed(EnviarLembreteAceiteJob::class, 1);

        $aceite->refresh()->load('disciplinas');
        $this->assertSame(AceiteDisciplinaDecisao::Aceita, $aceite->decisaoNoSlot('obrigatoria'));
        $this->assertNull($aceite->decisaoNoSlot('opcional_1'));
    }

    #[Test]
    public function lembrete_nao_e_enviado_se_a_notificacao_inicial_nao_foi_enviada(): void
    {
        Queue::fake();

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = $this->criarAceiteComPrazoHoje($inscricao);
        $aceite->update(['notificacao_status' => AceiteNotificacaoStatus::Falhou]);

        $resultado = app(AceiteInscricaoService::class)->enviarLembretes($periodo);

        $this->assertSame(0, $resultado['agendados']);
        $this->assertSame(1, $resultado['sem_notificacao_inicial']);
        Queue::assertNotPushed(EnviarLembreteAceiteJob::class);
    }

    #[Test]
    public function comando_marca_convites_vencidos_como_expirados(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = $this->criarAceiteComPrazoHoje($inscricao);

        $aceite->update([
            'status' => AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => now()->subDay()->endOfDay(),
        ]);

        $this->artisan('aceites:expirar')->assertSuccessful();

        $this->assertSame(AceiteInscricaoStatus::Expirado, $aceite->refresh()->status);
    }

    private function criarInscricaoAprovada(Periodo $periodo): Inscricao
    {
        return Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
                'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Aprovado,
                'aprovacao_opcional_2_professor' => AprovacaoProfessorDisciplina::Aprovado,
            ]);
    }

    private function criarAceiteComPrazoHoje(Inscricao $inscricao): AceiteInscricao
    {
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $aceite->fill([
            'status' => AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => now()->endOfDay(),
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subDay(),
        ])->save();

        return $aceite->fresh(['inscricao', 'disciplinas']);
    }

    private function marcarNotificacaoComoEnviada(AceiteInscricao $aceite): void
    {
        $aceite->fill([
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subDay(),
        ])->save();
    }
}

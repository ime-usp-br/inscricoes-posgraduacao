<?php

namespace Tests\Feature;

use App\Enums\AceiteDisciplinaDecisao;
use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Jobs\EnviarConviteAceiteJob;
use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Notifications\ConviteAceiteDisciplinasNotification;
use App\Services\AceiteInscricaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AceiteInscricaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'aceite.habilitado' => true,
            'aceite.envio_automatico' => true,
        ]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    #[Test]
    public function formulario_publico_mostra_disciplinas_sem_preselecao(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $response = $this->get($this->urlShow($aceite));

        $response->assertOk()
            ->assertSee('Aceite de disciplinas')
            ->assertSee('no máximo 2 disciplinas')
            ->assertSee('nenhuma vem marcada por padrão')
            ->assertSee($inscricao->disciplinaObrigatoria->codigo_completo)
            ->assertSee($inscricao->disciplinaOpcional1->codigo_completo)
            ->assertSee($inscricao->disciplinaOpcional2->codigo_completo)
            ->assertViewHas('selecionados', []);
    }

    #[Test]
    public function formulario_publico_exibe_rotulo_completo_do_periodo(): void
    {
        $periodo = Periodo::factory()->verao()->create([
            'ano' => 2027,
            'semestre' => 1,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = $this->criarConvite($inscricao);

        $this->get($this->urlShow($aceite))
            ->assertOk()
            ->assertSee('Período 2027/1 — Verão');
    }

    #[Test]
    public function convite_usa_rotulo_completo_do_periodo_no_assunto(): void
    {
        $periodo = Periodo::factory()->verao()->create([
            'ano' => 2027,
            'semestre' => 1,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = $this->criarConvite($inscricao);

        $mail = (new ConviteAceiteDisciplinasNotification($aceite))->toMail($aceite);

        $this->assertStringContainsString('2027/1 — Verão', (string) $mail->subject);
    }

    #[Test]
    public function candidato_pode_desmarcar_todas_e_salvar(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $this->post($this->urlStore($aceite), [])
            ->assertSessionHasNoErrors();

        $aceite->refresh();
        $this->assertSame(AceiteInscricaoStatus::Respondido, $aceite->status);
        $this->assertNotNull($aceite->respondido_em);
        $this->assertSame(3, $aceite->disciplinas()->count());
        $this->assertSame(0, $aceite->disciplinas()->where('decisao', AceiteDisciplinaDecisao::Aceita->value)->count());
        $this->assertSame(3, $aceite->disciplinas()->where('decisao', AceiteDisciplinaDecisao::Recusada->value)->count());
    }

    #[Test]
    public function candidato_pode_alterar_a_resposta_ate_o_prazo(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $this->post($this->urlStore($aceite), [
            'aceites' => ['obrigatoria'],
        ]);

        $this->get($this->urlShow($aceite))
            ->assertOk()
            ->assertViewHas('selecionados', ['obrigatoria']);

        $this->post($this->urlStore($aceite), [
            'aceites' => ['opcional_2'],
        ])->assertSessionHasNoErrors();

        $aceite->refresh()->load('disciplinas');

        $this->assertSame(AceiteDisciplinaDecisao::Recusada, $aceite->decisaoNoSlot('obrigatoria'));
        $this->assertSame(AceiteDisciplinaDecisao::Recusada, $aceite->decisaoNoSlot('opcional_1'));
        $this->assertSame(AceiteDisciplinaDecisao::Aceita, $aceite->decisaoNoSlot('opcional_2'));
    }

    #[Test]
    public function nova_aprovacao_aparece_como_nova_e_pode_ser_aceita(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
            ]);

        $aceite = $this->criarConvite($inscricao);

        $this->post($this->urlStore($aceite), [
            'aceites' => ['obrigatoria'],
        ]);

        $inscricao->update([
            'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Aprovado,
        ]);

        app(AceiteInscricaoService::class)->sincronizarDecisoesComAprovacoes($inscricao);

        $this->get($this->urlShow($aceite))
            ->assertOk()
            ->assertViewHas('selecionados', ['obrigatoria'])
            ->assertViewHas('novas', ['opcional_1']);

        $this->post($this->urlStore($aceite), [
            'aceites' => ['obrigatoria', 'opcional_1'],
        ])->assertSessionHasNoErrors();

        $aceite->refresh()->load('disciplinas');
        $this->assertSame(AceiteDisciplinaDecisao::Aceita, $aceite->decisaoNoSlot('opcional_1'));
    }

    #[Test]
    public function disciplina_revogada_sai_do_formulario_e_pode_voltar_como_nova(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $this->post($this->urlStore($aceite), [
            'aceites' => ['obrigatoria', 'opcional_1'],
        ]);

        $inscricao->update([
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Reprovado,
        ]);
        app(AceiteInscricaoService::class)->sincronizarDecisoesComAprovacoes($inscricao);

        $aceite->refresh()->load('disciplinas');
        $this->assertSame(AceiteDisciplinaDecisao::Revogada, $aceite->decisaoNoSlot('obrigatoria'));

        $this->get($this->urlShow($aceite))
            ->assertOk()
            ->assertViewHas('novas', []);

        $inscricao->update([
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
        ]);
        app(AceiteInscricaoService::class)->sincronizarDecisoesComAprovacoes($inscricao);

        $this->get($this->urlShow($aceite))
            ->assertOk()
            ->assertViewHas('novas', ['obrigatoria'])
            ->assertViewHas('selecionados', ['opcional_1']);
    }

    #[Test]
    public function candidato_pode_aceitar_exatamente_duas_disciplinas(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $this->post($this->urlStore($aceite), [
            'aceites' => ['obrigatoria', 'opcional_2'],
        ])->assertSessionHasNoErrors();

        $aceite->refresh()->load('disciplinas');

        $this->assertSame(AceiteInscricaoStatus::Respondido, $aceite->status);
        $this->assertSame(AceiteDisciplinaDecisao::Aceita, $aceite->decisaoNoSlot('obrigatoria'));
        $this->assertSame(AceiteDisciplinaDecisao::Recusada, $aceite->decisaoNoSlot('opcional_1'));
        $this->assertSame(AceiteDisciplinaDecisao::Aceita, $aceite->decisaoNoSlot('opcional_2'));
        $this->assertSame(2, $aceite->quantidadeAceita());
    }

    #[Test]
    public function candidato_nao_pode_aceitar_mais_de_duas_disciplinas(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $this->from($this->urlShow($aceite))
            ->post($this->urlStore($aceite), [
                'aceites' => ['obrigatoria', 'opcional_1', 'opcional_2'],
            ])
            ->assertSessionHasErrors('aceites');

        $aceite->refresh();
        $this->assertSame(AceiteInscricaoStatus::Pendente, $aceite->status);
        $this->assertSame(0, $aceite->disciplinas()->count());
    }

    #[Test]
    public function servico_rejeita_mais_de_duas_disciplinas(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Você pode aceitar no máximo 2 disciplinas.');

        app(AceiteInscricaoService::class)->responder(
            $aceite,
            ['obrigatoria', 'opcional_1', 'opcional_2'],
        );
    }

    #[Test]
    public function link_expirado_exibe_pagina_amigavel(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $url = URL::temporarySignedRoute('inscricao.aceite.show', now()->subMinute(), [
            'inscricao' => $inscricao->id,
        ]);

        $this->get($url)
            ->assertStatus(403)
            ->assertSee('Prazo encerrado');
    }

    #[Test]
    public function link_com_assinatura_invalida_e_rejeitado(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        $url = $this->urlShow($aceite).'&signature=invalida';

        $this->get($url)->assertStatus(403);
    }

    #[Test]
    public function feature_flag_desligada_esconde_formulario(): void
    {
        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);

        config(['aceite.habilitado' => false]);

        $this->get($this->urlShow($aceite))->assertNotFound();
    }

    #[Test]
    public function envio_automatico_dispara_apos_ultima_aprovacao_do_professor(): void
    {
        Queue::fake();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);

        $this->actingAs($admin)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'obrigatoria']);

        $this->actingAs($admin)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'opcional_1']);

        $this->assertDatabaseMissing('aceites_inscricoes', ['inscricao_id' => $inscricao->id]);

        $this->actingAs($admin)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'opcional_2']);

        $this->assertDatabaseHas('aceites_inscricoes', [
            'inscricao_id' => $inscricao->id,
            'status' => AceiteInscricaoStatus::Pendente->value,
            'notificacao_status' => AceiteNotificacaoStatus::Agendada->value,
        ]);

        Queue::assertPushed(EnviarConviteAceiteJob::class, 1);
    }

    #[Test]
    public function job_de_convite_marca_notificacao_como_enviada(): void
    {
        Notification::fake();

        $inscricao = $this->criarInscricaoAprovada();
        $aceite = $this->criarConvite($inscricao);
        $aceite->fill([
            'notificacao_status' => AceiteNotificacaoStatus::Agendada,
            'notificacao_agendada_em' => now(),
        ])->save();

        (new EnviarConviteAceiteJob($aceite->id))->handle();

        $aceite->refresh();
        $this->assertSame(AceiteNotificacaoStatus::Enviada, $aceite->notificacao_status);
        $this->assertNotNull($aceite->notificacao_enviada_em);

        Notification::assertSentTo(
            $aceite,
            ConviteAceiteDisciplinasNotification::class,
            function (ConviteAceiteDisciplinasNotification $notification) use ($aceite): bool {
                $mail = $notification->toMail($aceite);

                return str_contains((string) $mail->actionUrl, '/inscricao/'.$aceite->inscricao_id.'/aceite')
                    && str_contains((string) $mail->subject, 'Aceite das disciplinas');
            }
        );
    }

    private function criarInscricaoAprovada(?Periodo $periodo = null): Inscricao
    {
        $periodo ??= Periodo::factory()->create();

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

    private function criarConvite(Inscricao $inscricao): AceiteInscricao
    {
        return app(AceiteInscricaoService::class)->criarConvite($inscricao, false);
    }

    private function urlShow(AceiteInscricao $aceite): string
    {
        return URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, [
            'inscricao' => $aceite->inscricao_id,
        ]);
    }

    private function urlStore(AceiteInscricao $aceite): string
    {
        return URL::temporarySignedRoute('inscricao.aceite.store', $aceite->prazo_aceite_em, [
            'inscricao' => $aceite->inscricao_id,
        ]);
    }
}

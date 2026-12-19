<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
use App\Models\DisciplinaOfertada;
use App\Models\EmailLog;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Notifications\AnaliseInscricaoAtualizadaNotification;
use App\Notifications\InscricaoEnviadaNotification;
use App\Notifications\PagamentoConfirmadoNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificacoesCandidatoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    #[Test]
    public function inscricao_enviada_notifica_candidato_com_protocolo_e_orientacao_de_pagamento(): void
    {
        Notification::fake();

        $periodo = Periodo::factory()->create();
        $mac = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAC',
            'codigo' => '1001',
            'nome' => 'Cálculo',
        ]);
        $inscricao = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Maria da Silva',
            'email' => 'maria@example.com',
            'etapa_concluida' => 2,
            'dados_etapa_2' => [
                'tipo' => 'nao_usp',
                'formado_graduacao_usp' => 'nao',
                'cpf' => '52998224725',
            ],
        ]);

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa3'), [
                'disciplina_obrigatoria_id' => $mac->id,
                'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            ])
            ->assertRedirect(route('inscricao.pagamento'));

        $inscricao->refresh();

        Notification::assertSentToTimes($inscricao, InscricaoEnviadaNotification::class, 1);
        Notification::assertSentTo(
            $inscricao,
            InscricaoEnviadaNotification::class,
            function (InscricaoEnviadaNotification $notification) use ($inscricao): bool {
                $message = $notification->toMail($inscricao);
                $intro = implode("\n", $message->introLines);

                $this->assertSame('Inscrição recebida — '.$inscricao->periodo->nomeExibicao(), $message->subject);
                $this->assertStringContainsString('Protocolo: #'.$inscricao->id, $intro);
                $this->assertStringContainsString('pagamento via Pix', $intro);
                $this->assertNotNull($message->actionUrl);

                return true;
            }
        );
    }

    #[Test]
    public function notificacao_enviada_fica_registrada_no_email_log(): void
    {
        $periodo = Periodo::factory()->create();
        $mat = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Álgebra',
        ]);
        $inscricao = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Candidato Email Log',
            'email' => 'candidato-log@example.com',
            'etapa_concluida' => 2,
            'dados_etapa_2' => [
                'tipo' => 'nao_usp',
                'formado_graduacao_usp' => 'nao',
                'cpf' => '52998224725',
            ],
        ]);

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa3'), [
                'disciplina_obrigatoria_id' => $mat->id,
                'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            ])
            ->assertRedirect(route('home'));

        $this->assertDatabaseHas('email_logs', [
            'notification_type' => InscricaoEnviadaNotification::class,
            'recipient_email' => 'candidato-log@example.com',
            'subject' => 'Inscrição recebida — '.$periodo->nomeExibicao(),
        ]);
        $this->assertTrue(
            EmailLog::query()
                ->where('notification_type', InscricaoEnviadaNotification::class)
                ->where('recipient_email', 'candidato-log@example.com')
                ->exists()
        );
    }

    #[Test]
    public function pagamento_confirmado_notifica_candidato_uma_unica_vez_mesmo_com_webhook_duplicado(): void
    {
        Notification::fake();

        $periodo = Periodo::factory()->create();
        $mac = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAC',
        ]);
        $inscricao = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'João Souza',
            'email' => 'joao@example.com',
            'etapa_concluida' => 3,
            'concluido_em' => now(),
            'disciplina_obrigatoria_id' => $mac->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
            'pix_idfpix' => 'PIX-NOTIF-1',
            'pix_status' => 'Ativo',
            'pix_valor' => 107,
            'pix_quantidade_disciplinas' => 1,
        ]);

        $payload = [
            'idfpix' => 'PIX-NOTIF-1',
            'status' => 'Pago',
            'dataPag' => '10/12/2026 10:00:00',
        ];

        $this->postJson(route('webhooks.wspix'), $payload, ['X-Token' => 'test-webhook-token'])->assertOk();
        $this->postJson(route('webhooks.wspix'), $payload, ['X-Token' => 'test-webhook-token'])->assertOk();

        $inscricao->refresh();

        Notification::assertSentToTimes($inscricao, PagamentoConfirmadoNotification::class, 1);
        Notification::assertSentTo(
            $inscricao,
            PagamentoConfirmadoNotification::class,
            function (PagamentoConfirmadoNotification $notification) use ($inscricao): bool {
                $message = $notification->toMail($inscricao);
                $intro = implode("\n", $message->introLines);

                $this->assertSame('Pagamento confirmado — '.$inscricao->periodo->nomeExibicao(), $message->subject);
                $this->assertStringContainsString('R$ 107,00', $intro);
                $this->assertStringContainsString('10/12/2026 10:00', $intro);

                return true;
            }
        );
    }

    #[Test]
    public function aprovacao_da_secretaria_notifica_candidato_uma_vez_por_transicao(): void
    {
        Notification::fake();

        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($periodo)->create([
            'nome_completo' => 'Ana Paula',
            'email' => 'ana@example.com',
        ]);

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::AprovadoSecretaria, $inscricao->status);

        Notification::assertSentToTimes($inscricao, AnaliseInscricaoAtualizadaNotification::class, 1);
        Notification::assertSentTo(
            $inscricao,
            AnaliseInscricaoAtualizadaNotification::class,
            function (AnaliseInscricaoAtualizadaNotification $notification) use ($inscricao): bool {
                $message = $notification->toMail($inscricao);

                $this->assertStringContainsString('aprovada pela Secretaria', $message->subject);
                $this->assertStringContainsString('aguarda a análise dos professores', implode("\n", $message->introLines));

                return true;
            }
        );

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        Notification::assertSentToTimes($inscricao->fresh(), AnaliseInscricaoAtualizadaNotification::class, 1);
    }

    #[Test]
    public function reprovacao_da_secretaria_notifica_candidato_com_justificativa(): void
    {
        Notification::fake();

        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($periodo)->create([
            'nome_completo' => 'Bruno Lima',
            'email' => 'bruno@example.com',
        ]);

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Documento ilegível.',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);

        Notification::assertSentTo(
            $inscricao,
            AnaliseInscricaoAtualizadaNotification::class,
            function (AnaliseInscricaoAtualizadaNotification $notification) use ($inscricao): bool {
                $message = $notification->toMail($inscricao);
                $intro = implode("\n", $message->introLines);

                $this->assertStringContainsString('reprovada pela Secretaria', $message->subject);
                $this->assertStringContainsString('Documento ilegível.', $intro);

                return true;
            }
        );
    }

    #[Test]
    public function aprovacao_do_professor_notifica_candidato(): void
    {
        Notification::fake();

        $professor = User::factory()->create([
            'email' => 'professor@ime.usp.br',
        ]);
        $professor->assignRole('Professor');

        $periodo = Periodo::factory()->create();
        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Disciplina Atual',
            'professor_email' => $professor->email,
        ]);
        $inscricao = Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Carla Dias',
            'email' => 'carla@example.com',
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        $this->actingAs($professor)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertRedirect();

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::AprovadoProfessor, $inscricao->status);

        Notification::assertSentTo(
            $inscricao,
            AnaliseInscricaoAtualizadaNotification::class,
            function (AnaliseInscricaoAtualizadaNotification $notification) use ($inscricao): bool {
                $message = $notification->toMail($inscricao);

                $this->assertStringContainsString('aprovada pelo professor', $message->subject);
                $this->assertStringContainsString(
                    'aprovada pelo professor',
                    implode("\n", $message->introLines)
                );

                return true;
            }
        );
    }

    #[Test]
    public function reprovacao_automatica_por_pagamento_notifica_candidato(): void
    {
        Notification::fake();

        $periodo = Periodo::factory()->create();
        $mac = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAC',
        ]);
        $inscricao = Inscricao::factory()->publicoExterno()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Diego Rocha',
            'email' => 'diego@example.com',
            'disciplina_obrigatoria_id' => $mac->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
        ]);

        $reprovadas = $inscricao->reprovarDisciplinasComPagamentoEmAbertoPelaSecretaria('Pagamento não identificado.');

        $this->assertSame(1, $reprovadas);
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->refresh()->status);

        Notification::assertSentTo($inscricao, AnaliseInscricaoAtualizadaNotification::class);
    }
}

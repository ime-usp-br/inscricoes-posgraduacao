<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Notifications\AprovacaoProfessorPendenteNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EnviarLembretesAprovacaoProfessorCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function comando_envia_lembrete_e_registra_pendencia_do_professor(): void
    {
        Notification::fake();

        $professor = User::factory()->create();
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);

        $disciplina = $inscricao->disciplinaObrigatoria;
        $disciplina->update(['professor_email' => $professor->email]);

        $this->artisan('professor:enviar-lembretes-aprovacao', ['--force' => true])
            ->assertExitCode(0);

        Notification::assertSentTo(
            $professor,
            AprovacaoProfessorPendenteNotification::class,
            function (AprovacaoProfessorPendenteNotification $notification) use ($professor, $inscricao): bool {
                $message = $notification->toMail($professor);

                $this->assertSame('1 inscrição pendente para sua aprovação', $message->subject);
                $this->assertStringContainsString(
                    $inscricao->nome_completo,
                    implode("\n", $message->introLines)
                );
                $this->assertNotNull($notification->emailLogUuid);

                return true;
            }
        );

        $this->assertDatabaseHas('professor_pendency_reminders', [
            'professor_email' => $professor->email,
            'user_id' => $professor->id,
            'inscricao_id' => $inscricao->id,
            'disciplina_ofertada_id' => $disciplina->id,
            'slot' => 'obrigatoria',
        ]);
    }

    #[Test]
    public function comando_usa_codpes_para_encontrar_contato_quando_disciplina_nao_tem_email(): void
    {
        Notification::fake();

        $professor = User::factory()->create([
            'codpes' => 123456,
            'email' => 'docente@usp.br',
        ]);
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);

        $disciplina = $inscricao->disciplinaObrigatoria;
        $disciplina->update([
            'professor_email' => null,
            'professor_codpes' => $professor->codpes,
        ]);

        $this->artisan('professor:enviar-lembretes-aprovacao', ['--force' => true])
            ->assertExitCode(0);

        Notification::assertSentTo($professor, AprovacaoProfessorPendenteNotification::class);

        $this->assertDatabaseHas('professor_pendency_reminders', [
            'professor_email' => $professor->email,
            'user_id' => $professor->id,
            'inscricao_id' => $inscricao->id,
            'disciplina_ofertada_id' => $disciplina->id,
            'slot' => 'obrigatoria',
        ]);
    }

    #[Test]
    public function comando_nao_envia_lembrete_antes_do_inicio_da_analise_dos_professores(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));
        Notification::fake();

        $professor = User::factory()->create();
        $inscricao = $this->criarInscricaoComPendencia($professor, [
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-07-01',
            'data_fim_analise_professor' => '2026-07-31',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);

        $this->artisan('professor:enviar-lembretes-aprovacao', ['--force' => true])
            ->assertExitCode(0);

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('professor_pendency_reminders', [
            'inscricao_id' => $inscricao->id,
        ]);
    }

    #[Test]
    public function comando_nao_envia_lembrete_depois_do_fim_da_analise_dos_professores(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));
        Notification::fake();

        $professor = User::factory()->create();
        $inscricao = $this->criarInscricaoComPendencia($professor, [
            'data_inicio_inscricao' => '2026-04-01',
            'data_fim_inscricao' => '2026-04-30',
            'data_inicio_analise_secretaria' => '2026-05-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-05-01',
            'data_fim_analise_professor' => '2026-05-31',
            'data_inicio_aceite' => '2026-07-01',
            'data_fim_aceite' => '2026-07-31',
        ]);

        $this->artisan('professor:enviar-lembretes-aprovacao', ['--force' => true])
            ->assertExitCode(0);

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('professor_pendency_reminders', [
            'inscricao_id' => $inscricao->id,
        ]);
    }

    #[Test]
    public function comando_envia_lembrete_durante_apenas_a_analise_dos_professores(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));
        Notification::fake();

        $professor = User::factory()->create();
        $inscricao = $this->criarInscricaoComPendencia($professor, [
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-05-01',
            'data_fim_analise_secretaria' => '2026-05-31',
            'data_inicio_analise_professor' => '2026-06-01',
            'data_fim_analise_professor' => '2026-06-30',
            'data_inicio_aceite' => '2026-07-01',
            'data_fim_aceite' => '2026-07-31',
        ]);

        $this->artisan('professor:enviar-lembretes-aprovacao', ['--force' => true])
            ->assertExitCode(0);

        Notification::assertSentTo($professor, AprovacaoProfessorPendenteNotification::class);
        $this->assertDatabaseHas('professor_pendency_reminders', [
            'inscricao_id' => $inscricao->id,
            'professor_email' => $professor->email,
        ]);
    }

    #[Test]
    public function comando_considera_apenas_periodo_com_analise_de_professor_aberta(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));
        Notification::fake();

        $professorAberto = User::factory()->create();
        $inscricaoAberta = $this->criarInscricaoComPendencia($professorAberto, [
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-06-01',
            'data_fim_analise_professor' => '2026-06-30',
            'data_inicio_aceite' => '2026-07-01',
            'data_fim_aceite' => '2026-07-31',
        ]);

        $professorFechado = User::factory()->create();
        $inscricaoFechada = $this->criarInscricaoComPendencia($professorFechado, [
            'data_inicio_inscricao' => '2026-04-01',
            'data_fim_inscricao' => '2026-04-30',
            'data_inicio_analise_secretaria' => '2026-05-01',
            'data_fim_analise_secretaria' => '2026-05-31',
            'data_inicio_analise_professor' => '2026-05-01',
            'data_fim_analise_professor' => '2026-05-31',
            'data_inicio_aceite' => '2026-06-01',
            'data_fim_aceite' => '2026-06-30',
        ]);

        $this->artisan('professor:enviar-lembretes-aprovacao', ['--force' => true])
            ->assertExitCode(0);

        Notification::assertSentTo($professorAberto, AprovacaoProfessorPendenteNotification::class);
        Notification::assertNotSentTo($professorFechado, AprovacaoProfessorPendenteNotification::class);
        $this->assertDatabaseHas('professor_pendency_reminders', [
            'inscricao_id' => $inscricaoAberta->id,
        ]);
        $this->assertDatabaseMissing('professor_pendency_reminders', [
            'inscricao_id' => $inscricaoFechada->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributosPeriodo
     */
    private function criarInscricaoComPendencia(User $professor, array $atributosPeriodo): Inscricao
    {
        $periodo = Periodo::factory()->create($atributosPeriodo);
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);

        $inscricao->disciplinaObrigatoria->update(['professor_email' => $professor->email]);

        return $inscricao;
    }
}

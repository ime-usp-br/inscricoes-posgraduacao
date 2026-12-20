<?php

namespace Tests\Feature;

use App\Enums\AceiteDisciplinaDecisao;
use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\PeriodoTipo;
use App\Jobs\EnviarConviteAceiteJob;
use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Services\AceiteInscricaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AceitePeriodoAceiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'aceite.habilitado' => true,
            'aceite.envio_automatico' => false,
        ]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function convite_usa_a_data_final_de_aceite_do_periodo_e_nao_o_dia_do_envio(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => '2027-01-10',
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);

        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->assertSame('2027-01-10 23:59:59', $aceite->prazo_aceite_em?->format('Y-m-d H:i:s'));
        $this->assertNull($aceite->notificacao_enviada_em);
    }

    #[Test]
    public function criar_convite_exige_data_final_de_aceite_no_periodo(): void
    {
        $periodo = Periodo::factory()->create();
        Periodo::query()->whereKey($periodo->id)->update(['data_fim_aceite' => null]);
        $periodo->refresh();
        $inscricao = $this->criarInscricaoAprovada($periodo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Defina as datas de início e fim de aceite do período antes de criar convites.');

        app(AceiteInscricaoService::class)->criarConvite($inscricao, false);
    }

    #[Test]
    public function sincronizacao_informa_erro_quando_periodo_nao_tem_data_final_de_aceite(): void
    {
        Queue::fake();

        $admin = $this->usuarioComRole('Admin');
        $periodo = Periodo::factory()->create();
        Periodo::query()->whereKey($periodo->id)->update(['data_fim_aceite' => null]);
        $periodo->refresh();
        $this->criarInscricaoAprovada($periodo);

        $this->actingAs($admin)
            ->from(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->post(route('secretaria.aceites.reprocessar'), ['periodo_id' => $periodo->id])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHasErrors('aceite');

        $this->assertDatabaseCount('aceites_inscricoes', 0);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function secretaria_ve_data_final_e_acao_de_reabertura_em_lote(): void
    {
        $secretario = $this->usuarioComRole('Secretario');
        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => '2027-01-10',
        ]);

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSee('Período de aceite')
            ->assertSee('10/01/2027 23:59')
            ->assertSee('Alterar data final')
            ->assertSee('Salvar data final e reabrir em lote')
            ->assertSee("open-modal', 'reabrir-aceite-lote'", false)
            ->assertSee('name="novo_prazo"', false)
            ->assertDontSee("onsubmit=\"return confirm('Atualizar a data final", false);
    }

    #[Test]
    public function reabertura_em_lote_atualiza_data_do_periodo_e_aceites_do_periodo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $admin = $this->usuarioComRole('Admin');
        $prazoAntigo = now()->subDays(2)->endOfDay();
        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => $prazoAntigo,
        ]);

        $inscricaoExpirada = $this->criarInscricaoAprovada($periodo);
        $expirado = AceiteInscricao::factory()->paraInscricao($inscricaoExpirada)->create([
            'status' => AceiteInscricaoStatus::Expirado,
            'prazo_aceite_em' => $prazoAntigo,
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => $prazoAntigo->copy()->subDays(5),
            'lembrete_status' => AceiteNotificacaoStatus::Enviada,
            'lembrete_enviado_em' => $prazoAntigo->copy(),
        ]);
        $expirado->disciplinas()->create([
            'slot' => 'obrigatoria',
            'disciplina_ofertada_id' => $inscricaoExpirada->disciplina_obrigatoria_id,
            'decisao' => AceiteDisciplinaDecisao::Aceita,
        ]);

        $inscricaoRespondida = $this->criarInscricaoAprovada($periodo);
        $respondido = AceiteInscricao::factory()->paraInscricao($inscricaoRespondida)->create([
            'status' => AceiteInscricaoStatus::Respondido,
            'prazo_aceite_em' => $prazoAntigo,
            'respondido_em' => $prazoAntigo->copy()->subDay(),
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => $prazoAntigo->copy()->subDays(5),
            'lembrete_status' => AceiteNotificacaoStatus::Enviada,
            'lembrete_enviado_em' => $prazoAntigo->copy(),
        ]);
        $respondido->disciplinas()->create([
            'slot' => 'obrigatoria',
            'disciplina_ofertada_id' => $inscricaoRespondida->disciplina_obrigatoria_id,
            'decisao' => AceiteDisciplinaDecisao::Aceita,
        ]);

        $inscricaoCancelada = $this->criarInscricaoAprovada($periodo);
        $cancelado = AceiteInscricao::factory()->paraInscricao($inscricaoCancelada)->create([
            'status' => AceiteInscricaoStatus::Cancelado,
            'prazo_aceite_em' => $prazoAntigo,
            'cancelado_em' => $prazoAntigo->copy()->subDay(),
        ]);

        $novaData = '2027-01-10';
        $novoPrazo = Carbon::parse($novaData, Periodo::BRASILIA_TIMEZONE)->endOfDay();

        $this->actingAs($admin)
            ->post(route('secretaria.aceites.reabrir-lote'), [
                'periodo_id' => $periodo->id,
                'novo_prazo' => $novaData,
                'motivo' => 'Prorrogação do prazo',
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $periodo->refresh();
        $this->assertSame($novoPrazo->toDateTimeString(), $periodo->data_fim_aceite?->toDateTimeString());

        $expirado->refresh();
        $this->assertSame(AceiteInscricaoStatus::Pendente, $expirado->status);
        $this->assertSame($novoPrazo->toDateTimeString(), $expirado->prazo_aceite_em?->toDateTimeString());
        $this->assertNull($expirado->respondido_em);
        $this->assertSame(AceiteNotificacaoStatus::NaoEnviada, $expirado->lembrete_status);
        $this->assertNull($expirado->lembrete_enviado_em);
        $this->assertSame('Prorrogação do prazo', $expirado->motivo_cancelamento);
        $this->assertSame(0, $expirado->disciplinas()->count());

        $respondido->refresh();
        $this->assertSame(AceiteInscricaoStatus::Respondido, $respondido->status);
        $this->assertSame($novoPrazo->toDateTimeString(), $respondido->prazo_aceite_em?->toDateTimeString());
        $this->assertNotNull($respondido->respondido_em);
        $this->assertSame(AceiteNotificacaoStatus::NaoEnviada, $respondido->lembrete_status);
        $this->assertSame(1, $respondido->disciplinas()->count());

        $cancelado->refresh();
        $this->assertSame(AceiteInscricaoStatus::Cancelado, $cancelado->status);
        $this->assertSame($prazoAntigo->toDateTimeString(), $cancelado->prazo_aceite_em?->toDateTimeString());
    }

    #[Test]
    public function secretaria_pode_alterar_data_final_em_lote(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $secretario = $this->usuarioComRole('Secretario');
        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => now()->addDays(2)->endOfDay(),
        ]);

        $novaData = '2027-01-10';
        $novoPrazo = Carbon::parse($novaData, Periodo::BRASILIA_TIMEZONE)->endOfDay();

        $this->actingAs($secretario)
            ->post(route('secretaria.aceites.reabrir-lote'), [
                'periodo_id' => $periodo->id,
                'novo_prazo' => $novaData,
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $this->assertSame(
            $novoPrazo->toDateTimeString(),
            $periodo->refresh()->data_fim_aceite?->toDateTimeString()
        );
    }

    #[Test]
    public function reabertura_individual_nao_altera_a_data_final_do_periodo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $admin = $this->usuarioComRole('Admin');
        $prazoDoPeriodo = now()->addDays(10)->endOfDay();
        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => $prazoDoPeriodo,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = AceiteInscricao::factory()->paraInscricao($inscricao)->respondido()->create([
            'prazo_aceite_em' => now()->subDay()->endOfDay(),
        ]);
        $aceite->disciplinas()->create([
            'slot' => 'obrigatoria',
            'disciplina_ofertada_id' => $inscricao->disciplina_obrigatoria_id,
            'decisao' => AceiteDisciplinaDecisao::Aceita,
        ]);

        $novaDataIndividual = '2026-12-20';
        $novoPrazoIndividual = Carbon::parse($novaDataIndividual, Periodo::BRASILIA_TIMEZONE)->endOfDay();

        $this->actingAs($admin)
            ->post(route('secretaria.aceites.reabrir', $aceite), [
                'novo_prazo' => $novaDataIndividual,
                'motivo' => 'Reabertura individual',
            ])
            ->assertSessionHas('success');

        $aceite->refresh();
        $this->assertSame(AceiteInscricaoStatus::Pendente, $aceite->status);
        $this->assertSame($novoPrazoIndividual->toDateTimeString(), $aceite->prazo_aceite_em?->toDateTimeString());
        $this->assertNull($aceite->respondido_em);
        $this->assertSame(0, $aceite->disciplinas()->count());

        $periodo->refresh();
        $this->assertSame($prazoDoPeriodo->toDateTimeString(), $periodo->data_fim_aceite?->toDateTimeString());
    }

    #[Test]
    public function erro_de_validacao_em_lote_preserva_valores_e_reabre_modal_de_lote(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $secretario = $this->usuarioComRole('Secretario');
        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => '2027-01-10',
        ]);
        $motivo = str_repeat('b', 2001);

        $this->actingAs($secretario)
            ->from(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->post(route('secretaria.aceites.reabrir-lote'), [
                'periodo_id' => $periodo->id,
                'novo_prazo' => '2027-01-20',
                'motivo' => $motivo,
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHasErrors('motivo', null, 'reabrir-aceite-lote');

        $response = $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]));

        $response->assertOk();
        $response->assertSeeInOrder([
            "x-on:open-modal.window=\"\$event.detail == 'reabrir-aceite-lote' ? show = true : null\"",
            'style="display: block;"',
        ], false);
        $response->assertSee('value="2027-01-20"', false);
        $response->assertSee('value="'.$motivo.'"', false);
    }

    #[Test]
    public function erro_de_validacao_individual_nao_abre_modal_em_lote_e_preserva_valores(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $admin = $this->usuarioComRole('Admin');
        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = AceiteInscricao::factory()->paraInscricao($inscricao)->create();

        $this->actingAs($admin)
            ->from(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->post(route('secretaria.aceites.reabrir', $aceite), [
                'novo_prazo' => '2026-12-14',
                'motivo' => 'Motivo preservado',
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHasErrors('novo_prazo', null, 'reabrir-aceite-'.$aceite->id);

        $response = $this->actingAs($admin)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]));

        $response->assertOk();
        $response->assertSeeInOrder([
            "x-on:open-modal.window=\"\$event.detail == 'reabrir-aceite-lote' ? show = true : null\"",
            'style="display: none;"',
        ], false);
        $response->assertSeeInOrder([
            "x-on:open-modal.window=\"\$event.detail == 'reabrir-aceite-{$aceite->id}' ? show = true : null\"",
            'style="display: block;"',
        ], false);
        $response->assertSee('value="2026-12-14"', false);
        $response->assertSee('value="Motivo preservado"', false);
    }

    #[Test]
    public function erro_de_validacao_ao_cancelar_preserva_motivo_e_reabre_modal_individual(): void
    {
        $admin = $this->usuarioComRole('Admin');
        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = AceiteInscricao::factory()->paraInscricao($inscricao)->create();
        $motivo = str_repeat('a', 2001);

        $this->actingAs($admin)
            ->from(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->post(route('secretaria.aceites.cancelar', $aceite), [
                'motivo' => $motivo,
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHasErrors('motivo', null, 'cancelar-aceite-'.$aceite->id);

        $response = $this->actingAs($admin)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]));

        $response->assertOk();
        $response->assertSeeInOrder([
            "x-on:open-modal.window=\"\$event.detail == 'reabrir-aceite-lote' ? show = true : null\"",
            'style="display: none;"',
        ], false);
        $response->assertSeeInOrder([
            "x-on:open-modal.window=\"\$event.detail == 'cancelar-aceite-{$aceite->id}' ? show = true : null\"",
            'style="display: block;"',
        ], false);
        $response->assertSee('value="'.$motivo.'"', false);
    }

    #[Test]
    public function atualizar_periodo_sincroniza_o_prazo_dos_aceites_existentes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $secretario = $this->usuarioComRole('Secretario');
        $prazoAntigo = now()->addDays(5)->endOfDay();
        $periodo = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'tipo' => PeriodoTipo::Regular,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
            'data_fim_aceite' => $prazoAntigo,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = AceiteInscricao::factory()->paraInscricao($inscricao)->create([
            'prazo_aceite_em' => $prazoAntigo,
        ]);

        $novaData = '2027-01-20';
        $novoPrazo = Carbon::parse($novaData, Periodo::BRASILIA_TIMEZONE)->endOfDay();

        $this->actingAs($secretario)
            ->put(route('periodo.update', $periodo), [
                'ano' => 2026,
                'semestre' => 2,
                'tipo' => PeriodoTipo::Regular->value,
                'nome' => null,
                'data_inicio_inscricao' => now()->subWeek()->toDateString(),
                'data_fim_inscricao' => now()->addWeek()->toDateString(),
                'data_inicio_analise_secretaria' => now()->subWeek()->addDay()->toDateString(),
                'data_inicio_analise_professor' => now()->subWeek()->addDay()->toDateString(),
                'data_fim_analise_secretaria' => now()->addWeek()->addDays(5)->toDateString(),
                'data_fim_analise_professor' => now()->addWeek()->addDays(5)->toDateString(),
                'data_inicio_aceite' => now()->subWeek()->addDays(10)->toDateString(),
                'data_fim_aceite' => $novaData,
            ])
            ->assertRedirect(route('periodo.index'))
            ->assertSessionHas('success');

        $this->assertSame($novoPrazo->toDateTimeString(), $periodo->refresh()->data_fim_aceite?->toDateTimeString());
        $this->assertSame($novoPrazo->toDateTimeString(), $aceite->refresh()->prazo_aceite_em?->toDateTimeString());
    }

    #[Test]
    public function reenviar_convite_nao_altera_o_prazo_do_aceite(): void
    {
        Queue::fake();

        $secretario = $this->usuarioComRole('Secretario');
        $prazo = now()->addDays(5)->endOfDay();
        $periodo = Periodo::factory()->create(['data_fim_aceite' => $prazo]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = AceiteInscricao::factory()->paraInscricao($inscricao)->create([
            'status' => AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => $prazo,
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subDays(2),
        ]);

        $this->actingAs($secretario)
            ->post(route('secretaria.aceites.reenviar', $aceite))
            ->assertSessionHas('success');

        $aceite->refresh();
        $this->assertSame($prazo->toDateTimeString(), $aceite->prazo_aceite_em?->toDateTimeString());
        $this->assertSame(AceiteNotificacaoStatus::Agendada, $aceite->notificacao_status);
        Queue::assertPushed(EnviarConviteAceiteJob::class, 1);
    }

    #[Test]
    public function tela_de_aceites_exibe_acao_de_reenvio_em_lote_por_periodo(): void
    {
        $secretario = $this->usuarioComRole('Secretario');
        $periodo = Periodo::factory()->create();

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSee('Reenviar convites pendentes')
            ->assertSee(route('secretaria.aceites.reenviar-lote'), false);
    }

    #[Test]
    public function card_de_convites_pendentes_exibe_contagem_cooldown_e_tempo_restante(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $secretario = $this->usuarioComRole('Secretario');
        $prazo = now()->addDays(5)->endOfDay();
        $periodo = Periodo::factory()->create([
            'data_inicio_aceite' => now()->subDay()->startOfDay(),
            'data_fim_aceite' => $prazo,
        ]);

        $emCooldown = AceiteInscricao::factory()
            ->paraInscricao($this->criarInscricaoAprovada($periodo))
            ->create([
                'status' => AceiteInscricaoStatus::Pendente,
                'prazo_aceite_em' => $prazo,
                'notificacao_status' => AceiteNotificacaoStatus::Enviada,
                'notificacao_enviada_em' => now()->subHours(2),
            ]);

        AceiteInscricao::factory()
            ->paraInscricao($this->criarInscricaoAprovada($periodo))
            ->create([
                'status' => AceiteInscricaoStatus::Pendente,
                'prazo_aceite_em' => $prazo,
                'notificacao_status' => AceiteNotificacaoStatus::Enviada,
                'notificacao_enviada_em' => now()->subDays(3),
            ]);

        AceiteInscricao::factory()
            ->paraInscricao($this->criarInscricaoAprovada($periodo))
            ->respondido()
            ->create([
                'status' => AceiteInscricaoStatus::Respondido,
                'prazo_aceite_em' => $prazo,
                'notificacao_status' => AceiteNotificacaoStatus::Enviada,
                'notificacao_enviada_em' => now()->subDays(3),
            ]);

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSeeText('2 convite(s) pendente(s) no período.')
            ->assertSeeText('Cooldown de reenvio: 24h.')
            ->assertSeeText('Cooldown ativo: 1 convite(s) em espera; faltam 22h 00min')
            ->assertSeeText('(próximo reenvio em 16/12/2026 08:00).');

        $this->assertNotNull($emCooldown->fresh());
    }

    #[Test]
    public function reabertura_individual_notifica_candidato_com_novo_convite(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $admin = $this->usuarioComRole('Admin');
        $prazoPeriodo = now()->addDays(10)->endOfDay();
        $periodo = Periodo::factory()->create([
            'data_inicio_aceite' => now()->subDays(10)->startOfDay(),
            'data_fim_aceite' => $prazoPeriodo,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = AceiteInscricao::factory()->paraInscricao($inscricao)->respondido()->create([
            'prazo_aceite_em' => now()->subDay()->endOfDay(),
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subDays(5),
            'notificacao_tentativas' => 2,
        ]);
        $aceite->disciplinas()->create([
            'slot' => 'obrigatoria',
            'disciplina_ofertada_id' => $inscricao->disciplina_obrigatoria_id,
            'decisao' => AceiteDisciplinaDecisao::Aceita,
        ]);

        $this->actingAs($admin)
            ->from(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->post(route('secretaria.aceites.reabrir', $aceite), [
                'novo_prazo' => '2026-12-20',
                'motivo' => 'Reabertura individual',
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $aceite->refresh();

        $this->assertSame(AceiteInscricaoStatus::Pendente, $aceite->status);
        $this->assertSame('2026-12-20 23:59:59', $aceite->prazo_aceite_em?->format('Y-m-d H:i:s'));
        $this->assertSame(0, $aceite->disciplinas()->count());
        $this->assertSame(AceiteNotificacaoStatus::Agendada, $aceite->notificacao_status);
        $this->assertNotNull($aceite->notificacao_agendada_em);
        $this->assertNull($aceite->notificacao_enviada_em);
        $this->assertSame(0, $aceite->notificacao_tentativas);
        $this->assertSame(AceiteNotificacaoStatus::NaoEnviada, $aceite->lembrete_status);

        Queue::assertPushed(EnviarConviteAceiteJob::class, 1);
        Queue::assertPushed(
            EnviarConviteAceiteJob::class,
            fn (EnviarConviteAceiteJob $job): bool => $job->aceiteId === $aceite->id,
        );
    }

    #[Test]
    public function reabertura_em_lote_notifica_apenas_os_aceites_reabertos(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $admin = $this->usuarioComRole('Admin');
        $prazoAntigo = now()->subDays(2)->endOfDay();
        $periodo = Periodo::factory()->create([
            'data_inicio_aceite' => now()->subDays(10)->startOfDay(),
            'data_fim_aceite' => $prazoAntigo,
        ]);

        $inscricaoExpirada = $this->criarInscricaoAprovada($periodo);
        $expirado = AceiteInscricao::factory()->paraInscricao($inscricaoExpirada)->create([
            'status' => AceiteInscricaoStatus::Expirado,
            'prazo_aceite_em' => $prazoAntigo,
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => $prazoAntigo->copy()->subDays(5),
            'notificacao_tentativas' => 1,
        ]);

        $inscricaoRespondida = $this->criarInscricaoAprovada($periodo);
        $respondido = AceiteInscricao::factory()->paraInscricao($inscricaoRespondida)->create([
            'status' => AceiteInscricaoStatus::Respondido,
            'prazo_aceite_em' => $prazoAntigo,
            'respondido_em' => $prazoAntigo->copy()->subDay(),
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => $prazoAntigo->copy()->subDays(5),
        ]);

        $inscricaoCancelada = $this->criarInscricaoAprovada($periodo);
        $cancelado = AceiteInscricao::factory()->paraInscricao($inscricaoCancelada)->create([
            'status' => AceiteInscricaoStatus::Cancelado,
            'prazo_aceite_em' => $prazoAntigo,
            'cancelado_em' => $prazoAntigo->copy()->subDay(),
        ]);

        $this->actingAs($admin)
            ->post(route('secretaria.aceites.reabrir-lote'), [
                'periodo_id' => $periodo->id,
                'novo_prazo' => '2026-12-20',
                'motivo' => 'Prorrogação do prazo',
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $expirado->refresh();
        $this->assertSame(AceiteInscricaoStatus::Pendente, $expirado->status);
        $this->assertSame(AceiteNotificacaoStatus::Agendada, $expirado->notificacao_status);
        $this->assertNotNull($expirado->notificacao_agendada_em);
        $this->assertNull($expirado->notificacao_enviada_em);
        $this->assertSame(0, $expirado->notificacao_tentativas);

        $respondido->refresh();
        $this->assertSame(AceiteInscricaoStatus::Respondido, $respondido->status);
        $this->assertSame(AceiteNotificacaoStatus::Enviada, $respondido->notificacao_status);
        $this->assertNotNull($respondido->notificacao_enviada_em);

        $cancelado->refresh();
        $this->assertSame(AceiteInscricaoStatus::Cancelado, $cancelado->status);
        $this->assertSame($prazoAntigo->toDateTimeString(), $cancelado->prazo_aceite_em?->toDateTimeString());

        Queue::assertPushed(EnviarConviteAceiteJob::class, 1);
        Queue::assertPushed(
            EnviarConviteAceiteJob::class,
            fn (EnviarConviteAceiteJob $job): bool => $job->aceiteId === $expirado->id,
        );
    }

    #[Test]
    public function reenvio_em_lote_considera_apenas_convites_pendentes_e_honra_cooldown(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $secretario = $this->usuarioComRole('Secretario');
        $prazo = now()->addDays(5)->endOfDay();
        $periodo = Periodo::factory()->create([
            'data_inicio_aceite' => now()->subDay()->startOfDay(),
            'data_fim_aceite' => $prazo,
        ]);

        $inscricaoPendente = $this->criarInscricaoAprovada($periodo);
        $pendente = AceiteInscricao::factory()->paraInscricao($inscricaoPendente)->create([
            'status' => AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => $prazo,
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subDays(2),
        ]);

        $inscricaoRecente = $this->criarInscricaoAprovada($periodo);
        $recente = AceiteInscricao::factory()->paraInscricao($inscricaoRecente)->create([
            'status' => AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => $prazo,
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subHour(),
        ]);

        $inscricaoSemEmail = $this->criarInscricaoAprovada($periodo);
        $inscricaoSemEmail->update(['email' => null]);
        $semEmail = AceiteInscricao::factory()->paraInscricao($inscricaoSemEmail)->create([
            'status' => AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => $prazo,
            'notificacao_status' => AceiteNotificacaoStatus::NaoEnviada,
        ]);

        $inscricaoRespondida = $this->criarInscricaoAprovada($periodo);
        $respondido = AceiteInscricao::factory()->paraInscricao($inscricaoRespondida)->create([
            'status' => AceiteInscricaoStatus::Respondido,
            'prazo_aceite_em' => $prazo,
            'respondido_em' => now()->subHour(),
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subDays(2),
        ]);

        $this->actingAs($secretario)
            ->post(route('secretaria.aceites.reenviar-lote'), [
                'periodo_id' => $periodo->id,
            ])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $this->assertSame(AceiteNotificacaoStatus::Agendada, $pendente->refresh()->notificacao_status);
        $this->assertSame(AceiteNotificacaoStatus::Enviada, $recente->refresh()->notificacao_status);
        $this->assertSame(AceiteNotificacaoStatus::NaoEnviada, $semEmail->refresh()->notificacao_status);
        $this->assertSame(AceiteNotificacaoStatus::Enviada, $respondido->refresh()->notificacao_status);

        Queue::assertPushed(EnviarConviteAceiteJob::class, 1);
        Queue::assertPushed(
            EnviarConviteAceiteJob::class,
            fn (EnviarConviteAceiteJob $job): bool => $job->aceiteId === $pendente->id,
        );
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

    private function usuarioComRole(string $role): User
    {
        $usuario = User::factory()->create();
        $usuario->assignRole($role);

        return $usuario;
    }
}

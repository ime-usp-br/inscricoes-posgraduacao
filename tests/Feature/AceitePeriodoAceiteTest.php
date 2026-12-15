<?php

namespace Tests\Feature;

use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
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
        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => null,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Defina a data final de aceite do período antes de criar convites.');

        app(AceiteInscricaoService::class)->criarConvite($inscricao, false);
    }

    #[Test]
    public function sincronizacao_informa_erro_quando_periodo_nao_tem_data_final_de_aceite(): void
    {
        Queue::fake();

        $secretario = $this->usuarioComRole('Secretario');
        $periodo = Periodo::factory()->create([
            'data_fim_aceite' => null,
        ]);
        $this->criarInscricaoAprovada($periodo);

        $this->actingAs($secretario)
            ->from(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->post(route('secretaria.aceites.sincronizar'), ['periodo_id' => $periodo->id])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHasErrors('aceite');

        $this->assertDatabaseCount('aceites_inscricoes', 0);
        Queue::assertNothingPushed();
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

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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AceiteNotificacaoInicioTest extends TestCase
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
    public function aceite_funciona_com_inscricoes_encerradas_durante_o_periodo_de_aceite(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-11-01',
            'data_fim_inscricao' => '2026-11-30',
            'data_inicio_analise_secretaria' => '2026-12-01',
            'data_inicio_analise_professor' => '2026-12-01',
            'data_fim_analise_secretaria' => '2026-12-20',
            'data_fim_analise_professor' => '2026-12-20',
            'data_inicio_aceite' => '2026-12-10',
            'data_fim_aceite' => '2027-01-10',
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->assertSame(\App\Enums\PeriodoStatus::Aceite, $periodo->refresh()->status);
        $this->assertFalse($periodo->inscricoesAbertas());

        $urlShow = $this->urlShow($aceite);
        $this->get($urlShow)->assertOk()->assertSee($inscricao->disciplinaObrigatoria->codigo_completo);

        $urlStore = $this->urlStore($aceite);
        $this->post($urlStore, ['aceites' => ['obrigatoria']])->assertSessionHasNoErrors();

        $this->assertSame(AceiteInscricaoStatus::Respondido, $aceite->refresh()->status);
    }

    #[Test]
    public function aceite_nao_esta_disponivel_antes_do_inicio_do_periodo_de_aceite(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-11-01',
            'data_fim_inscricao' => '2026-12-10',
            'data_inicio_analise_secretaria' => '2026-12-05',
            'data_inicio_analise_professor' => '2026-12-05',
            'data_fim_analise_secretaria' => '2026-12-20',
            'data_fim_analise_professor' => '2026-12-20',
            'data_inicio_aceite' => '2026-12-18',
            'data_fim_aceite' => '2027-01-10',
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->get($this->urlShow($aceite))
            ->assertStatus(403)
            ->assertSee('Aceite ainda não iniciado')
            ->assertSee('18/12/2026 00:00')
            ->assertDontSee('Prazo encerrado');
        $this->assertFalse($aceite->podeResponder());
    }

    #[Test]
    public function notificacao_automatica_espera_o_inicio_do_periodo_de_aceite(): void
    {
        Queue::fake();
        config(['aceite.envio_automatico' => true]);

        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-12-01',
            'data_fim_inscricao' => '2026-12-10',
            'data_inicio_analise_secretaria' => '2026-12-05',
            'data_inicio_analise_professor' => '2026-12-05',
            'data_fim_analise_secretaria' => '2026-12-20',
            'data_fim_analise_professor' => '2026-12-20',
            'data_inicio_aceite' => '2026-12-18',
            'data_fim_aceite' => '2027-01-10',
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);

        $aceite = app(AceiteInscricaoService::class)->notificarSeElegivel($inscricao);

        $this->assertNotNull($aceite);
        $this->assertSame(AceiteNotificacaoStatus::NaoEnviada, $aceite->notificacao_status);
        Queue::assertNothingPushed();

        Carbon::setTestNow(Carbon::create(2026, 12, 18, 0, 6, 0, Periodo::BRASILIA_TIMEZONE));

        $this->artisan('aceites:sincronizar-abertos')->assertSuccessful();

        Queue::assertPushed(EnviarConviteAceiteJob::class, 1);
        $this->assertSame(AceiteNotificacaoStatus::Agendada, $aceite->refresh()->notificacao_status);

        $ultimaSincronizacao = Cache::get(AceiteInscricaoService::chaveUltimaSincronizacao($periodo->id));
        $this->assertIsArray($ultimaSincronizacao);
        $this->assertSame('automatica', $ultimaSincronizacao['origem'] ?? null);
        $this->assertSame(1, $ultimaSincronizacao['resultado']['enfileirados'] ?? null);
    }

    #[Test]
    public function sincronizacao_manual_antes_do_inicio_do_aceite_e_rejeitada(): void
    {
        Queue::fake();

        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $admin = $this->usuarioComRole('Admin');
        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-12-01',
            'data_fim_inscricao' => '2026-12-10',
            'data_inicio_analise_secretaria' => '2026-12-05',
            'data_inicio_analise_professor' => '2026-12-05',
            'data_fim_analise_secretaria' => '2026-12-20',
            'data_fim_analise_professor' => '2026-12-20',
            'data_inicio_aceite' => '2026-12-18',
            'data_fim_aceite' => '2027-01-10',
        ]);
        $this->criarInscricaoAprovada($periodo);

        $this->actingAs($admin)
            ->post(route('secretaria.aceites.reprocessar'), ['periodo_id' => $periodo->id])
            ->assertSessionHasErrors('aceite');

        Queue::assertNothingPushed();
    }

    private function urlShow(AceiteInscricao $aceite): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, [
            'inscricao' => $aceite->inscricao_id,
        ]);
    }

    private function urlStore(AceiteInscricao $aceite): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('inscricao.aceite.store', $aceite->prazo_aceite_em, [
            'inscricao' => $aceite->inscricao_id,
        ]);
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

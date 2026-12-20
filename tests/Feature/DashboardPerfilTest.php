<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardPerfilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'usp_user', 'guard_name' => 'web']);
    }

    #[Test]
    public function secretario_ve_dashboard_com_indicadores_e_atalhos_da_secretaria(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->create();
        Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create();

        $response = $this->actingAs($secretario)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Secretaria')
            ->assertSee('Inscrições no período')
            ->assertSee('Pendentes na Secretaria')
            ->assertSee('Pagamentos em aberto')
            ->assertSee($periodo->nomeExibicao())
            ->assertSee('Central da Secretaria')
            ->assertSee(route('secretaria'), false)
            ->assertSee(route('inscricoes.index', ['periodo_id' => $periodo->id]), false)
            ->assertDontSee('Administração')
            ->assertDontSee('Central do Professor');

        $secao = collect($response->viewData('secoes'))->firstWhere('titulo', 'Secretaria');
        $metricas = collect($secao['metricas'])->keyBy('rotulo');

        $this->assertSame(1, $metricas['Inscrições no período']['valor']);
        $this->assertSame(1, $metricas['Pendentes na Secretaria']['valor']);
        $this->assertSame(0, $metricas['Pagamentos em aberto']['valor']);
    }

    #[Test]
    public function professor_ve_dashboard_com_indicadores_e_atalhos_do_professor(): void
    {
        $professor = User::factory()->create(['email' => 'professor.dashboard@usp.br']);
        $professor->assignRole('Professor');

        $periodo = Periodo::factory()->create();
        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'professor_email' => $professor->email,
            'professor_codpes' => null,
        ]);

        Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        $response = $this->actingAs($professor)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Professor')
            ->assertSee('Inscrições para avaliar')
            ->assertSee('Avaliações pendentes')
            ->assertSee('Minhas disciplinas')
            ->assertSee('Central do Professor')
            ->assertSee(route('professor.inscricoes.index'), false)
            ->assertDontSee('Administração')
            ->assertDontSee('Central da Secretaria');

        $secao = collect($response->viewData('secoes'))->firstWhere('titulo', 'Professor');
        $metricas = collect($secao['metricas'])->keyBy('rotulo');

        $this->assertSame(1, $metricas['Inscrições para avaliar']['valor']);
        $this->assertSame(1, $metricas['Avaliações pendentes']['valor']);
        $this->assertSame(1, $metricas['Minhas disciplinas']['valor']);
    }

    #[Test]
    public function professor_sem_periodo_de_analise_ativo_ve_aviso(): void
    {
        $professor = User::factory()->create();
        $professor->assignRole('Professor');

        $this->actingAs($professor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Professor')
            ->assertSee('Nenhum período de análise dos professores está ativo no momento.')
            ->assertSee('Central do Professor');
    }

    #[Test]
    public function admin_ve_dashboard_com_todas_as_secoes_e_indicadores_administrativos(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        Periodo::factory()->create();

        $response = $this->actingAs($admin)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Administração')
            ->assertSee('Secretaria')
            ->assertSee('Professor')
            ->assertSee('Usuários')
            ->assertSee('Jobs falhados')
            ->assertSee('Jobs pendentes')
            ->assertSee('Abrir painel administrativo')
            ->assertSee(url('/admin'), false)
            ->assertSee(url('/admin/failed-jobs'), false);

        $secoes = collect($response->viewData('secoes'));
        $this->assertSame(
            ['Administração', 'Secretaria', 'Professor'],
            $secoes->pluck('titulo')->all()
        );
        $this->assertSame(1, $secoes->firstWhere('titulo', 'Administração')['metricas'][0]['valor']);
    }

    #[Test]
    public function usuario_sem_papeis_ve_estado_vazio_com_atalhos_basicos(): void
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('usp_user');

        $this->actingAs($usuario)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('Dashboard'))
            ->assertSee('Sua conta está ativa, mas ainda não possui permissões administrativas ou docentes.')
            ->assertSee('Acompanhar inscrição')
            ->assertSee('Editar perfil')
            ->assertSee(route('home'), false)
            ->assertSee(route('profile'), false);
    }
}

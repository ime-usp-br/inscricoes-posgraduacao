<?php

namespace Tests\Feature;

use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InscricaoFiltroPeriodoSecretariaTest extends TestCase
{
    use RefreshDatabase;

    private User $secretario;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);

        $this->secretario = User::factory()->create();
        $this->secretario->assignRole('Secretario');
    }

    #[Test]
    public function listagem_usa_periodo_ativo_por_padrao(): void
    {
        $periodoAtivo = $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();

        $this->criarInscricao($periodoAtivo, 'Candidato do Periodo Ativo');
        $this->criarInscricao($periodoAntigo, 'Candidato do Periodo Antigo');

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSee('Candidato do Periodo Ativo')
            ->assertDontSee('Candidato do Periodo Antigo')
            ->assertViewHas('periodoId', $periodoAtivo->id);
    }

    #[Test]
    public function listagem_respeita_selecao_de_todos_os_periodos(): void
    {
        $periodoAtivo = $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();

        $this->criarInscricao($periodoAtivo, 'Candidato do Periodo Ativo');
        $this->criarInscricao($periodoAntigo, 'Candidato do Periodo Antigo');

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['periodo_id' => '']))
            ->assertOk()
            ->assertSee('Candidato do Periodo Ativo')
            ->assertSee('Candidato do Periodo Antigo')
            ->assertViewHas('todosPeriodos', true);
    }

    #[Test]
    public function listagem_respeita_periodo_especifico_mesmo_com_outro_periodo_ativo(): void
    {
        $periodoAtivo = $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();

        $this->criarInscricao($periodoAtivo, 'Candidato do Periodo Ativo');
        $this->criarInscricao($periodoAntigo, 'Candidato do Periodo Antigo');

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['periodo_id' => $periodoAntigo->id]))
            ->assertOk()
            ->assertDontSee('Candidato do Periodo Ativo')
            ->assertSee('Candidato do Periodo Antigo')
            ->assertViewHas('periodoId', $periodoAntigo->id);
    }

    #[Test]
    public function listagem_sem_periodo_ativo_solicita_filtro_no_acesso_inicial(): void
    {
        $periodoAntigo = $this->criarPeriodoAntigo();
        $this->criarInscricao($periodoAntigo, 'Candidato do Periodo Antigo');

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSeeText('Nenhum período em andamento no momento.')
            ->assertSee('Use o filtro de período para consultar inscrições antigas ou selecione "Todos".', false)
            ->assertDontSee('Candidato do Periodo Antigo')
            ->assertDontSee('Aprovar selecionadas')
            ->assertViewHas('aguardandoSelecaoPeriodo', true)
            ->assertViewHas('inscricoes', fn ($inscricoes): bool => $inscricoes->total() === 0);
    }

    #[Test]
    public function listagem_sem_periodo_ativo_permite_consultar_todos_os_periodos(): void
    {
        $periodoAntigo = $this->criarPeriodoAntigo();
        $this->criarInscricao($periodoAntigo, 'Candidato do Periodo Antigo');

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['periodo_id' => '']))
            ->assertOk()
            ->assertSee('Candidato do Periodo Antigo')
            ->assertDontSee('Nenhum período em andamento no momento.')
            ->assertViewHas('aguardandoSelecaoPeriodo', fn ($aguardando): bool => $aguardando === false);
    }

    #[Test]
    public function listagem_sem_periodo_ativo_permite_consultar_periodo_especifico(): void
    {
        $periodoAntigo = $this->criarPeriodoAntigo();
        $this->criarInscricao($periodoAntigo, 'Candidato do Periodo Antigo');

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['periodo_id' => $periodoAntigo->id]))
            ->assertOk()
            ->assertSee('Candidato do Periodo Antigo')
            ->assertDontSee('Nenhum período em andamento no momento.')
            ->assertViewHas('aguardandoSelecaoPeriodo', fn ($aguardando): bool => $aguardando === false);
    }

    private function criarPeriodoAtivo(): Periodo
    {
        return Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
        ]);
    }

    private function criarPeriodoAntigo(): Periodo
    {
        return Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 1,
            'data_inicio_inscricao' => now()->subMonths(6),
            'data_fim_inscricao' => now()->subMonths(5),
            'data_inicio_analise_secretaria' => now()->subMonths(5),
            'data_inicio_analise_professor' => now()->subMonths(5),
            'data_fim_analise_secretaria' => now()->subMonths(4),
            'data_fim_analise_professor' => now()->subMonths(4),
            'data_inicio_aceite' => now()->subMonths(4),
            'data_fim_aceite' => now()->subMonths(3),
        ]);
    }

    private function criarInscricao(Periodo $periodo, string $nome): Inscricao
    {
        return Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => $nome,
        ]);
    }
}

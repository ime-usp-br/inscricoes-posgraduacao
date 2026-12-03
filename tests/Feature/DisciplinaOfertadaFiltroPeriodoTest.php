<?php

namespace Tests\Feature;

use App\Models\DisciplinaOfertada;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DisciplinaOfertadaFiltroPeriodoTest extends TestCase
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

        $this->criarDisciplina($periodoAtivo, 'Disciplina do Periodo Ativo', '0101');
        $this->criarDisciplina($periodoAntigo, 'Disciplina do Periodo Antigo', '0102');

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index'))
            ->assertOk()
            ->assertSee('Disciplina do Periodo Ativo')
            ->assertDontSee('Disciplina do Periodo Antigo')
            ->assertViewHas('periodoId', $periodoAtivo->id);
    }

    #[Test]
    public function listagem_respeita_selecao_de_todos_os_periodos(): void
    {
        $periodoAtivo = $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();

        $this->criarDisciplina($periodoAtivo, 'Disciplina do Periodo Ativo', '0101');
        $this->criarDisciplina($periodoAntigo, 'Disciplina do Periodo Antigo', '0102');

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index', ['periodo_id' => '']))
            ->assertOk()
            ->assertSee('Disciplina do Periodo Ativo')
            ->assertSee('Disciplina do Periodo Antigo')
            ->assertViewHas('todosPeriodos', true);
    }

    #[Test]
    public function listagem_respeita_periodo_especifico_mesmo_com_outro_periodo_ativo(): void
    {
        $periodoAtivo = $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();

        $this->criarDisciplina($periodoAtivo, 'Disciplina do Periodo Ativo', '0101');
        $this->criarDisciplina($periodoAntigo, 'Disciplina do Periodo Antigo', '0102');

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index', ['periodo_id' => $periodoAntigo->id]))
            ->assertOk()
            ->assertDontSee('Disciplina do Periodo Ativo')
            ->assertSee('Disciplina do Periodo Antigo')
            ->assertViewHas('periodoId', $periodoAntigo->id);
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
        ]);
    }

    private function criarDisciplina(Periodo $periodo, string $nome, string $codigo): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => $codigo,
            'nome' => $nome,
        ]);
    }
}

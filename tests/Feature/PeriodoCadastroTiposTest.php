<?php

namespace Tests\Feature;

use App\Enums\PeriodoTipo;
use App\Models\Periodo;
use App\Models\User;
use App\Services\ReplicadoDisciplinaOfertadaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PeriodoCadastroTiposTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
    }

    #[Test]
    public function rotulo_preserva_periodos_regulares_e_diferencia_os_demais_tipos(): void
    {
        $regular = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 1,
            'tipo' => PeriodoTipo::Regular,
            'nome' => null,
        ]);

        $verao = Periodo::factory()->verao()->create([
            'ano' => 2026,
            'semestre' => 1,
        ]);

        $especial = Periodo::factory()->especial()->comNome('Alunos especiais')->create([
            'ano' => 2026,
            'semestre' => 1,
        ]);

        $this->assertSame('2026/1', $regular->nomeExibicao());
        $this->assertSame('2026/1 — Verão', $verao->nomeExibicao());
        $this->assertSame('2026/1 — Alunos especiais', $especial->nomeExibicao());
    }

    #[Test]
    public function permite_mesmo_semestre_com_tipos_diferentes_em_datas_sequenciais(): void
    {
        $this->criarPeriodoRegular(2026, 1, '2026-01-01', '2026-01-31');
        $this->mockReplicado();

        $this->actingAs($this->secretario())
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Verao->value,
                'nome' => 'Verão 2026',
                'data_inicio_inscricao' => '2026-02-01',
                'data_fim_inscricao' => '2026-02-28',
                'data_inicio_analise_secretaria' => '2026-03-01',
                'data_inicio_analise_professor' => '2026-03-01',
                'data_fim_analise_secretaria' => '2026-03-31',
                'data_fim_analise_professor' => '2026-03-31',
                'data_inicio_aceite' => '2026-04-01',
                'data_fim_aceite' => '2026-04-30',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Periodo::query()->where('ano', 2026)->where('semestre', 1)->count());
        $this->assertDatabaseHas('periodos', [
            'ano' => 2026,
            'semestre' => 1,
            'tipo' => PeriodoTipo::Verao->value,
            'nome' => 'Verão 2026',
        ]);
    }

    #[Test]
    public function rejeita_mesmo_tipo_no_mesmo_semestre(): void
    {
        $this->criarPeriodoRegular(2026, 1, '2026-01-01', '2026-01-31');

        $this->actingAs($this->secretario())
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular->value,
                'nome' => null,
                'data_inicio_inscricao' => '2026-02-01',
                'data_fim_inscricao' => '2026-02-28',
                'data_inicio_analise_secretaria' => '2026-03-01',
                'data_inicio_analise_professor' => '2026-03-01',
                'data_fim_analise_secretaria' => '2026-03-31',
                'data_fim_analise_professor' => '2026-03-31',
                'data_inicio_aceite' => '2026-04-01',
                'data_fim_aceite' => '2026-04-30',
            ])
            ->assertSessionHasErrors('ano');

        $this->assertSame(1, Periodo::query()->count());
    }

    #[Test]
    public function rejeita_sobreposicao_de_janelas_de_inscricao(): void
    {
        $this->criarPeriodoRegular(2026, 1, '2026-01-01', '2026-01-31');

        $this->actingAs($this->secretario())
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Verao->value,
                'nome' => 'Verão 2026',
                'data_inicio_inscricao' => '2026-01-15',
                'data_fim_inscricao' => '2026-02-15',
                'data_inicio_analise_secretaria' => '2026-02-16',
                'data_inicio_analise_professor' => '2026-02-16',
                'data_fim_analise_secretaria' => '2026-03-15',
                'data_fim_analise_professor' => '2026-03-15',
                'data_inicio_aceite' => '2026-03-16',
                'data_fim_aceite' => '2026-04-15',
            ])
            ->assertSessionHasErrors('data_inicio_inscricao');

        $this->assertSame(1, Periodo::query()->count());
    }

    private function criarPeriodoRegular(int $ano, int $semestre, string $inicio, string $fim): Periodo
    {
        return Periodo::factory()->create([
            'ano' => $ano,
            'semestre' => $semestre,
            'tipo' => PeriodoTipo::Regular,
            'data_inicio_inscricao' => $inicio,
            'data_fim_inscricao' => $fim,
            'data_inicio_analise_secretaria' => '2026-02-01',
            'data_inicio_analise_professor' => '2026-02-01',
            'data_fim_analise_secretaria' => '2026-02-28',
            'data_fim_analise_professor' => '2026-02-28',
            'data_inicio_aceite' => '2026-03-01',
            'data_fim_aceite' => '2026-03-31',
        ]);
    }

    private function secretario(): User
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        return $secretario;
    }

    private function mockReplicado(): void
    {
        $mock = $this->mock(ReplicadoDisciplinaOfertadaService::class);
        $mock->shouldReceive('importarParaPeriodo')->andReturn(0);
        $mock->shouldReceive('resumoUltimaImportacao')->andReturn([
            'atribuidas' => 0,
            'multiplos_ministrantes' => 0,
            'sem_ministrantes' => 0,
            'sem_email' => 0,
            'manuais_preservadas' => 0,
            'sincronizacao_falhou' => false,
        ]);
    }
}

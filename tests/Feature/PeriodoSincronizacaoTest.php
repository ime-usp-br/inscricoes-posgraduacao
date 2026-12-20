<?php

namespace Tests\Feature;

use App\Exceptions\ReplicadoServiceException;
use App\Models\Periodo;
use App\Models\User;
use App\Services\ReplicadoDisciplinaOfertadaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\Expectation;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PeriodoSincronizacaoTest extends TestCase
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
    public function botao_de_sincronizacao_aparece_somente_no_periodo_aberto(): void
    {
        $aberto = $this->periodoAberto();
        $antigo = $this->periodoAntigo();

        $this->actingAs($this->secretario)
            ->get(route('periodo.show', $aberto))
            ->assertOk()
            ->assertSee('Sincronizar período atual')
            ->assertSee(route('periodo.sincronizar', $aberto), false);

        $this->actingAs($this->secretario)
            ->get(route('periodo.show', $antigo))
            ->assertOk()
            ->assertDontSee('Sincronizar período atual')
            ->assertDontSee(route('periodo.sincronizar', $antigo), false);
    }

    #[Test]
    public function sincronizar_periodo_ativo_reimporta_e_exibe_resumo(): void
    {
        $periodo = $this->periodoAberto();
        $service = $this->mock(ReplicadoDisciplinaOfertadaService::class);

        /** @var Expectation $importacao */
        $importacao = $service->shouldReceive('importarParaPeriodo');
        $importacao->andReturnUsing(function (Periodo $periodoArgumento, string $dataInicio) use ($periodo): int {
            $this->assertTrue($periodoArgumento->is($periodo));
            $this->assertSame($periodo->data_inicio_inscricao->toDateString(), $dataInicio);

            return 0;
        });

        /** @var Expectation $resumo */
        $resumo = $service->shouldReceive('resumoUltimaImportacao');
        $resumo->andReturn($this->resumo());

        $this->actingAs($this->secretario)
            ->post(route('periodo.sincronizar', $periodo))
            ->assertRedirect(route('periodo.show', $periodo))
            ->assertSessionHas(
                'success',
                'Período sincronizado com sucesso. 0 disciplina(s) importada(s) do Replicado. Docentes: 2 atribuição(ões) automática(s); 1 com múltiplos ministrantes; 1 sem ministrante; 1 sem e-mail definido; 1 atribuição(ões) manual(is) preservada(s).',
            );
    }

    #[Test]
    public function nao_sincroniza_periodo_antigo(): void
    {
        $periodo = $this->periodoAntigo();

        $this->actingAs($this->secretario)
            ->post(route('periodo.sincronizar', $periodo))
            ->assertStatus(422);
    }

    #[Test]
    public function falha_do_replicado_retorna_erro_para_o_periodo(): void
    {
        $periodo = $this->periodoAberto();
        $service = $this->mock(ReplicadoDisciplinaOfertadaService::class);

        /** @var Expectation $importacao */
        $importacao = $service->shouldReceive('importarParaPeriodo');
        $importacao->andThrow(new ReplicadoServiceException('Replicado indisponível'));

        $this->actingAs($this->secretario)
            ->post(route('periodo.sincronizar', $periodo))
            ->assertRedirect(route('periodo.show', $periodo))
            ->assertSessionHasErrors(['replicado' => 'Replicado indisponível']);
    }

    private function periodoAberto(): Periodo
    {
        return Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
        ]);
    }

    private function periodoAntigo(): Periodo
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

    /**
     * @return array{atribuidas: int, multiplos_ministrantes: int, sem_ministrantes: int, sem_email: int, manuais_preservadas: int, sincronizacao_falhou: bool}
     */
    private function resumo(): array
    {
        return [
            'atribuidas' => 2,
            'multiplos_ministrantes' => 1,
            'sem_ministrantes' => 1,
            'sem_email' => 1,
            'manuais_preservadas' => 1,
            'sincronizacao_falhou' => false,
        ];
    }
}

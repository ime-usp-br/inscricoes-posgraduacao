<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ReplicadoDisciplinaOfertadaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\Expectation;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PeriodoResumoDocentesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function salvar_periodo_apresenta_resumo_da_atribuicao_de_docentes(): void
    {
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $service = $this->mock(ReplicadoDisciplinaOfertadaService::class);
        /** @var Expectation $importacao */
        $importacao = $service->shouldReceive('importarParaPeriodo');
        $importacao->andReturn(0);
        /** @var Expectation $resumo */
        $resumo = $service->shouldReceive('resumoUltimaImportacao');
        $resumo->andReturn([
            'atribuidas' => 2,
            'multiplos_ministrantes' => 1,
            'sem_ministrantes' => 1,
            'sem_email' => 1,
            'manuais_preservadas' => 1,
            'sincronizacao_falhou' => false,
        ]);

        $this->actingAs($secretario)
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 2,
                'tipo' => \App\Enums\PeriodoTipo::Regular->value,
                'data_inicio_inscricao' => '2026-08-01',
                'data_fim_inscricao' => '2026-08-31',
                'data_inicio_analise_secretaria' => '2026-09-01',
                'data_inicio_analise_professor' => '2026-09-01',
                'data_fim_analise_secretaria' => '2026-09-30',
                'data_fim_analise_professor' => '2026-09-30',
                'data_inicio_aceite' => '2026-10-01',
                'data_fim_aceite' => '2026-10-31',
            ])
            ->assertRedirect()
            ->assertSessionHas(
                'success',
                'Período criado com sucesso. 0 disciplina(s) importada(s) do Replicado. Docentes: 2 atribuição(ões) automática(s); 1 com múltiplos ministrantes; 1 sem ministrante; 1 sem e-mail definido; 1 atribuição(ões) manual(is) preservada(s).',
            );
    }
}

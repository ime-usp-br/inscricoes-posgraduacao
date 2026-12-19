<?php

namespace Tests\Feature;

use App\Enums\PagamentoDisciplinaStatus;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Remodelação dos filtros das listagens: vocabulário novo, botão de limpar
 * e dependência entre período e disciplina.
 */
class InscricaoFiltrosListagemTest extends TestCase
{
    use RefreshDatabase;

    private Periodo $periodoAtivo;

    private Periodo $periodoAntigo;

    private User $secretario;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);

        $this->periodoAtivo = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
        ]);
        $this->periodoAntigo = Periodo::factory()->create([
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

        $this->secretario = User::factory()->create();
        $this->secretario->assignRole('Secretario');
    }

    #[Test]
    public function dropdown_de_disciplina_depende_do_periodo_selecionado(): void
    {
        $this->criarDisciplina($this->periodoAtivo, '1111', 'Disciplina Periodo Ativo');
        $this->criarDisciplina($this->periodoAntigo, '2222', 'Disciplina Periodo Antigo');

        // Padrão: período ativo, então só as disciplinas dele aparecem.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSee('Disciplina Periodo Ativo')
            ->assertDontSee('Disciplina Periodo Antigo');

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['periodo_id' => $this->periodoAntigo->id]))
            ->assertOk()
            ->assertSee('Disciplina Periodo Antigo')
            ->assertDontSee('Disciplina Periodo Ativo');

        // "Todos" mantém as disciplinas de todos os períodos.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['periodo_id' => '']))
            ->assertOk()
            ->assertSee('Disciplina Periodo Ativo')
            ->assertSee('Disciplina Periodo Antigo');
    }

    #[Test]
    public function filtro_de_disciplina_de_outro_periodo_e_ignorado(): void
    {
        $disciplinaAtiva = $this->criarDisciplina($this->periodoAtivo, '1111', 'Disciplina Periodo Ativo');
        $disciplinaAntiga = $this->criarDisciplina($this->periodoAntigo, '2222', 'Disciplina Periodo Antigo');
        $outraAtiva = $this->criarDisciplina($this->periodoAtivo, '3333', 'Disciplina Outra Ativa');

        $comAtiva = $this->criarInscricao('Candidato Com Disciplina Ativa', $disciplinaAtiva);
        $comOutra = $this->criarInscricao('Candidato Com Outra Disciplina', $outraAtiva);

        // Disciplina inexistente no período é descartada: a listagem volta ao padrão.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['disciplina_id' => $disciplinaAntiga->id]))
            ->assertOk()
            ->assertSee($comAtiva->nome_completo)
            ->assertSee($comOutra->nome_completo)
            ->assertDontSee('Disciplina Periodo Antigo');

        // Com disciplina válida no período, o filtro vale para todos os slots.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['disciplina_id' => $disciplinaAtiva->id]))
            ->assertOk()
            ->assertSee($comAtiva->nome_completo)
            ->assertDontSee($comOutra->nome_completo);
    }

    #[Test]
    public function botao_limpar_filtros_somente_quando_ha_filtro_ativo(): void
    {
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertDontSee('Limpar filtros');

        // Selecionar explicitamente o período padrão não é um filtro ativo.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['periodo_id' => $this->periodoAtivo->id]))
            ->assertOk()
            ->assertDontSee('Limpar filtros');

        $filtros = [
            ['q' => 'Candidato'],
            ['pagamento' => 'em_aberto'],
            ['aprovacao' => 'secretaria_pendente'],
            ['periodo_id' => $this->periodoAntigo->id],
            ['periodo_id' => ''],
        ];

        foreach ($filtros as $filtro) {
            $this->actingAs($this->secretario)
                ->get(route('inscricoes.index', $filtro))
                ->assertOk()
                ->assertSee('Limpar filtros')
                ->assertSee('href="'.route('inscricoes.index').'"', false);
        }
    }

    #[Test]
    public function vocabulario_novo_de_pagamento_e_oferecido_e_quitado_filtra_por_conclusao(): void
    {
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSee('Pagamento/isenção em aberto')
            ->assertSee('Aguardando isenção')
            ->assertSee('Quitado')
            ->assertSee('Não aplicável')
            ->assertDontSee('Pagos e não aplicáveis')
            ->assertDontSee('Não pago');

        $quitado = $this->criarInscricao('Candidato Quitado', null, [
            'obrigatoria' => PagamentoDisciplinaStatus::Pago->value,
        ]);
        $emAberto = $this->criarInscricao('Candidato Em Aberto', null, [
            'obrigatoria' => PagamentoDisciplinaStatus::Pendente->value,
        ]);

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['pagamento' => 'quitado']))
            ->assertOk()
            ->assertSee($quitado->nome_completo)
            ->assertDontSee($emAberto->nome_completo);

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['pagamento' => 'em_aberto']))
            ->assertOk()
            ->assertSee($emAberto->nome_completo)
            ->assertDontSee($quitado->nome_completo);
    }

    #[Test]
    public function listagem_do_professor_oferece_limpar_filtros_quando_ha_filtro_ativo(): void
    {
        $professor = User::factory()->create();
        $professor->assignRole('Professor');
        $this->criarDisciplina($this->periodoAtivo, '1111', 'Disciplina Periodo Ativo', $professor->email);

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.index'))
            ->assertOk()
            ->assertDontSee('Limpar filtros');

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.index', ['q' => 'Candidato']))
            ->assertOk()
            ->assertSee('Limpar filtros')
            ->assertSee('href="'.route('professor.inscricoes.index').'"', false);
    }

    private function criarDisciplina(Periodo $periodo, string $codigo, string $nome, ?string $email = null): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'codigo' => $codigo,
            'nome' => $nome,
            'professor_email' => $email,
        ]);
    }

    /**
     * @param  array<string, string>  $pagamentos
     */
    private function criarInscricao(string $nome, ?DisciplinaOfertada $disciplina, ?array $pagamentos = null): Inscricao
    {
        return Inscricao::factory()->concluida()->create([
            'periodo_id' => $this->periodoAtivo->id,
            'nome_completo' => $nome,
            'disciplina_obrigatoria_id' => $disciplina?->id,
            'justificativa_disciplina_obrigatoria' => $disciplina !== null ? 'Justificativa.' : null,
            'pagamentos_disciplinas' => $pagamentos,
        ]);
    }
}

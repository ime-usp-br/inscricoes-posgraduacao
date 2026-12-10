<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\SolicitacaoIsencao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * O contexto da listagem (filtros e página) deve sobreviver ao vai-e-vem
 * entre a lista e o detalhe da inscrição.
 */
class InscricaoContextoListagemTest extends TestCase
{
    use RefreshDatabase;

    private Periodo $periodo;

    private User $secretario;

    private DisciplinaOfertada $disciplina;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);

        $this->periodo = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
        ]);

        $this->secretario = User::factory()->create();
        $this->secretario->assignRole('Secretario');
    }

    #[Test]
    public function link_do_indice_da_secretaria_para_o_detalhe_carrega_filtros(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($this->periodo)->create([
            'nome_completo' => 'Maria Silva',
            'pagamentos_disciplinas' => ['obrigatoria' => 'pendente'],
        ]);

        $filtros = [
            'q' => 'Maria',
            'periodo_id' => $this->periodo->id,
            'aprovacao' => 'secretaria_pendente',
            'pagamento' => 'em_aberto',
        ];

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', $filtros))
            ->assertOk()
            ->assertSee(route('inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)));
    }

    #[Test]
    public function voltar_a_lista_no_detalhe_preserva_filtros(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($this->periodo)->create();

        $filtros = [
            'q' => 'Maria',
            'periodo_id' => $this->periodo->id,
            'aprovacao' => 'secretaria_pendente',
            'pagamento' => 'em_aberto',
            'page' => '2',
        ];

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)))
            ->assertOk()
            ->assertSee(route('inscricoes.index', $filtros));
    }

    #[Test]
    public function formularios_do_detalhe_propagam_filtros_como_campos_ocultos(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($this->periodo)->create();

        $filtros = [
            'q' => 'Maria',
            'periodo_id' => $this->periodo->id,
            'aprovacao' => 'secretaria_pendente',
            'pagamento' => 'em_aberto',
            'page' => '2',
        ];

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)))
            ->assertOk()
            ->assertSee('<input type="hidden" name="q" value="Maria">', false)
            ->assertSee('<input type="hidden" name="aprovacao" value="secretaria_pendente">', false)
            ->assertSee('<input type="hidden" name="pagamento" value="em_aberto">', false)
            ->assertSee('<input type="hidden" name="page" value="2">', false);
    }

    #[Test]
    public function aprovar_disciplina_secretaria_preserva_filtros_no_redirect(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($this->periodo)->create();

        $filtros = [
            'q' => 'Maria',
            'periodo_id' => $this->periodo->id,
            'aprovacao' => 'secretaria_pendente',
            'pagamento' => 'em_aberto',
            'page' => '2',
        ];

        $this->actingAs($this->secretario)
            ->post(
                route('inscricoes.aprovar-secretaria', $inscricao),
                array_merge(['disciplina' => 'obrigatoria'], $filtros),
            )
            ->assertRedirect(route('inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)));

        $this->assertSame(
            AprovacaoSecretariaDisciplina::Aprovado,
            $inscricao->refresh()->aprovacao_obrigatoria_secretaria,
        );
    }

    #[Test]
    public function reprovar_inscricao_secretaria_preserva_filtros_no_redirect(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($this->periodo)->create();

        $filtros = [
            'q' => 'Maria',
            'periodo_id' => $this->periodo->id,
            'aprovacao' => 'secretaria_pendente',
            'page' => '2',
        ];

        $this->actingAs($this->secretario)
            ->post(
                route('inscricoes.reprovar-secretaria', $inscricao),
                array_merge(['justificativa' => 'Documentação incompleta.'], $filtros),
            )
            ->assertRedirect(route('inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)));
    }

    #[Test]
    public function decidir_isencao_preserva_filtros_no_redirect(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas($this->periodo)->create();
        SolicitacaoIsencao::factory()->create(['inscricao_id' => $inscricao->id]);

        $filtros = [
            'q' => 'Maria',
            'periodo_id' => $this->periodo->id,
            'aprovacao' => 'secretaria_pendente',
            'page' => '2',
        ];

        $this->actingAs($this->secretario)
            ->post(
                route('inscricoes.isencao.decidir', $inscricao),
                array_merge(['decisao' => 'aprovar'], $filtros),
            )
            ->assertRedirect(route('inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)));
    }

    #[Test]
    public function link_do_indice_do_professor_para_o_detalhe_carrega_filtros(): void
    {
        [$professor, $inscricao] = $this->criarCenarioProfessor();

        $filtros = [
            'q' => 'Maria',
            'disciplina_id' => $this->disciplina->id,
        ];

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.index', $filtros))
            ->assertOk()
            ->assertSee(route('professor.inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)));
    }

    #[Test]
    public function aprovar_disciplina_professor_preserva_filtros_no_redirect(): void
    {
        [$professor, $inscricao] = $this->criarCenarioProfessor();

        $filtros = [
            'q' => 'Maria',
            'disciplina_id' => $this->disciplina->id,
            'page' => '2',
        ];

        $this->actingAs($professor)
            ->post(
                route('professor.inscricoes.aprovar', $inscricao),
                array_merge(['disciplina' => 'obrigatoria'], $filtros),
            )
            ->assertRedirect(route('professor.inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros)));
    }

    /**
     * @return array{0: User, 1: Inscricao}
     */
    private function criarCenarioProfessor(): array
    {
        $professor = User::factory()->create();
        $professor->assignRole('Professor');

        $this->disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $this->periodo->id,
            'departamento' => 'MAC',
            'professor_email' => $professor->email,
        ]);

        $inscricao = Inscricao::factory()->concluida()->create([
            'periodo_id' => $this->periodo->id,
            'nome_completo' => 'Maria Silva',
            'disciplina_obrigatoria_id' => $this->disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        return [$professor, $inscricao];
    }
}

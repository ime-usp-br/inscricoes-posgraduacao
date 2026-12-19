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

/**
 * A navegação Anterior/Próxima do detalhe do professor segue a ordenação da
 * listagem (concluido_em DESC, id DESC) dentro dos filtros ativos e do escopo
 * docente: só período ativo e inscrições sob responsabilidade do professor.
 */
class InscricaoNavegacaoProfessorTest extends TestCase
{
    use RefreshDatabase;

    private Periodo $periodo;

    private User $professor;

    private DisciplinaOfertada $disciplinaA;

    private DisciplinaOfertada $disciplinaGama;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);

        $this->periodo = Periodo::factory()->create();

        $this->professor = User::factory()->create(['email' => 'prof.a@ime.usp.br']);
        $this->professor->assignRole('Professor');

        $this->disciplinaA = $this->criarDisciplina('0101', 'Disciplina Alfa');
        $this->disciplinaGama = $this->criarDisciplina('0303', 'Disciplina Gama');
    }

    #[Test]
    public function navega_na_ordem_da_listagem_restrita_ao_escopo_do_professor(): void
    {
        $antiga = $this->criarInscricao(now()->subHours(3));
        $meio = $this->criarInscricao(now()->subHours(2));
        $recente = $this->criarInscricao(now()->subHours(1));

        // Entre os timestamps, mas fora do escopo: outro professor...
        $deOutroProfessor = $this->criarInscricao(now()->subMinutes(90), [
            'disciplina_obrigatoria_id' => $this->criarDisciplina('0202', 'Disciplina Beta', 'prof.b@ime.usp.br')->id,
            'nome_completo' => 'Candidato de Outro Professor',
        ]);

        // ...e de um período já encerrado (não pode disputar o período ativo).
        $deOutroPeriodo = $this->criarInscricao(now()->subMinutes(45), [
            'periodo_id' => Periodo::factory()->create([
                'data_inicio_inscricao' => now()->subMonths(6),
                'data_fim_inscricao' => now()->subMonths(5),
                'data_inicio_analise_secretaria' => now()->subMonths(5),
                'data_inicio_analise_professor' => now()->subMonths(5),
                'data_fim_analise_secretaria' => now()->subMonths(4),
                'data_fim_analise_professor' => now()->subMonths(4),
                'data_inicio_aceite' => now()->subMonths(4),
                'data_fim_aceite' => now()->subMonths(3),
            ])->id,
            'nome_completo' => 'Candidato de Outro Periodo',
        ]);

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', $meio))
            ->assertOk()
            ->assertSee($this->link('anterior', $recente), false)
            ->assertSee($this->link('proxima', $antiga), false)
            ->assertDontSee($this->link('anterior', $deOutroProfessor), false)
            ->assertDontSee($this->link('anterior', $deOutroPeriodo), false)
            ->assertDontSee($this->link('proxima', $deOutroProfessor), false)
            ->assertDontSee($this->link('proxima', $deOutroPeriodo), false);
    }

    #[Test]
    public function desabilita_os_botoes_nas_pontas_da_listagem(): void
    {
        $antiga = $this->criarInscricao(now()->subHours(3));
        $meio = $this->criarInscricao(now()->subHours(2));
        $recente = $this->criarInscricao(now()->subHours(1));

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', $recente))
            ->assertOk()
            ->assertSee('data-nav="anterior" aria-disabled="true"', false)
            ->assertSee($this->link('proxima', $meio), false);

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', $antiga))
            ->assertOk()
            ->assertSee('data-nav="proxima" aria-disabled="true"', false)
            ->assertSee($this->link('anterior', $meio), false);

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', $meio))
            ->assertOk()
            ->assertDontSee('aria-disabled="true"', false);
    }

    #[Test]
    public function respeita_os_filtros_ativos_na_navegacao(): void
    {
        $gamaNova = $this->criarInscricao(now()->subHours(1), [
            'disciplina_obrigatoria_id' => $this->disciplinaGama->id,
            'nome_completo' => 'Maria Gama',
        ]);
        $alfaMeio = $this->criarInscricao(now()->subHours(2), ['nome_completo' => 'Maria Alfa']);
        $alfaAntiga = $this->criarInscricao(now()->subHours(3), ['nome_completo' => 'Maria Antiga']);

        $filtros = ['q' => 'Maria', 'disciplina_id' => $this->disciplinaA->id];

        // Filtrando pela disciplina Alfa, a inscrição da Gama fica de fora:
        // $alfaMeio vira a ponta mais recente do conjunto.
        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', array_merge(['inscricao' => $alfaMeio], $filtros)))
            ->assertOk()
            ->assertSee('data-nav="anterior" aria-disabled="true"', false)
            ->assertSee($this->link('proxima', $alfaAntiga, $filtros), false)
            ->assertDontSee($this->link('proxima', $gamaNova), false);

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', array_merge(['inscricao' => $alfaAntiga], $filtros)))
            ->assertOk()
            ->assertSee($this->link('anterior', $alfaMeio, $filtros), false)
            ->assertDontSee($this->link('anterior', $gamaNova), false);
    }

    /**
     * @param  array<string, scalar>  $filtros
     */
    private function link(string $direcao, Inscricao $inscricao, array $filtros = []): string
    {
        $url = route('professor.inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros));

        // {{ }} escapa "&" como "&amp;" no href renderizado.
        return sprintf('data-nav="%s" href="%s"', $direcao, str_replace('&', '&amp;', $url));
    }

    private function criarDisciplina(
        string $codigo,
        string $nome,
        string $professorEmail = 'prof.a@ime.usp.br',
    ): DisciplinaOfertada {
        return DisciplinaOfertada::factory()->create([
            'periodo_id' => $this->periodo->id,
            'departamento' => 'MAT',
            'codigo' => $codigo,
            'nome' => $nome,
            'professor_nome' => null,
            'professor_email' => $professorEmail,
        ]);
    }

    /**
     * @param  array<string, scalar>  $atributos
     */
    private function criarInscricao(?\DateTimeInterface $concluidoEm, array $atributos = []): Inscricao
    {
        return Inscricao::factory()->concluida()->create($atributos + [
            'periodo_id' => $this->periodo->id,
            'concluido_em' => $concluidoEm,
            'nome_completo' => 'Candidato Alfa',
            'disciplina_obrigatoria_id' => $this->disciplinaA->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa obrigatória.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);
    }
}

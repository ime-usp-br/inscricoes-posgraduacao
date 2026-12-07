<?php

namespace Tests\Feature;

use App\Enums\OrigemAtribuicaoDocente;
use App\Models\DisciplinaOfertada;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DisciplinaOfertadaPendenciasDocenteTest extends TestCase
{
    use RefreshDatabase;

    private User $secretario;

    private Periodo $periodo;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        $this->secretario = User::factory()->create();
        $this->secretario->assignRole('Secretario');
        $this->periodo = Periodo::factory()->create();
    }

    #[Test]
    public function listagem_apresenta_multiplos_ministrantes_e_seus_candidatos(): void
    {
        $this->criarDisciplina([
            'nome' => 'Disciplina Ambígua',
            'ministrantes_replicado' => [
                ['codpes' => 123, 'nome' => 'Docente Um', 'emails' => []],
                ['codpes' => 456, 'nome' => 'Docente Dois', 'emails' => []],
            ],
        ]);
        $this->criarDisciplina([
            'nome' => 'Disciplina Automática',
            'professor_nome' => 'Docente Automático',
            'professor_email' => 'automatico@usp.br',
            'professor_codpes' => 999,
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
            'ministrantes_replicado' => [],
        ]);

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index'))
            ->assertOk()
            ->assertSee('Múltiplos ministrantes')
            ->assertSee('Docente Um')
            ->assertSee('Docente Dois')
            ->assertSee('Automática');
    }

    #[Test]
    public function listagem_apresenta_ausencia_de_ministrante_e_email_pendente(): void
    {
        $this->criarDisciplina([
            'nome' => 'Sem Docente',
            'ministrantes_replicado' => [],
        ]);
        $this->criarDisciplina([
            'nome' => 'Sem Contato',
            'professor_nome' => 'Docente Sem Contato',
            'professor_email' => null,
            'professor_codpes' => 999,
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
            'ministrantes_replicado' => [],
        ]);

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index'))
            ->assertOk()
            ->assertSee('Sem ministrante')
            ->assertSee('E-mail pendente');
    }

    #[Test]
    public function filtro_de_pendencias_exibe_somente_disciplinas_que_precisam_de_revisao(): void
    {
        $this->criarDisciplina([
            'nome' => 'Disciplina Ambígua',
            'ministrantes_replicado' => [
                ['codpes' => 123, 'nome' => 'Docente Um', 'emails' => []],
                ['codpes' => 456, 'nome' => 'Docente Dois', 'emails' => []],
            ],
        ]);
        $this->criarDisciplina([
            'nome' => 'Disciplina Sem Contato',
            'professor_email' => null,
            'professor_codpes' => 999,
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
            'ministrantes_replicado' => [],
        ]);
        $this->criarDisciplina([
            'nome' => 'Disciplina Automática',
            'professor_email' => 'automatico@usp.br',
            'professor_codpes' => 888,
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
            'ministrantes_replicado' => [],
        ]);
        $this->criarDisciplina([
            'nome' => 'Disciplina Legada',
            'ministrantes_replicado' => null,
        ]);

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index'))
            ->assertSee('Não sincronizado');

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index', ['docente' => 'pendentes']))
            ->assertOk()
            ->assertSee('Disciplina Ambígua')
            ->assertSee('Disciplina Sem Contato')
            ->assertDontSee('Disciplina Automática')
            ->assertDontSee('Disciplina Legada');
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function criarDisciplina(array $atributos): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create(array_merge([
            'periodo_id' => $this->periodo->id,
            'professor_nome' => null,
            'professor_email' => null,
            'professor_codpes' => null,
            'professor_atribuicao_origem' => null,
            'ministrantes_replicado' => null,
        ], $atributos));
    }
}

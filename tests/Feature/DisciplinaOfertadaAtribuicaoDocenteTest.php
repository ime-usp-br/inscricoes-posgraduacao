<?php

namespace Tests\Feature;

use App\Enums\OrigemAtribuicaoDocente;
use App\Models\DisciplinaOfertada;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DisciplinaOfertadaAtribuicaoDocenteTest extends TestCase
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
    public function codpes_da_acesso_mesmo_quando_o_email_da_disciplina_e_um_alias_diferente(): void
    {
        $professor = User::factory()->create([
            'codpes' => 12345,
            'email' => 'alias@ime.usp.br',
        ]);
        $disciplina = $this->criarDisciplina([
            'professor_email' => 'email.oficial@ime.usp.br',
            'professor_codpes' => 12345,
        ]);

        $this->assertTrue($disciplina->professorResponsavelPor($professor));
        $this->assertTrue(
            DisciplinaOfertada::query()
                ->whereKey($disciplina->id)
                ->responsavelPor($professor)
                ->exists(),
        );
    }

    #[Test]
    public function email_normalizado_permanece_como_fallback_quando_falta_codpes_na_disciplina(): void
    {
        $professor = User::factory()->create([
            'codpes' => 23456,
            'email' => 'professor@ime.usp.br',
        ]);
        $disciplina = $this->criarDisciplina([
            'professor_email' => '  PROFESSOR@IME.USP.BR ',
            'professor_codpes' => null,
        ]);

        $this->assertTrue($disciplina->professorResponsavelPor($professor));
        $this->assertTrue(
            DisciplinaOfertada::query()
                ->whereKey($disciplina->id)
                ->responsavelPor($professor)
                ->exists(),
        );
    }

    #[Test]
    public function disciplina_sem_vinculo_nao_da_acesso_ao_professor(): void
    {
        $professor = User::factory()->create([
            'codpes' => 34567,
            'email' => 'professor@ime.usp.br',
        ]);
        $disciplina = $this->criarDisciplina([
            'professor_email' => null,
            'professor_codpes' => null,
        ]);

        $this->assertFalse($disciplina->professorResponsavelPor($professor));
        $this->assertFalse(
            DisciplinaOfertada::query()
                ->whereKey($disciplina->id)
                ->responsavelPor($professor)
                ->exists(),
        );
    }

    #[Test]
    public function codpes_divergente_prevalece_sobre_email_igual_e_nao_da_acesso(): void
    {
        $professor = User::factory()->create([
            'codpes' => 99999,
            'email' => 'professor@ime.usp.br',
        ]);
        $disciplina = $this->criarDisciplina([
            'professor_email' => 'PROFESSOR@IME.USP.BR',
            'professor_codpes' => 12345,
        ]);

        $this->assertFalse($disciplina->professorResponsavelPor($professor));
        $this->assertFalse(
            DisciplinaOfertada::query()
                ->whereKey($disciplina->id)
                ->responsavelPor($professor)
                ->exists(),
        );
    }

    #[Test]
    public function usuario_sem_codpes_usa_email_mesmo_quando_disciplina_possui_codpes(): void
    {
        $professor = User::factory()->create([
            'codpes' => null,
            'email' => 'professor@ime.usp.br',
        ]);
        $disciplina = $this->criarDisciplina([
            'professor_email' => '  Professor@ime.usp.br ',
            'professor_codpes' => 12345,
        ]);

        $this->assertTrue($disciplina->professorResponsavelPor($professor));
        $this->assertTrue(
            DisciplinaOfertada::query()
                ->whereKey($disciplina->id)
                ->responsavelPor($professor)
                ->exists(),
        );
    }

    #[Test]
    public function migration_preenche_origem_manual_e_codpes_de_cadastros_existentes(): void
    {
        $migrationPath = 'database/migrations/2026_12_06_000000_add_professor_atribuicao_to_disciplinas_ofertadas_table.php';
        $this->assertSame(0, Artisan::call('migrate:rollback', [
            '--path' => $migrationPath,
            '--force' => true,
        ]));

        User::factory()->create([
            'codpes' => 45678,
            'email' => ' DOCENTE@IME.USP.BR ',
        ]);

        $comResponsavel = DisciplinaOfertada::factory()->create([
            'professor_email' => ' docente@ime.usp.br ',
        ]);
        $semResponsavel = DisciplinaOfertada::factory()->create([
            'professor_email' => null,
        ]);

        $this->assertSame(0, Artisan::call('migrate', [
            '--path' => $migrationPath,
            '--force' => true,
        ]));

        $comResponsavel->refresh();
        $semResponsavel->refresh();

        $this->assertSame(OrigemAtribuicaoDocente::Manual, $comResponsavel->professor_atribuicao_origem);
        $this->assertSame(45678, $comResponsavel->professor_codpes);
        $this->assertNull($semResponsavel->professor_atribuicao_origem);
        $this->assertNull($semResponsavel->professor_codpes);
    }

    #[Test]
    public function store_manual_marca_a_origem_e_preenche_codpes_por_email_normalizado(): void
    {
        $periodo = Periodo::factory()->create();
        User::factory()->create([
            'codpes' => 45678,
            'email' => 'DOCENTE@IME.USP.BR',
        ]);

        $this->actingAs($this->secretario)
            ->post(route('disciplina-ofertada.store'), [
                'periodo_id' => $periodo->id,
                'departamento' => 'MAT',
                'codigo' => '1234',
                'nome' => 'Álgebra Linear',
                'professor_nome' => 'Docente',
                'professor_email' => 'docente@ime.usp.br',
            ])
            ->assertRedirect(route('disciplina-ofertada.index'));

        $disciplina = DisciplinaOfertada::query()->where('codigo', '1234')->firstOrFail();

        $this->assertSame(OrigemAtribuicaoDocente::Manual, $disciplina->professor_atribuicao_origem);
        $this->assertSame(45678, $disciplina->professor_codpes);
    }

    #[Test]
    public function update_manual_substitui_origem_replicado_e_atualiza_o_codpes(): void
    {
        $disciplina = $this->criarDisciplina([
            'professor_email' => 'antigo@ime.usp.br',
            'professor_codpes' => 11111,
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
        ]);
        User::factory()->create([
            'codpes' => 56789,
            'email' => 'NOVO.DOCENTE@IME.USP.BR',
        ]);

        $this->actingAs($this->secretario)
            ->put(route('disciplina-ofertada.update', $disciplina), [
                'periodo_id' => $disciplina->periodo_id,
                'departamento' => $disciplina->departamento,
                'codigo' => $disciplina->codigo,
                'nome' => $disciplina->nome,
                'professor_nome' => 'Novo Docente',
                'professor_email' => 'novo.docente@ime.usp.br',
            ])
            ->assertRedirect(route('disciplina-ofertada.index'));

        $disciplina->refresh();

        $this->assertSame(OrigemAtribuicaoDocente::Manual, $disciplina->professor_atribuicao_origem);
        $this->assertSame(56789, $disciplina->professor_codpes);
    }

    #[Test]
    public function update_manual_sem_responsavel_limpa_origem_e_codpes(): void
    {
        $disciplina = $this->criarDisciplina([
            'professor_nome' => 'Docente',
            'professor_email' => 'docente@ime.usp.br',
            'professor_codpes' => 67890,
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
        ]);

        $this->actingAs($this->secretario)
            ->put(route('disciplina-ofertada.update', $disciplina), [
                'periodo_id' => $disciplina->periodo_id,
                'departamento' => $disciplina->departamento,
                'codigo' => $disciplina->codigo,
                'nome' => $disciplina->nome,
                'professor_nome' => '',
                'professor_email' => '',
            ])
            ->assertRedirect(route('disciplina-ofertada.index'));

        $disciplina->refresh();

        $this->assertNull($disciplina->professor_email);
        $this->assertNull($disciplina->professor_codpes);
        $this->assertNull($disciplina->professor_atribuicao_origem);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function criarDisciplina(array $atributos = []): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create(array_merge([
            'professor_nome' => null,
            'professor_email' => null,
            'professor_codpes' => null,
            'professor_atribuicao_origem' => null,
        ], $atributos));
    }
}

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

class DisciplinaOfertadaSelecaoCandidatoTest extends TestCase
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
    public function secretaria_seleciona_um_candidato_multiplo(): void
    {
        $disciplina = $this->criarDisciplina([
            'ministrantes_replicado' => [
                $this->candidato(123, 'Docente Um', [
                    ['email' => 'DOCENTE@USP.BR', 'correspondencia' => true, 'usp' => true],
                ]),
                $this->candidato(456, 'Docente Dois'),
            ],
        ]);

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index'))
            ->assertSee('Selecionar');

        $this->actingAs($this->secretario)
            ->post(route('disciplina-ofertada.atribuir-docente', $disciplina), [
                'codpes' => 123,
            ])
            ->assertRedirect(route('disciplina-ofertada.index', ['periodo_id' => $this->periodo->id]))
            ->assertSessionHas('success', 'Professor Docente Um atribuído à disciplina MAT0101.')
            ->assertSessionHas('highlight_id', $disciplina->id);

        $disciplina->refresh();
        $this->assertSame(123, $disciplina->professor_codpes);
        $this->assertSame('Docente Um', $disciplina->professor_nome);
        $this->assertSame('docente@usp.br', $disciplina->professor_email);
        $this->assertSame(OrigemAtribuicaoDocente::Manual, $disciplina->professor_atribuicao_origem);

        $snapshot = $disciplina->ministrantes_replicado;
        $this->assertIsArray($snapshot);
        $this->assertCount(2, $snapshot);

        $this->actingAs($this->secretario)
            ->get(route('disciplina-ofertada.index'))
            ->assertSee('Manual')
            ->assertDontSee('Selecionar');
    }

    #[Test]
    public function selecao_sem_email_preserva_vinculo_por_codpes(): void
    {
        $disciplina = $this->criarDisciplina([
            'ministrantes_replicado' => [
                $this->candidato(123, 'Docente Sem Contato'),
                $this->candidato(456, 'Outro Docente'),
            ],
        ]);
        $this->actingAs($this->secretario)
            ->post(route('disciplina-ofertada.atribuir-docente', $disciplina), [
                'codpes' => 123,
            ])
            ->assertRedirect();

        $professor = User::factory()->create([
            'codpes' => 123,
            'email' => 'alias@ime.usp.br',
        ]);

        $disciplina->refresh();
        $this->assertSame(123, $disciplina->professor_codpes);
        $this->assertNull($disciplina->professor_email);
        $this->assertSame(OrigemAtribuicaoDocente::Manual, $disciplina->professor_atribuicao_origem);
        $this->assertTrue($disciplina->professorResponsavelPor($professor));
    }

    #[Test]
    public function nao_permite_selecionar_codpes_fora_do_snapshot(): void
    {
        $disciplina = $this->criarDisciplina([
            'ministrantes_replicado' => [
                $this->candidato(123, 'Docente Um'),
                $this->candidato(456, 'Docente Dois'),
            ],
        ]);

        $this->actingAs($this->secretario)
            ->post(route('disciplina-ofertada.atribuir-docente', $disciplina), [
                'codpes' => 999,
            ])
            ->assertStatus(422);

        $this->assertNull($disciplina->refresh()->professor_codpes);
    }

    #[Test]
    public function nao_permite_selecao_quando_nao_ha_multiplos_ministrantes(): void
    {
        $disciplina = $this->criarDisciplina([
            'ministrantes_replicado' => [
                $this->candidato(123, 'Docente Único'),
            ],
        ]);

        $this->actingAs($this->secretario)
            ->post(route('disciplina-ofertada.atribuir-docente', $disciplina), [
                'codpes' => 123,
            ])
            ->assertStatus(422);

        $this->assertNull($disciplina->refresh()->professor_codpes);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function criarDisciplina(array $atributos): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create(array_merge([
            'periodo_id' => $this->periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'professor_nome' => null,
            'professor_email' => null,
            'professor_codpes' => null,
            'professor_atribuicao_origem' => null,
            'ministrantes_replicado' => null,
        ], $atributos));
    }

    /**
     * @param  list<array{email: string, correspondencia: bool, usp: bool}>  $emails
     * @return array{codpes: int, nome: string, emails: list<array{email: string, correspondencia: bool, usp: bool}>}
     */
    private function candidato(int $codpes, string $nome, array $emails = []): array
    {
        return [
            'codpes' => $codpes,
            'nome' => $nome,
            'emails' => $emails,
        ];
    }
}

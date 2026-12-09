<?php

namespace Tests\Feature;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\ResumoAprovacaoInscricao;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InscricaoFiltrosAprovacaoTest extends TestCase
{
    use RefreshDatabase;

    private Periodo $periodo;

    private User $secretario;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        $this->periodo = Periodo::factory()->create();
        $this->secretario = User::factory()->create();
        $this->secretario->assignRole('Secretario');
    }

    #[Test]
    public function secretaria_pending_and_rejected_filters_are_null_safe(): void
    {
        $pendente = $this->criarInscricao('Candidato Pendente');
        $reprovada = $this->criarInscricao('Candidato Reprovado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
        ]);
        $aprovada = $this->criarInscricao('Candidato Aprovado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        $this->assertSame(ResumoAprovacaoInscricao::Pendente, $pendente->resumoAprovacaoSecretaria());
        $this->assertSame(ResumoAprovacaoInscricao::Reprovada, $reprovada->resumoAprovacaoSecretaria());
        $this->assertSame(ResumoAprovacaoInscricao::Aprovada, $aprovada->resumoAprovacaoSecretaria());

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['aprovacao' => 'secretaria_pendente']))
            ->assertOk()
            ->assertSee($pendente->nome_completo)
            ->assertDontSee($reprovada->nome_completo)
            ->assertDontSee($aprovada->nome_completo);

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['aprovacao' => 'secretaria_reprovada']))
            ->assertOk()
            ->assertSee($reprovada->nome_completo)
            ->assertDontSee($pendente->nome_completo)
            ->assertDontSee($aprovada->nome_completo);
    }

    #[Test]
    public function secretaria_pending_filter_distinguishes_mixed_rejections_from_any_approval(): void
    {
        $pendente = $this->criarInscricaoComOpcional('Candidato Parcialmente Avaliado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
        ]);
        $reprovada = $this->criarInscricaoComOpcional('Candidato Totalmente Reprovado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
            'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
        ]);
        $aprovada = $this->criarInscricaoComOpcional('Candidato Parcialmente Aprovado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
            'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        $this->assertSame(ResumoAprovacaoInscricao::Pendente, $pendente->resumoAprovacaoSecretaria());
        $this->assertSame(ResumoAprovacaoInscricao::Reprovada, $reprovada->resumoAprovacaoSecretaria());
        $this->assertSame(ResumoAprovacaoInscricao::Aprovada, $aprovada->resumoAprovacaoSecretaria());

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['aprovacao' => 'secretaria_pendente']))
            ->assertOk()
            ->assertSee($pendente->nome_completo)
            ->assertDontSee($reprovada->nome_completo)
            ->assertDontSee($aprovada->nome_completo);
    }

    #[Test]
    public function professor_filters_are_null_safe_and_ignore_stale_decisions_on_ineligible_slots(): void
    {
        $pendente = $this->criarInscricao('Professor Pendente', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);
        $reprovada = $this->criarInscricao('Professor Reprovado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Reprovado,
        ]);
        $aprovada = $this->criarInscricao('Professor Aprovado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
        ]);
        $inelegivel = $this->criarInscricao('Professor Inelegível', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
        ]);

        $this->assertSame(ResumoAprovacaoInscricao::Pendente, $pendente->resumoAprovacaoProfessor());
        $this->assertSame(ResumoAprovacaoInscricao::Reprovada, $reprovada->resumoAprovacaoProfessor());
        $this->assertSame(ResumoAprovacaoInscricao::Aprovada, $aprovada->resumoAprovacaoProfessor());
        $this->assertSame(ResumoAprovacaoInscricao::NaoAplicavel, $inelegivel->resumoAprovacaoProfessor());

        $filtros = [
            'professor_pendente' => $pendente,
            'professor_reprovada' => $reprovada,
            'professor_aprovada' => $aprovada,
        ];

        foreach ($filtros as $filtro => $esperada) {
            $response = $this->actingAs($this->secretario)
                ->get(route('inscricoes.index', ['aprovacao' => $filtro]))
                ->assertOk()
                ->assertSee($esperada->nome_completo)
                ->assertDontSee($inelegivel->nome_completo);

            foreach ($filtros as $outraInscricao) {
                if ($outraInscricao->isNot($esperada)) {
                    $response->assertDontSee($outraInscricao->nome_completo);
                }
            }
        }
    }

    #[Test]
    public function professor_pending_filter_includes_mix_of_rejected_and_pending_eligible_disciplines(): void
    {
        $pendente = $this->criarInscricaoComOpcional('Professor Parcialmente Avaliado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Reprovado,
        ]);
        $reprovada = $this->criarInscricaoComOpcional('Professor Totalmente Reprovado', [
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Reprovado,
            'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Reprovado,
        ]);

        $this->assertSame(ResumoAprovacaoInscricao::Pendente, $pendente->resumoAprovacaoProfessor());
        $this->assertSame(ResumoAprovacaoInscricao::Reprovada, $reprovada->resumoAprovacaoProfessor());

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['aprovacao' => 'professor_pendente']))
            ->assertOk()
            ->assertSee($pendente->nome_completo)
            ->assertDontSee($reprovada->nome_completo);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function criarInscricao(string $nome, array $attributes = []): Inscricao
    {
        $disciplina = DisciplinaOfertada::factory()->create(['periodo_id' => $this->periodo->id]);

        return Inscricao::factory()->concluida()->create(array_merge([
            'periodo_id' => $this->periodo->id,
            'nome_completo' => $nome,
            'disciplina_obrigatoria_id' => $disciplina->id,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function criarInscricaoComOpcional(string $nome, array $attributes): Inscricao
    {
        $inscricao = $this->criarInscricao($nome, $attributes);
        $opcional = DisciplinaOfertada::factory()->create(['periodo_id' => $this->periodo->id]);
        $inscricao->update(['disciplina_opcional_1_id' => $opcional->id]);

        return $inscricao->refresh();
    }
}

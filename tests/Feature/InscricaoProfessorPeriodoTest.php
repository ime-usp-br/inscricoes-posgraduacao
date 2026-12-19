<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InscricaoProfessorPeriodoTest extends TestCase
{
    use RefreshDatabase;

    private User $professor;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);

        $this->professor = User::factory()->create(['email' => 'professor@ime.usp.br']);
        $this->professor->assignRole('Professor');
    }

    #[Test]
    public function listagem_exibe_apenas_inscricoes_e_disciplinas_do_periodo_ativo(): void
    {
        $periodoAtivo = $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();
        $disciplinaAtiva = $this->criarDisciplina($periodoAtivo, 'Disciplina Atual', '0101');
        $disciplinaAntiga = $this->criarDisciplina($periodoAntigo, 'Disciplina Antiga', '0102');

        $this->criarInscricao($periodoAtivo, $disciplinaAtiva, 'Candidato Atual');
        $this->criarInscricao($periodoAntigo, $disciplinaAntiga, 'Candidato Antigo');

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.index'))
            ->assertOk()
            ->assertSee('Candidato Atual')
            ->assertDontSee('Candidato Antigo')
            ->assertSee('Disciplina Atual')
            ->assertDontSee('Disciplina Antiga')
            ->assertViewHas('semPeriodoAtivo', false);
    }

    #[Test]
    public function listagem_sem_periodo_ativo_exibe_orientacao_e_oculta_inscricoes_antigas(): void
    {
        $periodoAntigo = $this->criarPeriodoAntigo();
        $disciplinaAntiga = $this->criarDisciplina($periodoAntigo, 'Disciplina Antiga', '0102');
        $this->criarInscricao($periodoAntigo, $disciplinaAntiga, 'Candidato Antigo');

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.index'))
            ->assertOk()
            ->assertSeeText('Nenhum período de análise está ativo no momento.')
            ->assertSeeText('As inscrições ficam disponíveis para análise somente durante o período de análise dos professores. Se isso parecer um erro, entre em contato com a secretaria.')
            ->assertDontSee('Candidato Antigo')
            ->assertDontSee('Nenhuma inscrição disponível para avaliação do professor.')
            ->assertViewHas('semPeriodoAtivo', true)
            ->assertViewHas('inscricoes', fn ($inscricoes): bool => $inscricoes->total() === 0);
    }

    #[Test]
    public function professor_nao_abre_inscricao_antiga_mesmo_com_outro_periodo_ativo(): void
    {
        $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();
        $disciplinaAntiga = $this->criarDisciplina($periodoAntigo, 'Disciplina Antiga', '0102');
        $inscricao = $this->criarInscricao($periodoAntigo, $disciplinaAntiga, 'Candidato Antigo');

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', $inscricao))
            ->assertNotFound();
    }

    #[Test]
    public function professor_nao_abre_inscricao_quando_nao_ha_periodo_ativo(): void
    {
        $periodoAntigo = $this->criarPeriodoAntigo();
        $disciplinaAntiga = $this->criarDisciplina($periodoAntigo, 'Disciplina Antiga', '0102');
        $inscricao = $this->criarInscricao($periodoAntigo, $disciplinaAntiga, 'Candidato Antigo');

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.show', $inscricao))
            ->assertNotFound();
    }

    #[Test]
    public function professor_nao_baixa_documento_de_inscricao_antiga(): void
    {
        Storage::fake('local');

        $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();
        $disciplinaAntiga = $this->criarDisciplina($periodoAntigo, 'Disciplina Antiga', '0102');
        $inscricao = $this->criarInscricao($periodoAntigo, $disciplinaAntiga, 'Candidato Antigo');
        $path = 'inscricoes/'.$inscricao->id.'/historico_escolar.pdf';
        $inscricao->update(['dados_etapa_2' => ['pdf_historico_escolar' => $path]]);
        Storage::disk('local')->put($path, 'conteudo-historico');

        $this->actingAs($this->professor)
            ->get(route('professor.inscricoes.download', [$inscricao, 'pdf_historico_escolar']))
            ->assertNotFound();
    }

    #[Test]
    public function professor_nao_avalia_inscricao_antiga(): void
    {
        $this->criarPeriodoAtivo();
        $periodoAntigo = $this->criarPeriodoAntigo();
        $disciplinaAntiga = $this->criarDisciplina($periodoAntigo, 'Disciplina Antiga', '0102');
        $inscricao = $this->criarInscricao($periodoAntigo, $disciplinaAntiga, 'Candidato Antigo');

        $this->actingAs($this->professor)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertNotFound();

        $this->assertNull($inscricao->fresh()->aprovacao_obrigatoria_professor);
    }

    private function criarPeriodoAtivo(): Periodo
    {
        return Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
            'data_inicio_analise_secretaria' => now()->subWeek(),
            'data_inicio_analise_professor' => now()->subWeek(),
            'data_fim_analise_secretaria' => now()->addWeek(),
            'data_fim_analise_professor' => now()->addWeek(),
            'data_inicio_aceite' => now()->subWeek(),
            'data_fim_aceite' => now()->addWeek(),
        ]);
    }

    private function criarPeriodoAntigo(): Periodo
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

    private function criarDisciplina(Periodo $periodo, string $nome, string $codigo): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => $codigo,
            'nome' => $nome,
            'professor_email' => $this->professor->email,
        ]);
    }

    private function criarInscricao(
        Periodo $periodo,
        DisciplinaOfertada $disciplina,
        string $nome,
    ): Inscricao {
        return Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => $nome,
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa da disciplina.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);
    }
}

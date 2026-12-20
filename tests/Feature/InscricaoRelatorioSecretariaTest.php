<?php

namespace Tests\Feature;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InscricaoRelatorioSecretariaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    #[Test]
    public function secretaria_page_shows_gerar_relatorio_button(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $this->actingAs($secretario)
            ->get(route('secretaria'))
            ->assertOk()
            ->assertSee('Gerar relatório')
            ->assertSee(route('inscricoes.relatorio'), false);
    }

    #[Test]
    public function tela_de_inscricoes_exibe_formulario_de_relatorio_com_filtros(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $this->actingAs($secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSee('Relatório de inscrições')
            ->assertSee(route('inscricoes.relatorio'), false)
            ->assertSee('name="status"', false)
            ->assertSee('name="periodo_id"', false)
            ->assertSee('Exportar XLSX');
    }

    #[Test]
    public function guest_cannot_download_relatorio(): void
    {
        $this->get(route('inscricoes.relatorio'))->assertRedirect(route('login.local'));
    }

    #[Test]
    public function non_secretario_cannot_download_relatorio(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('inscricoes.relatorio'))
            ->assertForbidden();
    }

    #[Test]
    public function relatorio_includes_only_disciplines_approved_by_secretaria_and_professor(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $aprovada = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create([
                'nome_completo' => 'Candidato Aprovado Completo',
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
                'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Aprovado,
                'aprovacao_opcional_2_professor' => AprovacaoProfessorDisciplina::Reprovado,
            ]);

        Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create([
                'nome_completo' => 'Candidato So Secretaria',
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => null,
            ]);

        $aprovada->load(['disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2']);

        $response = $this->actingAs($secretario)
            ->get(route('inscricoes.relatorio'));

        $response->assertOk();
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $this->assertStringContainsString(
            '.xlsx',
            (string) $response->headers->get('content-disposition')
        );

        $tempPath = tempnam(sys_get_temp_dir(), 'relatorio_').'.xlsx';
        file_put_contents($tempPath, $response->streamedContent());

        try {
            $sheet = IOFactory::load($tempPath)->getActiveSheet();

            $this->assertSame('ID inscrição', $sheet->getCell('A1')->getValue());
            $this->assertSame('Nome completo', $sheet->getCell('C1')->getValue());
            $this->assertSame('Disciplina obrigatória aprovada (secretaria+professor)', $sheet->getCell('K1')->getValue());
            $this->assertSame('Opcional 1 aprovada (secretaria+professor)', $sheet->getCell('L1')->getValue());
            $this->assertSame('Opcional 2 aprovada (secretaria+professor)', $sheet->getCell('M1')->getValue());

            $this->assertSame('Candidato Aprovado Completo', $sheet->getCell('C2')->getValue());
            $this->assertSame(
                $aprovada->disciplinaObrigatoria->codigo_completo.' '.$aprovada->disciplinaObrigatoria->nome,
                $sheet->getCell('K2')->getValue()
            );
            $this->assertSame(
                $aprovada->disciplinaOpcional1->codigo_completo.' '.$aprovada->disciplinaOpcional1->nome,
                $sheet->getCell('L2')->getValue()
            );
            $this->assertSame('', (string) $sheet->getCell('M2')->getValue());
            $this->assertNull($sheet->getCell('A3')->getValue());
        } finally {
            @unlink($tempPath);
        }
    }

    #[Test]
    public function relatorio_filtra_por_periodo(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodoA = Periodo::factory()->create(['ano' => 2026, 'semestre' => 1]);
        $periodoB = Periodo::factory()->create(['ano' => 2026, 'semestre' => 2]);

        $this->criarInscricaoAprovada($periodoA, 'Candidato Período A');
        $this->criarInscricaoAprovada($periodoB, 'Candidato Período B');

        $response = $this->actingAs($secretario)
            ->get(route('inscricoes.relatorio', ['periodo_id' => $periodoA->id]));

        $response->assertOk();

        $tempPath = tempnam(sys_get_temp_dir(), 'relatorio_periodo_').'.xlsx';
        file_put_contents($tempPath, $response->streamedContent());

        try {
            $sheet = IOFactory::load($tempPath)->getActiveSheet();
            $this->assertSame('Candidato Período A', $sheet->getCell('C2')->getValue());
            $this->assertNull($sheet->getCell('C3')->getValue());
        } finally {
            @unlink($tempPath);
        }
    }

    #[Test]
    public function relatorio_filtra_por_status_e_inclui_coluna_de_status(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->create();

        $this->criarInscricaoAprovada($periodo, 'Candidato Aprovado');

        Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'nome_completo' => 'Candidato Reprovado Secretaria',
                'status' => InscricaoStatus::ReprovadoSecretaria,
                'justificativa_reprovacao_secretaria' => 'Pagamento não identificado.',
            ]);

        $response = $this->actingAs($secretario)
            ->get(route('inscricoes.relatorio', [
                'periodo_id' => $periodo->id,
                'status' => 'reprovado_secretaria',
            ]));

        $response->assertOk();

        $tempPath = tempnam(sys_get_temp_dir(), 'relatorio_status_').'.xlsx';
        file_put_contents($tempPath, $response->streamedContent());

        try {
            $sheet = IOFactory::load($tempPath)->getActiveSheet();

            $this->assertSame('Inscrições', $sheet->getTitle());
            $this->assertSame('ID inscrição', $sheet->getCell('A1')->getValue());
            $this->assertSame('Candidato Reprovado Secretaria', $sheet->getCell('C2')->getValue());
            $this->assertSame(
                'Reprovado pela Secretaria',
                $sheet->getCell($sheet->getHighestColumn().'2')->getValue()
            );
            $this->assertNull($sheet->getCell('C3')->getValue());
        } finally {
            @unlink($tempPath);
        }
    }

    private function criarInscricaoAprovada(Periodo $periodo, string $nome): Inscricao
    {
        return Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'periodo_id' => $periodo->id,
                'nome_completo' => $nome,
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
            ]);
    }
}

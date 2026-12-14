<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\SolicitacaoIsencao;
use App\Models\SolicitacaoIsencaoDocumento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Documentos PDF podem ser visualizados embutidos (inline) nos detalhes da
 * inscrição, sem forçar download, mantendo as mesmas autorizações.
 */
class InscricaoPdfVisualizacaoTest extends TestCase
{
    use RefreshDatabase;

    private const CONTEUDO_PDF = '%PDF-1.4 fake';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    #[Test]
    public function secretaria_visualiza_pdf_do_candidato_inline(): void
    {
        $inscricao = $this->criarInscricaoComPdf('pdf_historico_escolar');

        $response = $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.arquivo.visualizar', [$inscricao, 'pdf_historico_escolar']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function download_continua_sendo_anexo(): void
    {
        $inscricao = $this->criarInscricaoComPdf('pdf_historico_escolar');

        $response = $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.download', [$inscricao, 'pdf_historico_escolar']));

        $response->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function detalhe_da_secretaria_expoe_botao_visualizar_e_visualizador(): void
    {
        $inscricao = $this->criarInscricaoComPdf('pdf_historico_escolar');

        $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee(route('inscricoes.arquivo.visualizar', [$inscricao, 'pdf_historico_escolar']), false)
            ->assertSee('abrir-visualizador-pdf', false)
            ->assertSee('Visualizar');
    }

    #[Test]
    public function secretaria_visualiza_documento_da_isencao_inline(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas()->create();
        $documento = $this->criarDocumentoIsencao($inscricao);

        $secretario = $this->criarSecretario();

        $response = $this->actingAs($secretario)
            ->get(route('inscricoes.isencao.documento.visualizar', [$inscricao, $documento]));

        $response->assertOk();
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));

        $download = $this->actingAs($secretario)
            ->get(route('inscricoes.isencao.documento', [$inscricao, $documento]));

        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
    }

    #[Test]
    public function detalhe_da_secretaria_expoe_documentos_da_isencao_visualizaveis(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas()->create();
        $documento = $this->criarDocumentoIsencao($inscricao);

        $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee(route('inscricoes.isencao.documento.visualizar', [$inscricao, $documento]), false)
            ->assertSee(route('inscricoes.isencao.documento', [$inscricao, $documento]), false)
            ->assertSee($documento->nome_original);
    }

    #[Test]
    public function documento_da_isencao_de_outra_inscricao_nao_e_acessivel(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas()->create();
        $outra = Inscricao::factory()->concluida()->comTresDisciplinas()->create();
        $documento = $this->criarDocumentoIsencao($inscricao);

        $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.isencao.documento.visualizar', [$outra, $documento]))
            ->assertNotFound();

        $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.isencao.documento', [$outra, $documento]))
            ->assertNotFound();
    }

    #[Test]
    public function caminho_fora_do_diretorio_da_inscricao_e_bloqueado(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas()->create();
        $path = 'inscricoes/999999/arquivo.pdf';

        Storage::disk('local')->put($path, self::CONTEUDO_PDF);
        $inscricao->update(['dados_etapa_2' => ['pdf_historico_escolar' => $path]]);

        $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.arquivo.visualizar', [$inscricao, 'pdf_historico_escolar']))
            ->assertForbidden();
    }

    #[Test]
    public function campo_inexistente_retorna_404(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas()->create();

        $this->actingAs($this->criarSecretario())
            ->get(route('inscricoes.arquivo.visualizar', [$inscricao, 'pdf_inexistente']))
            ->assertNotFound();
    }

    #[Test]
    public function professor_visualiza_pdf_da_disciplina_que_avalia(): void
    {
        [$professor, $inscricao] = $this->criarCenarioProfessor();
        $this->anexarPdf($inscricao, 'pdf_historico_escolar');

        $response = $this->actingAs($professor)
            ->get(route('professor.inscricoes.arquivo.visualizar', [$inscricao, 'pdf_historico_escolar']));

        $response->assertOk();
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function detalhe_do_professor_usa_rota_de_visualizacao_do_professor(): void
    {
        [$professor, $inscricao] = $this->criarCenarioProfessor();
        $this->anexarPdf($inscricao, 'pdf_historico_escolar');

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee(route('professor.inscricoes.arquivo.visualizar', [$inscricao, 'pdf_historico_escolar']), false)
            ->assertDontSee(route('inscricoes.arquivo.visualizar', [$inscricao, 'pdf_historico_escolar']), false);
    }

    #[Test]
    public function professor_nao_visualiza_documentos_de_identidade(): void
    {
        [$professor, $inscricao] = $this->criarCenarioProfessor();
        $this->anexarPdf($inscricao, 'pdf_cpf');

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.arquivo.visualizar', [$inscricao, 'pdf_cpf']))
            ->assertForbidden();
    }

    #[Test]
    public function professor_nao_visualiza_pdf_de_inscricao_sem_vinculo(): void
    {
        [$professor] = $this->criarCenarioProfessor();
        $outra = $this->criarInscricaoComPdf('pdf_historico_escolar');

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.arquivo.visualizar', [$outra, 'pdf_historico_escolar']))
            ->assertNotFound();
    }

    private function criarSecretario(): User
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        return $secretario;
    }

    private function criarInscricaoComPdf(string $campo): Inscricao
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas()->create();
        $this->anexarPdf($inscricao, $campo);

        return $inscricao;
    }

    private function anexarPdf(Inscricao $inscricao, string $campo): string
    {
        $path = 'inscricoes/'.$inscricao->id.'/'.str_replace('pdf_', '', $campo).'.pdf';

        Storage::disk('local')->put($path, self::CONTEUDO_PDF);
        $inscricao->update(['dados_etapa_2' => [$campo => $path]]);

        return $path;
    }

    private function criarDocumentoIsencao(Inscricao $inscricao): SolicitacaoIsencaoDocumento
    {
        $solicitacao = SolicitacaoIsencao::factory()
            ->comDocumentos(1)
            ->create(['inscricao_id' => $inscricao->id]);

        $documento = $solicitacao->documentos()->firstOrFail();
        Storage::disk('local')->put($documento->path, self::CONTEUDO_PDF);

        return $documento;
    }

    /**
     * @return array{0: User, 1: Inscricao}
     */
    private function criarCenarioProfessor(): array
    {
        $periodo = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
        ]);

        $professor = User::factory()->create();
        $professor->assignRole('Professor');

        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'professor_email' => $professor->email,
        ]);

        $inscricao = Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        return [$professor, $inscricao];
    }
}

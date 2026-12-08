<?php

namespace Tests\Feature;

use App\Enums\OrigemAtribuicaoDocente;
use App\Exceptions\ReplicadoServiceException;
use App\Models\DisciplinaOfertada;
use App\Models\Periodo;
use App\Models\User;
use App\Services\ReplicadoDisciplinaOfertadaService;
use App\Services\ReplicadoDocenteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\Expectation;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AtribuicaoDocentesImportacaoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function importacao_atribui_codpes_unico_e_preserva_snapshot(): void
    {
        $periodo = Periodo::factory()->create();
        $service = $this->criarServico([
            $this->oferecimento('MAT0101', 1, 1),
            $this->oferecimento('MAT0101', 2, 1),
        ], [
            'MAT0101' => [
                $this->candidato(123, 'Docente Único', [
                    ['email' => 'DOCENTE@USP.BR', 'correspondencia' => false, 'usp' => true],
                ]),
            ],
        ]);

        $this->assertSame(1, $service->importarParaPeriodo($periodo, '2026-02-01'));

        $disciplina = DisciplinaOfertada::query()->firstOrFail();
        $this->assertSame(123, $disciplina->professor_codpes);
        $this->assertSame('Docente Único', $disciplina->professor_nome);
        $this->assertSame('docente@usp.br', $disciplina->professor_email);
        $this->assertSame(OrigemAtribuicaoDocente::Replicado, $disciplina->professor_atribuicao_origem);
        $snapshot = $disciplina->ministrantes_replicado;
        $this->assertIsArray($snapshot);
        $this->assertCount(1, $snapshot);
        $this->assertNotNull($disciplina->docentes_sincronizados_em);
        $this->assertSame(1, $service->resumoUltimaImportacao()['atribuidas']);
    }

    #[Test]
    public function importacao_nao_atribui_quando_ha_multiplos_codpes(): void
    {
        $periodo = Periodo::factory()->create();
        $service = $this->criarServico([
            $this->oferecimento(),
        ], [
            'MAT0101' => [
                $this->candidato(123, 'Docente Um'),
                $this->candidato(456, 'Docente Dois'),
            ],
        ]);

        $service->importarParaPeriodo($periodo, '2026-02-01');

        $disciplina = DisciplinaOfertada::query()->firstOrFail();
        $this->assertNull($disciplina->professor_codpes);
        $this->assertNull($disciplina->professor_email);
        $this->assertNull($disciplina->professor_atribuicao_origem);
        $snapshot = $disciplina->ministrantes_replicado;
        $this->assertIsArray($snapshot);
        $this->assertCount(2, $snapshot);
        $this->assertSame(1, $service->resumoUltimaImportacao()['multiplos_ministrantes']);
    }

    #[Test]
    public function importacao_registra_disciplina_sem_ministrantes(): void
    {
        $periodo = Periodo::factory()->create();
        $service = $this->criarServico([$this->oferecimento()], []);

        $service->importarParaPeriodo($periodo, '2026-02-01');

        $disciplina = DisciplinaOfertada::query()->firstOrFail();
        $this->assertNull($disciplina->professor_codpes);
        $this->assertSame([], $disciplina->ministrantes_replicado);
        $this->assertSame(1, $service->resumoUltimaImportacao()['sem_ministrantes']);
    }

    #[Test]
    public function importacao_atribui_por_codpes_mesmo_sem_definir_email(): void
    {
        $periodo = Periodo::factory()->create();
        $service = $this->criarServico([$this->oferecimento()], [
            'MAT0101' => [
                $this->candidato(123, 'Docente', [
                    ['email' => 'docente@ime.usp.br', 'correspondencia' => true, 'usp' => true],
                    ['email' => 'docente@usp.br', 'correspondencia' => true, 'usp' => true],
                ]),
            ],
        ]);

        $service->importarParaPeriodo($periodo, '2026-02-01');

        $disciplina = DisciplinaOfertada::query()->firstOrFail();
        $this->assertSame(123, $disciplina->professor_codpes);
        $this->assertNull($disciplina->professor_email);
        $this->assertSame(1, $service->resumoUltimaImportacao()['sem_email']);
    }

    #[Test]
    public function email_do_usuario_com_mesmo_codpes_tem_prioridade(): void
    {
        $periodo = Periodo::factory()->create();
        User::factory()->create([
            'codpes' => 123,
            'email' => 'alias.login@ime.usp.br',
        ]);
        $service = $this->criarServico([$this->oferecimento()], [
            'MAT0101' => [
                $this->candidato(123, 'Docente', [
                    ['email' => 'correspondencia@usp.br', 'correspondencia' => true, 'usp' => true],
                ]),
            ],
        ]);

        $service->importarParaPeriodo($periodo, '2026-02-01');

        $this->assertSame(
            'alias.login@ime.usp.br',
            DisciplinaOfertada::query()->firstOrFail()->professor_email,
        );
    }

    #[Test]
    public function reimportacao_preserva_atribuicao_manual(): void
    {
        $periodo = Periodo::factory()->create();
        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'professor_codpes' => 999,
            'professor_nome' => 'Escolha Manual',
            'professor_email' => 'manual@ime.usp.br',
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Manual,
        ]);
        $service = $this->criarServico([$this->oferecimento()], [
            'MAT0101' => [$this->candidato(123, 'Docente do Replicado')],
        ]);

        $service->importarParaPeriodo($periodo, '2026-02-01');

        $disciplina->refresh();
        $this->assertSame(999, $disciplina->professor_codpes);
        $this->assertSame('Escolha Manual', $disciplina->professor_nome);
        $this->assertSame('manual@ime.usp.br', $disciplina->professor_email);
        $this->assertSame(OrigemAtribuicaoDocente::Manual, $disciplina->professor_atribuicao_origem);
        /** @var list<array{codpes: int}> $snapshot */
        $snapshot = $disciplina->ministrantes_replicado;
        $this->assertSame(123, $snapshot[0]['codpes']);
        $this->assertSame(1, $service->resumoUltimaImportacao()['manuais_preservadas']);
    }

    #[Test]
    public function reimportacao_limpa_atribuicao_replicado_que_ficou_ambigua(): void
    {
        $periodo = Periodo::factory()->create();
        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'professor_codpes' => 999,
            'professor_nome' => 'Antigo Automático',
            'professor_email' => 'antigo@usp.br',
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
        ]);
        $service = $this->criarServico([$this->oferecimento()], [
            'MAT0101' => [
                $this->candidato(123, 'Docente Um'),
                $this->candidato(456, 'Docente Dois'),
            ],
        ]);

        $service->importarParaPeriodo($periodo, '2026-02-01');

        $disciplina->refresh();
        $this->assertNull($disciplina->professor_codpes);
        $this->assertNull($disciplina->professor_nome);
        $this->assertNull($disciplina->professor_email);
        $this->assertNull($disciplina->professor_atribuicao_origem);
        $snapshot = $disciplina->ministrantes_replicado;
        $this->assertIsArray($snapshot);
        $this->assertCount(2, $snapshot);
    }

    #[Test]
    public function falha_na_sincronizacao_importa_disciplinas_sem_alterar_docentes(): void
    {
        $periodo = Periodo::factory()->create();
        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Nome Antigo',
            'professor_codpes' => 999,
            'professor_nome' => 'Docente Atual',
            'professor_email' => 'atual@usp.br',
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Replicado,
        ]);

        /** @var ReplicadoDocenteService&MockInterface $docentes */
        $docentes = Mockery::mock(ReplicadoDocenteService::class)->makePartial();
        /** @var Expectation $expectation */
        $expectation = $docentes->shouldReceive('listarMinistrantesParaPeriodo');
        $expectation->andThrow(new ReplicadoServiceException('Replicado indisponível'));
        $service = new ReplicadoDisciplinaOfertadaService(
            fn (): array => [$this->oferecimento()],
            $docentes,
        );

        $this->assertSame(1, $service->importarParaPeriodo($periodo, '2026-02-01'));

        $disciplina->refresh();
        $this->assertSame('Oferecimento mais recente', $disciplina->nome);
        $this->assertSame(999, $disciplina->professor_codpes);
        $this->assertSame('Docente Atual', $disciplina->professor_nome);
        $this->assertTrue($service->resumoUltimaImportacao()['sincronizacao_falhou']);
    }

    /**
     * @param  list<array<string, mixed>>  $oferecimentos
     * @param  array<string, list<array<string, mixed>>>  $ministrantes
     */
    private function criarServico(array $oferecimentos, array $ministrantes): ReplicadoDisciplinaOfertadaService
    {
        /** @var ReplicadoDocenteService&MockInterface $docentes */
        $docentes = Mockery::mock(ReplicadoDocenteService::class)->makePartial();
        /** @var Expectation $expectation */
        $expectation = $docentes->shouldReceive('listarMinistrantesParaPeriodo');
        $expectation->andReturn($ministrantes);

        return new ReplicadoDisciplinaOfertadaService(
            static fn (): array => $oferecimentos,
            $docentes,
        );
    }

    /**
     * @return array{sgldis: string, numseqdis: int, numofe: int, nomdis: string}
     */
    private function oferecimento(string $sgldis = 'MAT0101', int $numseqdis = 1, int $numofe = 1): array
    {
        return [
            'sgldis' => $sgldis,
            'numseqdis' => $numseqdis,
            'numofe' => $numofe,
            'nomdis' => 'Oferecimento mais recente',
        ];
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

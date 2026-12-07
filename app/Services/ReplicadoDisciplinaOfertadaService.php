<?php

namespace App\Services;

use App\Enums\OrigemAtribuicaoDocente;
use App\Exceptions\ReplicadoServiceException;
use App\Models\DisciplinaOfertada;
use App\Models\Periodo;
use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Stringable;
use Throwable;
use Uspdev\Replicado\DB as ReplicadoDB;

/**
 * @phpstan-type DisciplinaPublica array{sgldis: string, departamento: string, codigo: string, nome: string}
 * @phpstan-type OferecimentoReplicado array{disciplina: DisciplinaPublica, numseqdis: int, numofe: int}
 *
 * @phpstan-import-type CandidatoMinistrante from ReplicadoDocenteService
 *
 * @phpstan-type ResumoImportacao array{atribuidas: int, multiplos_ministrantes: int, sem_ministrantes: int, sem_email: int, manuais_preservadas: int, sincronizacao_falhou: bool}
 */
class ReplicadoDisciplinaOfertadaService
{
    /** @var list<string> */
    public const DEPARTAMENTOS_REPLICADO = ['MAT', 'MAC', 'MAP', 'MAE', 'MPM'];

    /** @var Closure(string): mixed */
    private readonly Closure $fetchAll;

    private readonly ReplicadoDocenteService $docentes;

    /** @var ResumoImportacao */
    private array $resumoUltimaImportacao = [
        'atribuidas' => 0,
        'multiplos_ministrantes' => 0,
        'sem_ministrantes' => 0,
        'sem_email' => 0,
        'manuais_preservadas' => 0,
        'sincronizacao_falhou' => false,
    ];

    /**
     * @param  (Closure(string): mixed)|null  $fetchAll
     */
    public function __construct(?Closure $fetchAll = null, ?ReplicadoDocenteService $docentes = null)
    {
        $this->fetchAll = $fetchAll ?? static fn (string $sql): mixed => ReplicadoDB::fetchAll($sql);
        $this->docentes = $docentes ?? new ReplicadoDocenteService;
    }

    /**
     * @return list<DisciplinaPublica>
     */
    public function listarParaPeriodo(string $dataInicioInscricao): array
    {
        $linhas = $this->buscarNoReplicado($dataInicioInscricao);

        /** @var array<string, OferecimentoReplicado> $oferecimentos */
        $oferecimentos = [];

        foreach ($linhas as $linha) {
            $oferecimento = $this->parseLinhaReplicado($linha);
            if ($oferecimento === null) {
                continue;
            }

            $sgldis = $oferecimento['disciplina']['sgldis'];
            $oferecimentoAtual = $oferecimentos[$sgldis] ?? null;

            if ($this->deveSubstituirOferecimento($oferecimento, $oferecimentoAtual)) {
                $oferecimentos[$sgldis] = $oferecimento;
            }
        }

        $resultado = array_map(
            static fn (array $oferecimento): array => $oferecimento['disciplina'],
            array_values($oferecimentos),
        );
        usort($resultado, fn (array $a, array $b): int => strcmp($a['sgldis'], $b['sgldis']));

        return $resultado;
    }

    public function importarParaPeriodo(Periodo $periodo, string $dataInicioInscricao): int
    {
        $this->resumoUltimaImportacao = $this->resumoImportacaoVazio();
        $disciplinas = $this->listarParaPeriodo($dataInicioInscricao);
        $sincronizacaoConcluida = true;

        try {
            $ministrantesPorDisciplina = $this->docentes->listarMinistrantesParaPeriodo($dataInicioInscricao);
        } catch (ReplicadoServiceException $exception) {
            $ministrantesPorDisciplina = [];
            $sincronizacaoConcluida = false;
            $this->resumoUltimaImportacao['sincronizacao_falhou'] = true;

            Log::warning('Disciplinas importadas sem sincronizar os ministrantes.', [
                'periodo_id' => $periodo->id,
                'message' => $exception->getMessage(),
            ]);
        }

        $importadas = 0;

        foreach ($disciplinas as $disciplina) {
            $registro = DisciplinaOfertada::query()->firstOrNew([
                'periodo_id' => $periodo->id,
                'departamento' => $disciplina['departamento'],
                'codigo' => $disciplina['codigo'],
            ]);
            $registro->nome = $disciplina['nome'];

            if ($sincronizacaoConcluida) {
                $candidatos = $ministrantesPorDisciplina[$disciplina['sgldis']] ?? [];
                $registro->ministrantes_replicado = $candidatos;
                $registro->docentes_sincronizados_em = now();

                if ($this->temAtribuicaoManual($registro)) {
                    $registro->professor_atribuicao_origem = OrigemAtribuicaoDocente::Manual;
                    $this->resumoUltimaImportacao['manuais_preservadas']++;
                } elseif (count($candidatos) === 1) {
                    $candidato = $candidatos[0];
                    $email = $this->resolverEmailDocente($candidato);

                    $registro->professor_codpes = $candidato['codpes'];
                    $registro->professor_nome = $candidato['nome'];
                    $registro->professor_email = $email;
                    $registro->professor_atribuicao_origem = OrigemAtribuicaoDocente::Replicado;

                    $this->resumoUltimaImportacao['atribuidas']++;

                    if ($email === null) {
                        $this->resumoUltimaImportacao['sem_email']++;
                    }
                } else {
                    $this->limparAtribuicaoReplicado($registro);

                    if ($candidatos === []) {
                        $this->resumoUltimaImportacao['sem_ministrantes']++;
                    } else {
                        $this->resumoUltimaImportacao['multiplos_ministrantes']++;
                    }
                }
            }

            $registro->save();
            $importadas++;
        }

        return $importadas;
    }

    /**
     * @return ResumoImportacao
     */
    public function resumoUltimaImportacao(): array
    {
        return $this->resumoUltimaImportacao;
    }

    /**
     * Interpreta sgldis no formato "MAT1111" (3 letras + dígitos).
     *
     * @return array{sgldis: string, departamento: string, codigo: string}|null
     */
    public function parseSgldis(string $sgldis): ?array
    {
        $sgldis = strtoupper(trim($sgldis));

        if (! preg_match('/^([A-Z]{3})(\d{1,4})$/', $sgldis, $matches)) {
            return null;
        }

        $departamento = $matches[1];
        if (! in_array($departamento, self::DEPARTAMENTOS_REPLICADO, true)) {
            return null;
        }

        return [
            'sgldis' => $sgldis,
            'departamento' => $departamento,
            'codigo' => str_pad($matches[2], 4, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * Formata a data para o literal exigido pelo Replicado/Sybase: 'YYYY-MM-DD'.
     */
    public function formatarDataParaReplicado(string $dataInicioInscricao): string
    {
        $data = Carbon::parse($dataInicioInscricao)->format('Y-m-d');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            throw new InvalidArgumentException('Data inválida para consulta ao Replicado.');
        }

        return $data;
    }

    /**
     * @return list<array{sgldis: mixed, numseqdis: mixed, numofe: mixed, nomdis: mixed}>
     */
    private function buscarNoReplicado(string $dataInicioInscricao): array
    {
        $dataSql = $this->formatarDataParaReplicado($dataInicioInscricao);

        // Literal entre aspas: o uspdev/replicado faz bind por :chave e não substitui "?" corretamente.
        $sql = "
            SELECT DISTINCT o.sgldis, o.numseqdis, o.numofe, d.nomdis
            FROM OFERECIMENTO o
            INNER JOIN DISCIPLINA d
                ON d.sgldis = o.sgldis
                AND d.numseqdis = o.numseqdis
            WHERE o.dtainiofe > '{$dataSql}'
              AND (
                o.sgldis LIKE 'MAC%'
                OR o.sgldis LIKE 'MAT%'
                OR o.sgldis LIKE 'MAE%'
                OR o.sgldis LIKE 'MAP%'
                OR o.sgldis LIKE 'MPM%'
              )
            ORDER BY o.sgldis, o.numseqdis DESC, o.numofe DESC, d.nomdis
        ";

        try {
            $resultado = ($this->fetchAll)($sql);
        } catch (Throwable $exception) {
            Log::error('Erro ao consultar disciplinas no Replicado.', [
                'data_inicio' => $dataInicioInscricao,
                'data_sql' => $dataSql,
                'exception' => $exception,
            ]);

            throw new ReplicadoServiceException(
                'Não foi possível consultar as disciplinas no Replicado.',
                0,
                $exception
            );
        }

        if (! is_array($resultado)) {
            Log::warning('Resultado inválido ao consultar disciplinas no Replicado.');

            return [];
        }

        $linhas = [];
        foreach ($resultado as $linha) {
            if (! is_array($linha)) {
                Log::warning('Linha inválida ignorada na consulta de disciplinas do Replicado.');

                continue;
            }

            $linhas[] = [
                'sgldis' => $linha['sgldis'] ?? null,
                'numseqdis' => $linha['numseqdis'] ?? null,
                'numofe' => $linha['numofe'] ?? null,
                'nomdis' => $linha['nomdis'] ?? null,
            ];
        }

        return $linhas;
    }

    /**
     * @param  array<string, mixed>  $linha
     * @return OferecimentoReplicado|null
     */
    private function parseLinhaReplicado(array $linha): ?array
    {
        $sgldis = $this->normalizarCampoReplicado($linha['sgldis'] ?? null);
        $parsed = $this->parseSgldis($sgldis);

        if ($parsed === null) {
            Log::warning('Sigla de disciplina ignorada no Replicado.', ['sgldis' => $sgldis]);

            return null;
        }

        $numseqdis = $this->normalizarInteiroPositivo($linha['numseqdis'] ?? null);
        $numofe = $this->normalizarInteiroPositivo($linha['numofe'] ?? null);

        if ($numseqdis === null || $numofe === null) {
            Log::warning('Oferecimento inválido de disciplina ignorado no Replicado.', [
                'sgldis' => $parsed['sgldis'],
                'numseqdis' => $linha['numseqdis'] ?? null,
                'numofe' => $linha['numofe'] ?? null,
            ]);

            return null;
        }

        $nome = trim($this->normalizarCampoReplicado($linha['nomdis'] ?? null));
        if ($nome === '') {
            $nome = $parsed['sgldis'];
        }

        return [
            'disciplina' => [
                'sgldis' => $parsed['sgldis'],
                'departamento' => $parsed['departamento'],
                'codigo' => $parsed['codigo'],
                'nome' => $nome,
            ],
            'numseqdis' => $numseqdis,
            'numofe' => $numofe,
        ];
    }

    /**
     * @param  OferecimentoReplicado  $novo
     * @param  OferecimentoReplicado|null  $atual
     */
    private function deveSubstituirOferecimento(array $novo, ?array $atual): bool
    {
        if ($atual === null) {
            return true;
        }

        if ($novo['numseqdis'] !== $atual['numseqdis']) {
            return $novo['numseqdis'] > $atual['numseqdis'];
        }

        if ($novo['numofe'] !== $atual['numofe']) {
            return $novo['numofe'] > $atual['numofe'];
        }

        return strcmp($novo['disciplina']['nome'], $atual['disciplina']['nome']) < 0;
    }

    private function temAtribuicaoManual(DisciplinaOfertada $registro): bool
    {
        if ($registro->professor_atribuicao_origem === OrigemAtribuicaoDocente::Manual) {
            return true;
        }

        if ($registro->professor_atribuicao_origem === OrigemAtribuicaoDocente::Replicado) {
            return false;
        }

        return $registro->professor_codpes !== null
            || DisciplinaOfertada::normalizarEmail($registro->professor_email) !== null;
    }

    private function limparAtribuicaoReplicado(DisciplinaOfertada $registro): void
    {
        if ($this->temAtribuicaoManual($registro)) {
            return;
        }

        $registro->professor_codpes = null;
        $registro->professor_nome = null;
        $registro->professor_email = null;
        $registro->professor_atribuicao_origem = null;
    }

    /**
     * @param  CandidatoMinistrante  $candidato
     */
    private function resolverEmailDocente(array $candidato): ?string
    {
        $usuario = User::query()
            ->where('codpes', $candidato['codpes'])
            ->orderBy('id')
            ->first();
        $emailUsuario = DisciplinaOfertada::normalizarEmail($usuario?->email);

        if ($emailUsuario !== null && filter_var($emailUsuario, FILTER_VALIDATE_EMAIL) !== false) {
            return $emailUsuario;
        }

        $emails = $this->normalizarEmailsDocente($candidato);
        $correspondencia = array_values(array_filter(
            $emails,
            static fn (array $item): bool => $item['correspondencia'],
        ));

        if (count($correspondencia) === 1) {
            return $correspondencia[0]['email'];
        }

        $institucionais = array_values(array_filter(
            $emails,
            static fn (array $item): bool => $item['usp'],
        ));

        if (count($institucionais) === 1) {
            return $institucionais[0]['email'];
        }

        return count($emails) === 1 ? $emails[0]['email'] : null;
    }

    /**
     * @param  CandidatoMinistrante  $candidato
     * @return list<array{email: string, correspondencia: bool, usp: bool}>
     */
    private function normalizarEmailsDocente(array $candidato): array
    {
        $porEmail = [];

        foreach ($candidato['emails'] as $item) {
            $email = DisciplinaOfertada::normalizarEmail($item['email']);

            if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $atual = $porEmail[$email] ?? [
                'email' => $email,
                'correspondencia' => false,
                'usp' => false,
            ];

            $porEmail[$email] = [
                'email' => $email,
                'correspondencia' => $atual['correspondencia'] || $item['correspondencia'],
                'usp' => $atual['usp'] || $item['usp'] || $this->emailInstitucional($email),
            ];
        }

        return array_values($porEmail);
    }

    private function emailInstitucional(string $email): bool
    {
        $posicaoArroba = strrpos($email, '@');

        if ($posicaoArroba === false) {
            return false;
        }

        $dominio = substr($email, $posicaoArroba + 1);

        return $dominio === 'usp.br' || str_ends_with($dominio, '.usp.br');
    }

    /**
     * @return ResumoImportacao
     */
    private function resumoImportacaoVazio(): array
    {
        return [
            'atribuidas' => 0,
            'multiplos_ministrantes' => 0,
            'sem_ministrantes' => 0,
            'sem_email' => 0,
            'manuais_preservadas' => 0,
            'sincronizacao_falhou' => false,
        ];
    }

    private function normalizarInteiroPositivo(mixed $valor): ?int
    {
        if (is_int($valor)) {
            return $valor > 0 ? $valor : null;
        }

        if (! is_string($valor)) {
            return null;
        }

        $numero = filter_var(trim($valor), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return is_int($numero) ? $numero : null;
    }

    private function normalizarCampoReplicado(mixed $valor): string
    {
        return is_scalar($valor) || $valor instanceof Stringable ? (string) $valor : '';
    }
}

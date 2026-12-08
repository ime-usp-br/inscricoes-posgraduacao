<?php

namespace App\Services;

use App\Exceptions\ReplicadoServiceException;
use App\Models\DisciplinaOfertada;
use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Stringable;
use Throwable;
use Uspdev\Replicado\DB as ReplicadoDB;

/**
 * @phpstan-type EmailMinistrante array{email: string, correspondencia: bool, usp: bool}
 * @phpstan-type CandidatoMinistrante array{codpes: int, nome: string, emails: list<EmailMinistrante>}
 * @phpstan-type CandidatoBase array{codpes: int, nome: string}
 */
class ReplicadoDocenteService
{
    /** @var Closure(string): mixed */
    private readonly Closure $fetchAll;

    /**
     * @param  (Closure(string): mixed)|null  $fetchAll
     */
    public function __construct(?Closure $fetchAll = null)
    {
        $this->fetchAll = $fetchAll ?? static fn (string $sql): mixed => ReplicadoDB::fetchAll($sql);
    }

    /**
     * Verifica se o Número USP consta na tabela DOCENTE do Replicado.
     */
    public function ehDocente(int $codpes): bool
    {
        if ($codpes <= 0) {
            return false;
        }

        try {
            $registro = ReplicadoDB::fetch(
                'SELECT * FROM DOCENTE WHERE codpes = :codpes',
                ['codpes' => $codpes],
            );
        } catch (Throwable $exception) {
            Log::warning('Consulta à tabela DOCENTE do Replicado falhou.', [
                'codpes' => $codpes,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return is_array($registro) && $registro !== [];
    }

    /**
     * Lista todos os candidatos a ministrante das turmas do período, sem escolher docente ou e-mail.
     *
     * @return array<string, list<CandidatoMinistrante>>
     */
    public function listarMinistrantesParaPeriodo(string $dataInicio): array
    {
        $linhas = $this->buscarMinistrantesNoReplicado($dataInicio);

        /** @var array<string, array<int, CandidatoBase>> $ministrantes */
        $ministrantes = [];

        /** @var array<int, true> $codpesDistintos */
        $codpesDistintos = [];

        foreach ($linhas as $linha) {
            $candidato = $this->parseLinhaMinistrante($linha);
            if ($candidato === null) {
                continue;
            }

            $sgldis = $candidato['sgldis'];
            $codpes = $candidato['codpes'];
            $atual = $ministrantes[$sgldis][$codpes] ?? null;

            // PESSOA tem um nome por codpes; o desempate também torna fakes/dados divergentes determinísticos.
            if ($atual === null || strcmp($candidato['nome'], $atual['nome']) < 0) {
                $ministrantes[$sgldis][$codpes] = [
                    'codpes' => $codpes,
                    'nome' => $candidato['nome'],
                ];
            }

            $codpesDistintos[$codpes] = true;
        }

        if ($ministrantes === []) {
            return [];
        }

        $listaCodpes = array_keys($codpesDistintos);
        sort($listaCodpes, SORT_NUMERIC);

        $linhasEmail = $this->buscarEmailsNoReplicado($listaCodpes, $dataInicio);
        $emailsPorCodpes = $this->organizarEmails($linhasEmail, $codpesDistintos);

        ksort($ministrantes, SORT_STRING);
        $resultado = [];

        foreach ($ministrantes as $sgldis => $candidatosPorCodpes) {
            $candidatos = array_values($candidatosPorCodpes);
            usort($candidatos, static function (array $a, array $b): int {
                $porNome = strcmp($a['nome'], $b['nome']);

                return $porNome !== 0 ? $porNome : $a['codpes'] <=> $b['codpes'];
            });

            $resultado[$sgldis] = array_map(
                static fn (array $candidato): array => [
                    'codpes' => $candidato['codpes'],
                    'nome' => $candidato['nome'],
                    'emails' => $emailsPorCodpes[$candidato['codpes']] ?? [],
                ],
                $candidatos,
            );
        }

        return $resultado;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buscarMinistrantesNoReplicado(string $dataInicio): array
    {
        $dataSql = $this->formatarDataParaReplicado($dataInicio);
        $sql = "
            SELECT DISTINCT r.sgldis, r.numseqdis, r.numofe, r.codpes, p.nompes
            FROM R32TURMINDOC r
            INNER JOIN PESSOA p ON p.codpes = r.codpes
            INNER JOIN OFERECIMENTO o
                ON o.sgldis = r.sgldis
                AND o.numseqdis = r.numseqdis
                AND o.numofe = r.numofe
            WHERE o.dtainiofe > '{$dataSql}'
              AND (
                o.sgldis LIKE 'MAC%'
                OR o.sgldis LIKE 'MAT%'
                OR o.sgldis LIKE 'MAE%'
                OR o.sgldis LIKE 'MAP%'
                OR o.sgldis LIKE 'MPM%'
              )
            ORDER BY r.sgldis, p.nompes, r.codpes, r.numseqdis, r.numofe
        ";

        try {
            $resultado = ($this->fetchAll)($sql);
        } catch (Throwable $exception) {
            Log::error('Erro ao consultar ministrantes no Replicado.', [
                'data_inicio' => $dataInicio,
                'data_sql' => $dataSql,
                'exception' => $exception,
            ]);

            throw new ReplicadoServiceException(
                'Não foi possível consultar os ministrantes no Replicado.',
                0,
                $exception,
            );
        }

        return $this->extrairLinhas($resultado, 'ministrantes');
    }

    /**
     * @param  list<int>  $listaCodpes
     * @return list<array<string, mixed>>
     */
    private function buscarEmailsNoReplicado(array $listaCodpes, string $dataInicio): array
    {
        $codpesSql = implode(', ', $listaCodpes);
        $sql = "
            SELECT e.codpes, e.codema, e.stamtr, e.stausp
            FROM EMAILPESSOA e
            WHERE e.codpes IN ({$codpesSql})
            ORDER BY e.codpes, e.codema, e.stamtr, e.stausp
        ";

        try {
            $resultado = ($this->fetchAll)($sql);
        } catch (Throwable $exception) {
            Log::error('Erro ao consultar e-mails dos ministrantes no Replicado.', [
                'data_inicio' => $dataInicio,
                'codpes' => $listaCodpes,
                'exception' => $exception,
            ]);

            throw new ReplicadoServiceException(
                'Não foi possível consultar os e-mails dos ministrantes no Replicado.',
                0,
                $exception,
            );
        }

        return $this->extrairLinhas($resultado, 'e-mails de ministrantes');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extrairLinhas(mixed $resultado, string $origem): array
    {
        if (! is_array($resultado)) {
            Log::warning('Resultado inválido na consulta ao Replicado.', ['origem' => $origem]);

            return [];
        }

        $linhas = [];
        foreach ($resultado as $linha) {
            if (! is_array($linha)) {
                Log::warning('Linha inválida ignorada na consulta ao Replicado.', ['origem' => $origem]);

                continue;
            }

            $linhaValida = [];
            foreach ($linha as $campo => $valor) {
                if (is_string($campo)) {
                    $linhaValida[$campo] = $valor;
                }
            }

            $linhas[] = $linhaValida;
        }

        return $linhas;
    }

    /**
     * @param  array<string, mixed>  $linha
     * @return array{sgldis: string, codpes: int, nome: string}|null
     */
    private function parseLinhaMinistrante(array $linha): ?array
    {
        $sgldis = strtoupper(trim($this->normalizarCampoReplicado($linha['sgldis'] ?? null)));
        $codpes = $this->normalizarInteiroPositivo($linha['codpes'] ?? null);
        $nome = trim($this->normalizarCampoReplicado($linha['nompes'] ?? null));

        if (! preg_match('/^([A-Z]{3})(\d{1,4})$/', $sgldis, $matches)
            || ! in_array($matches[1], ReplicadoDisciplinaOfertadaService::DEPARTAMENTOS_REPLICADO, true)) {
            Log::warning('Ministrante com sigla de disciplina inválida ignorado.', ['sgldis' => $sgldis]);

            return null;
        }

        if ($codpes === null || $nome === '') {
            Log::warning('Linha inválida de ministrante ignorada no Replicado.', [
                'sgldis' => $sgldis,
                'codpes' => $linha['codpes'] ?? null,
                'nome_preenchido' => $nome !== '',
            ]);

            return null;
        }

        return [
            'sgldis' => $sgldis,
            'codpes' => $codpes,
            'nome' => $nome,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  array<int, true>  $codpesDistintos
     * @return array<int, list<EmailMinistrante>>
     */
    private function organizarEmails(array $linhas, array $codpesDistintos): array
    {
        $emailsPorCodpes = [];

        foreach ($linhas as $linha) {
            $codpes = $this->normalizarInteiroPositivo($linha['codpes'] ?? null);
            $email = trim($this->normalizarCampoReplicado($linha['codema'] ?? null));

            if ($codpes === null || ! isset($codpesDistintos[$codpes])) {
                Log::warning('E-mail com número USP inválido ou fora do lote ignorado.', [
                    'codpes' => $linha['codpes'] ?? null,
                ]);

                continue;
            }

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                Log::warning('E-mail inválido de ministrante ignorado.', ['codpes' => $codpes]);

                continue;
            }

            $emailsPorCodpes[$codpes][] = [
                'email' => $email,
                'correspondencia' => strtoupper(trim($this->normalizarCampoReplicado($linha['stamtr'] ?? null))) === 'S',
                'usp' => strtoupper(trim($this->normalizarCampoReplicado($linha['stausp'] ?? null))) === 'S',
            ];
        }

        foreach ($emailsPorCodpes as $codpes => $emails) {
            usort($emails, static function (array $a, array $b): int {
                $porEmail = strcmp($a['email'], $b['email']);
                if ($porEmail !== 0) {
                    return $porEmail;
                }

                $porCorrespondencia = $a['correspondencia'] <=> $b['correspondencia'];

                return $porCorrespondencia !== 0
                    ? $porCorrespondencia
                    : $a['usp'] <=> $b['usp'];
            });

            $emailsPorCodpes[$codpes] = $emails;
        }

        return $emailsPorCodpes;
    }

    /**
     * Resolve o contato de um candidato sem alterar a regra de atribuição por codpes.
     *
     * @param  CandidatoMinistrante  $candidato
     */
    public function resolverEmailDocente(array $candidato): ?string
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

    /**
     * Formata a data para o literal exigido pelo Replicado/Sybase: 'YYYY-MM-DD'.
     */
    private function formatarDataParaReplicado(string $dataInicio): string
    {
        $data = Carbon::parse($dataInicio)->format('Y-m-d');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            throw new InvalidArgumentException('Data inválida para consulta ao Replicado.');
        }

        return $data;
    }
}

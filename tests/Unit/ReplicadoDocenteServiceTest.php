<?php

namespace Tests\Unit;

use App\Exceptions\ReplicadoServiceException;
use App\Services\ReplicadoDocenteService;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;
use UnexpectedValueException;

class ReplicadoDocenteServiceTest extends TestCase
{
    #[Test]
    public function listar_agrega_turmas_deduplica_pessoas_e_busca_todos_os_emails_em_lote(): void
    {
        $consultas = [];
        $service = $this->criarServico([
            ['sgldis' => 'MAT0101', 'numseqdis' => 1, 'numofe' => 1, 'codpes' => '102', 'nompes' => 'Bruno'],
            ['sgldis' => 'MAT0101', 'numseqdis' => 2, 'numofe' => 1, 'codpes' => 101, 'nompes' => 'Ana'],
            ['sgldis' => 'MAT0101', 'numseqdis' => 2, 'numofe' => 2, 'codpes' => '101', 'nompes' => 'Ana'],
            ['sgldis' => 'MAC0001', 'numseqdis' => 1, 'numofe' => 1, 'codpes' => 101, 'nompes' => 'Ana'],
        ], [
            ['codpes' => 101, 'codema' => 'ana@usp.br', 'stamtr' => 'N', 'stausp' => 'S'],
            ['codpes' => '101', 'codema' => 'ana@gmail.com', 'stamtr' => 'S', 'stausp' => 'N'],
        ], $consultas);

        $emailsAna = [
            ['email' => 'ana@gmail.com', 'correspondencia' => true, 'usp' => false],
            ['email' => 'ana@usp.br', 'correspondencia' => false, 'usp' => true],
        ];

        $this->assertSame([
            'MAC0001' => [
                ['codpes' => 101, 'nome' => 'Ana', 'emails' => $emailsAna],
            ],
            'MAT0101' => [
                ['codpes' => 101, 'nome' => 'Ana', 'emails' => $emailsAna],
                ['codpes' => 102, 'nome' => 'Bruno', 'emails' => []],
            ],
        ], $service->listarMinistrantesParaPeriodo('2026-02-01'));

        $this->assertCount(2, $consultas);
        $sqlMinistrantes = $consultas[0];
        $this->assertStringContainsString('FROM R32TURMINDOC r', $sqlMinistrantes);
        $this->assertStringContainsString('INNER JOIN PESSOA p ON p.codpes = r.codpes', $sqlMinistrantes);
        $this->assertStringContainsString('o.sgldis = r.sgldis', $sqlMinistrantes);
        $this->assertStringContainsString('o.numseqdis = r.numseqdis', $sqlMinistrantes);
        $this->assertStringContainsString('o.numofe = r.numofe', $sqlMinistrantes);
        $this->assertStringContainsString("o.dtainiofe > '2026-02-01'", $sqlMinistrantes);

        foreach (['MAC', 'MAT', 'MAE', 'MAP', 'MPM'] as $departamento) {
            $this->assertStringContainsString("o.sgldis LIKE '{$departamento}%'", $sqlMinistrantes);
        }

        $sqlEmails = $consultas[1];
        $this->assertStringContainsString('FROM EMAILPESSOA e', $sqlEmails);
        $this->assertStringContainsString('e.codema, e.stamtr, e.stausp', $sqlEmails);
        $this->assertStringContainsString('e.codpes IN (101, 102)', $sqlEmails);
    }

    #[Test]
    public function listar_sem_ministrantes_retorna_vazio_sem_consultar_emails(): void
    {
        $consultas = [];
        $service = $this->criarServico([], [
            ['codpes' => 101, 'codema' => 'nao-deve-ser-buscado@usp.br', 'stamtr' => 'S', 'stausp' => 'S'],
        ], $consultas);

        $this->assertSame([], $service->listarMinistrantesParaPeriodo('2026-02-01'));
        $this->assertCount(1, $consultas);
        $this->assertStringContainsString('FROM R32TURMINDOC r', $consultas[0]);
    }

    #[Test]
    public function listar_ignora_e_registra_linhas_invalidas(): void
    {
        $log = new class
        {
            public int $warnings = 0;

            /** @param array<string, mixed> $context */
            public function warning(mixed $message, array $context = []): void
            {
                $this->warnings++;
            }
        };
        Log::swap($log);
        $consultas = [];
        $service = $this->criarServico([
            ['sgldis' => 'MAT0101', 'codpes' => 111, 'nompes' => 'Válido'],
            ['sgldis' => 'MAT0101', 'codpes' => 'inválido', 'nompes' => 'Sem código'],
            ['sgldis' => 'MAT0101', 'codpes' => 112, 'nompes' => ''],
            ['sgldis' => 'XYZ1234', 'codpes' => 113, 'nompes' => 'Departamento inválido'],
            'linha inválida',
        ], [
            ['codpes' => 111, 'codema' => 'invalido', 'stamtr' => 'S', 'stausp' => 'N'],
            ['codpes' => 999, 'codema' => 'fora-do-lote@usp.br', 'stamtr' => 'S', 'stausp' => 'S'],
            ['codpes' => 111, 'codema' => 'valido@usp.br', 'stamtr' => 'N', 'stausp' => 'S'],
        ], $consultas);

        $this->assertSame([
            'MAT0101' => [
                [
                    'codpes' => 111,
                    'nome' => 'Válido',
                    'emails' => [
                        ['email' => 'valido@usp.br', 'correspondencia' => false, 'usp' => true],
                    ],
                ],
            ],
        ], $service->listarMinistrantesParaPeriodo('2026-02-01'));

        $this->assertGreaterThanOrEqual(5, $log->warnings);
    }

    #[Test]
    public function falha_na_consulta_inicial_de_ministrantes_usa_excecao_do_servico(): void
    {
        $falhaOriginal = new RuntimeException('Falha no Replicado');
        $service = new ReplicadoDocenteService(
            static function (string $sql) use ($falhaOriginal): never {
                throw $falhaOriginal;
            },
        );

        try {
            $service->listarMinistrantesParaPeriodo('2026-02-01');
            $this->fail('A falha da consulta deveria ter sido encapsulada.');
        } catch (ReplicadoServiceException $exception) {
            $this->assertSame($falhaOriginal, $exception->getPrevious());
            $this->assertSame('Não foi possível consultar os ministrantes no Replicado.', $exception->getMessage());
        }
    }

    #[Test]
    public function falha_na_consulta_de_emails_usa_excecao_do_servico(): void
    {
        $falhaOriginal = new RuntimeException('Falha no Replicado');
        $service = new ReplicadoDocenteService(
            static function (string $sql) use ($falhaOriginal): array {
                if (str_contains($sql, 'FROM R32TURMINDOC')) {
                    return [
                        ['sgldis' => 'MAT0101', 'codpes' => 101, 'nompes' => 'Ana'],
                    ];
                }

                throw $falhaOriginal;
            },
        );

        try {
            $service->listarMinistrantesParaPeriodo('2026-02-01');
            $this->fail('A falha da consulta deveria ter sido encapsulada.');
        } catch (ReplicadoServiceException $exception) {
            $this->assertSame($falhaOriginal, $exception->getPrevious());
            $this->assertSame('Não foi possível consultar os e-mails dos ministrantes no Replicado.', $exception->getMessage());
        }
    }

    /**
     * @param  list<mixed>  $ministrantes
     * @param  list<mixed>  $emails
     * @param  list<string>  $consultas
     */
    private function criarServico(array $ministrantes, array $emails, array &$consultas): ReplicadoDocenteService
    {
        return new ReplicadoDocenteService(
            static function (string $sql) use ($ministrantes, $emails, &$consultas): array {
                $consultas[] = $sql;

                if (str_contains($sql, 'FROM R32TURMINDOC')) {
                    return $ministrantes;
                }

                if (str_contains($sql, 'FROM EMAILPESSOA')) {
                    return $emails;
                }

                throw new UnexpectedValueException('Consulta não esperada: '.$sql);
            },
        );
    }
}

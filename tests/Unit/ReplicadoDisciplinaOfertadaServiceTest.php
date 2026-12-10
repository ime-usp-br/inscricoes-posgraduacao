<?php

namespace Tests\Unit;

use App\Services\ReplicadoDisciplinaOfertadaService;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReplicadoDisciplinaOfertadaServiceTest extends TestCase
{
    private ReplicadoDisciplinaOfertadaService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ReplicadoDisciplinaOfertadaService;
    }

    #[Test]
    public function parse_sgldis_separa_departamento_e_codigo(): void
    {
        $this->assertSame([
            'sgldis' => 'MAT1111',
            'departamento' => 'MAT',
            'codigo' => '1111',
        ], $this->service->parseSgldis('mat1111'));

        $this->assertSame([
            'sgldis' => 'MAC50',
            'departamento' => 'MAC',
            'codigo' => '0050',
        ], $this->service->parseSgldis('MAC50'));
    }

    #[Test]
    public function parse_sgldis_aceita_mpm(): void
    {
        $this->assertSame([
            'sgldis' => 'MPM0501',
            'departamento' => 'MPM',
            'codigo' => '0501',
        ], $this->service->parseSgldis('MPM0501'));
    }

    #[Test]
    public function formatar_data_para_replicado_usa_literal_yyyy_mm_dd(): void
    {
        $this->assertSame('2026-01-01', $this->service->formatarDataParaReplicado('2026-01-01'));
        $this->assertSame('2026-06-15', $this->service->formatarDataParaReplicado('2026-06-15T00:00:00'));
    }

    #[Test]
    public function parse_sgldis_rejeita_formato_invalido(): void
    {
        $this->assertNull($this->service->parseSgldis('MAT'));
        $this->assertNull($this->service->parseSgldis('MATERIAL1234'));
        $this->assertNull($this->service->parseSgldis('XYZ1234'));
    }

    #[Test]
    public function listar_preserva_shape_filtros_e_usa_versao_e_oferecimento_mais_recentes(): void
    {
        $sqlConsulta = null;
        $service = new ReplicadoDisciplinaOfertadaService(
            function (string $sql) use (&$sqlConsulta): array {
                $sqlConsulta = $sql;

                return [
                    ['sgldis' => 'MAT0101', 'numseqdis' => 2, 'numofe' => 2, 'nomdis' => 'Oferecimento intermediário'],
                    ['sgldis' => 'MAT0101', 'numseqdis' => 1, 'numofe' => 9, 'nomdis' => 'Versão antiga'],
                    ['sgldis' => 'mat0101', 'numseqdis' => '2', 'numofe' => '3', 'nomdis' => 'Oferecimento mais recente'],
                    ['sgldis' => 'MAT0101', 'numseqdis' => 2, 'numofe' => 1, 'nomdis' => 'Primeiro oferecimento'],
                ];
            },
        );

        $this->assertSame([
            [
                'sgldis' => 'MAT0101',
                'departamento' => 'MAT',
                'codigo' => '0101',
                'nome' => 'Oferecimento mais recente',
            ],
        ], $service->listarParaPeriodo('2026-02-01'));

        $this->assertIsString($sqlConsulta);
        $this->assertStringContainsString(
            'SELECT DISTINCT o.sgldis, o.numseqdis, o.numofe, d.nomdis',
            $sqlConsulta,
        );
        $this->assertStringContainsString('d.sgldis = o.sgldis', $sqlConsulta);
        $this->assertStringContainsString('d.numseqdis = o.numseqdis', $sqlConsulta);
        $this->assertStringContainsString("o.dtainiofe > '2026-02-01'", $sqlConsulta);

        foreach (['MAC', 'MAT', 'MAE', 'MAP', 'MPM'] as $departamento) {
            $this->assertStringContainsString("o.sgldis LIKE '{$departamento}%'", $sqlConsulta);
        }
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

        $service = new ReplicadoDisciplinaOfertadaService(
            static fn (string $sql): array => [
                ['sgldis' => 'MAC0001', 'numseqdis' => 1, 'numofe' => 1, 'nomdis' => 'Válida'],
                ['sgldis' => 'MAT0101', 'numseqdis' => 'inválida', 'numofe' => 1, 'nomdis' => 'Sem versão'],
                ['sgldis' => 'XYZ1234', 'numseqdis' => 1, 'numofe' => 1, 'nomdis' => 'Departamento inválido'],
                'linha inválida',
            ],
        );

        $this->assertSame([
            [
                'sgldis' => 'MAC0001',
                'departamento' => 'MAC',
                'codigo' => '0001',
                'nome' => 'Válida',
            ],
        ], $service->listarParaPeriodo('2026-02-01'));

        $this->assertGreaterThanOrEqual(2, $log->warnings);
    }
}

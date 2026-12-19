<?php

namespace Tests\Feature;

use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Notifications\PagamentoConfirmadoNotification;
use App\Services\ReprovacaoPagamentosVencidosService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecretariaPagamentoTest extends TestCase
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
    public function card_e_tela_de_pagamentos_ficam_disponiveis_para_secretaria(): void
    {
        Periodo::factory()->create();

        $secretario = $this->secretario();

        $this->actingAs($secretario)
            ->get(route('secretaria'))
            ->assertOk()
            ->assertSee('Pagamentos e reconciliação')
            ->assertSee(route('secretaria.pagamentos.index'), false)
            ->assertSee(route('secretaria.pagamentos.relatorio'), false);

        $this->actingAs($secretario)
            ->get(route('secretaria.pagamentos.index'))
            ->assertOk()
            ->assertSee('Pagamentos e reconciliação')
            ->assertSee('Exportar XLSX')
            ->assertSee('Pendentes')
            ->assertSee('Pagos')
            ->assertSee('Isentos')
            ->assertSee('Reprovados por pagamento');
    }

    #[Test]
    public function guest_e_professor_nao_acessam_pagamentos(): void
    {
        $this->get(route('secretaria.pagamentos.index'))
            ->assertRedirect(route('login.local'));

        $professor = User::factory()->create();
        $professor->assignRole('Professor');

        $this->actingAs($professor)
            ->get(route('secretaria.pagamentos.index'))
            ->assertForbidden();
    }

    #[Test]
    public function tela_lista_e_filtra_inscricoes_por_situacao_de_pagamento(): void
    {
        $secretario = $this->secretario();
        $periodo = Periodo::factory()->create();
        $mac = $this->disciplinaMac($periodo);

        $pendente = $this->criarInscricao($periodo, $mac, 'Alice Pendente', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
            'pix_idfpix' => 'PIX-PENDENTE',
            'pix_status' => 'Ativo',
            'pix_valor' => 107,
        ]);
        $pago = $this->criarInscricao($periodo, $mac, 'Bruno Pago', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pago->value],
            'pix_idfpix' => 'PIX-PAGO',
            'pix_status' => 'Concluído',
            'pix_valor' => 107,
            'pix_pago_em' => now(),
        ]);
        $isento = $this->criarInscricao($periodo, $mac, 'Carla Isento', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Isento->value],
        ]);
        $reprovado = $this->criarInscricao($periodo, $mac, 'Diego Reprovado', [
            'status' => InscricaoStatus::ReprovadoSecretaria,
            'justificativa_reprovacao_secretaria' => ReprovacaoPagamentosVencidosService::JUSTIFICATIVA,
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
        ]);

        $this->actingAs($secretario)
            ->get(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSeeText('Alice Pendente')
            ->assertSeeText('Bruno Pago')
            ->assertSeeText('Carla Isento')
            ->assertSeeText('Diego Reprovado')
            ->assertSee(route('secretaria.pagamentos.consultar', $pendente), false)
            ->assertSee(route('secretaria.pagamentos.confirmar', $pendente), false);

        $this->actingAs($secretario)
            ->get(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id, 'status' => 'pendente']))
            ->assertOk()
            ->assertSeeText('Alice Pendente')
            ->assertDontSeeText('Bruno Pago')
            ->assertDontSeeText('Carla Isento');

        $this->actingAs($secretario)
            ->get(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id, 'status' => 'pago']))
            ->assertOk()
            ->assertSeeText('Bruno Pago')
            ->assertDontSeeText('Alice Pendente')
            ->assertDontSeeText('Carla Isento');

        $this->actingAs($secretario)
            ->get(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id, 'status' => 'isento']))
            ->assertOk()
            ->assertSeeText('Carla Isento')
            ->assertDontSeeText('Alice Pendente')
            ->assertDontSeeText('Bruno Pago');

        $this->actingAs($secretario)
            ->get(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id, 'status' => 'reprovado_pagamento']))
            ->assertOk()
            ->assertSeeText('Diego Reprovado')
            ->assertDontSeeText('Alice Pendente')
            ->assertDontSeeText('Bruno Pago')
            ->assertDontSeeText('Carla Isento');

        $this->assertNotNull($pago->pix_pago_em);
        $this->assertNotNull($isento);
        $this->assertNotNull($reprovado);
    }

    #[Test]
    public function secretaria_consulta_pix_no_wspix_e_confirma_pagamento(): void
    {
        Notification::fake();

        $secretario = $this->secretario();
        $periodo = Periodo::factory()->create();
        $mac = $this->disciplinaMac($periodo);
        $inscricao = $this->criarInscricao($periodo, $mac, 'Candidato Consulta', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
            'pix_idfpix' => 'PIX-CONSULTA',
            'pix_status' => 'Ativo',
            'pix_valor' => 107,
            'pix_quantidade_disciplinas' => 1,
        ]);

        Http::fake([
            'https://wspix.test/api/pix/PIX-CONSULTA*' => Http::response([
                'idfpix' => 'PIX-CONSULTA',
                'status' => 'Concluído',
                'dataPag' => '10/12/2026 10:00:00',
            ]),
        ]);

        $this->actingAs($secretario)
            ->post(route('secretaria.pagamentos.consultar', $inscricao), [
                'periodo_id' => $periodo->id,
            ])
            ->assertRedirect(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $inscricao->refresh();
        $this->assertSame(PagamentoDisciplinaStatus::Pago->value, $inscricao->pagamentos_disciplinas['obrigatoria']);
        $this->assertSame('Concluído', $inscricao->pix_status);
        $this->assertNotNull($inscricao->pix_pago_em);
        Notification::assertSentTo($inscricao, PagamentoConfirmadoNotification::class);
    }

    #[Test]
    public function secretaria_confirma_pagamento_manualmente_com_auditoria(): void
    {
        Notification::fake();

        $secretario = $this->secretario();
        $periodo = Periodo::factory()->create();
        $mac = $this->disciplinaMac($periodo);
        $inscricao = $this->criarInscricao($periodo, $mac, 'Candidato Manual', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
        ]);

        $this->actingAs($secretario)
            ->post(route('secretaria.pagamentos.confirmar', $inscricao), [
                'periodo_id' => $periodo->id,
                'motivo' => 'Pagamento recebido por transferência.',
            ])
            ->assertRedirect(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $inscricao->refresh();
        $this->assertSame(PagamentoDisciplinaStatus::Pago->value, $inscricao->pagamentos_disciplinas['obrigatoria']);
        $this->assertSame('Concluído', $inscricao->pix_status);
        $this->assertNotNull($inscricao->pix_pago_em);
        $this->assertTrue($inscricao->audits()->where('event', 'updated')->exists());
        Notification::assertSentTo($inscricao, PagamentoConfirmadoNotification::class);
    }

    #[Test]
    public function confirmacao_manual_rejeita_inscricao_sem_pagamento_pendente(): void
    {
        $secretario = $this->secretario();
        $periodo = Periodo::factory()->create();
        $mac = $this->disciplinaMac($periodo);
        $inscricao = $this->criarInscricao($periodo, $mac, 'Candidato Já Pago', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pago->value],
        ]);

        $this->actingAs($secretario)
            ->post(route('secretaria.pagamentos.confirmar', $inscricao), [
                'periodo_id' => $periodo->id,
            ])
            ->assertRedirect(route('secretaria.pagamentos.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHasErrors('pagamento');
    }

    #[Test]
    public function relatorio_financeiro_exporta_xlsx_por_periodo_e_status(): void
    {
        $secretario = $this->secretario();
        $periodo = Periodo::factory()->create();
        $mac = $this->disciplinaMac($periodo);

        $this->criarInscricao($periodo, $mac, 'Alice Pendente', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
        ]);
        $this->criarInscricao($periodo, $mac, 'Bruno Pago', [
            'pagamentos_disciplinas' => ['obrigatoria' => PagamentoDisciplinaStatus::Pago->value],
            'pix_idfpix' => 'PIX-RELATORIO',
            'pix_status' => 'Concluído',
            'pix_valor' => 107,
            'pix_pago_em' => now(),
        ]);

        $response = $this->actingAs($secretario)
            ->get(route('secretaria.pagamentos.relatorio', [
                'periodo_id' => $periodo->id,
                'status' => 'pago',
            ]));

        $response->assertOk();
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));

        $tempPath = tempnam(sys_get_temp_dir(), 'pagamentos_').'.xlsx';
        file_put_contents($tempPath, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tempPath);
            $sheet = $spreadsheet->getActiveSheet();

            $this->assertSame('Pagamentos', $sheet->getTitle());
            $this->assertSame('ID inscrição', $sheet->getCell('A1')->getValue());
            $this->assertSame('Nome completo', $sheet->getCell('C1')->getValue());
            $this->assertSame('Pagamento (resumo)', $sheet->getCell('G1')->getValue());
            $this->assertSame('Bruno Pago', $sheet->getCell('C2')->getValue());
            $this->assertSame('Pago', $sheet->getCell('G2')->getValue());
            $this->assertNull($sheet->getCell('C3')->getValue());
        } finally {
            @unlink($tempPath);
        }
    }

    private function secretario(): User
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        return $secretario;
    }

    private function disciplinaMac(Periodo $periodo): DisciplinaOfertada
    {
        return DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAC',
            'codigo' => '1001',
            'nome' => 'Cálculo',
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function criarInscricao(
        Periodo $periodo,
        DisciplinaOfertada $disciplina,
        string $nome,
        array $atributos = [],
    ): Inscricao {
        return Inscricao::factory()->publicoExterno()->concluida()->create(array_merge([
            'periodo_id' => $periodo->id,
            'nome_completo' => $nome,
            'email' => strtolower(str_replace(' ', '.', $nome)).'@example.com',
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
        ], $atributos));
    }
}

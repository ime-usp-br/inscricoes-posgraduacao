<?php

namespace Tests\Feature;

use App\Enums\PagamentoDisciplinaStatus;
use App\Enums\ResumoPagamentoInscricao;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * O filtro operacional de pagamento deve bater exatamente com o resumo
 * exibido na listagem (badge), inclusive em slots ausentes no JSON.
 */
class InscricaoFiltrosPagamentoTest extends TestCase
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
    public function filtro_de_pagamento_inclui_exatamente_as_inscricoes_com_o_resumo_correspondente(): void
    {
        $inscricoes = $this->criarCenariosDePagamento();

        foreach (ResumoPagamentoInscricao::cases() as $resumo) {
            $response = $this->actingAs($this->secretario)
                ->get(route('inscricoes.index', ['pagamento' => $resumo->value]))
                ->assertOk();

            foreach ($inscricoes as $nome => $inscricao) {
                $mensagem = sprintf('"%s" no filtro "%s"', $nome, $resumo->value);

                if ($inscricao->resumoPagamento() === $resumo) {
                    $response->assertSee($nome, false);
                } else {
                    $response->assertDontSee($nome, false);
                }
            }
        }
    }

    #[Test]
    public function alias_pendente_mantem_nao_pago_e_demais_excluem_pendencias_em_aberto(): void
    {
        $this->criarCenariosDePagamento();

        $this->filtrarEReferenciar('pendente', ve: [
            'Pagamento Caso 03 Unico Pendente',
            'Pagamento Caso 04 Pago Com Pendente',
        ], naoVe: $this->nomesDosCenariosExceto([
            'Pagamento Caso 03 Unico Pendente',
            'Pagamento Caso 04 Pago Com Pendente',
        ]));

        $this->filtrarEReferenciar('demais', ve: [
            'Pagamento Caso 01 Sem Registro',
            'Pagamento Caso 02 Registro Vazio',
            'Pagamento Caso 07 Isento Unico',
            'Pagamento Caso 08 Isentos',
            'Pagamento Caso 09 Pago Unico',
            'Pagamento Caso 10 Pagos',
            'Pagamento Caso 11 Pago E Isento',
        ], naoVe: [
            'Pagamento Caso 03 Unico Pendente',
            'Pagamento Caso 04 Pago Com Pendente',
            'Pagamento Caso 05 Aguardando Isencao',
            'Pagamento Caso 06 Aguardando Com Pendente',
        ]);
    }

    #[Test]
    public function filtro_em_aberto_inclui_pendente_e_aguardando_isencao(): void
    {
        $this->criarCenariosDePagamento();

        $this->filtrarEReferenciar('em_aberto', ve: [
            'Pagamento Caso 03 Unico Pendente',
            'Pagamento Caso 04 Pago Com Pendente',
            'Pagamento Caso 05 Aguardando Isencao',
            'Pagamento Caso 06 Aguardando Com Pendente',
        ], naoVe: $this->nomesDosCenariosExceto([
            'Pagamento Caso 03 Unico Pendente',
            'Pagamento Caso 04 Pago Com Pendente',
            'Pagamento Caso 05 Aguardando Isencao',
            'Pagamento Caso 06 Aguardando Com Pendente',
        ]));
    }

    #[Test]
    public function valor_desconhecido_de_pagamento_nao_aplica_filtro(): void
    {
        $inscricoes = $this->criarCenariosDePagamento();

        $response = $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['pagamento' => 'valor_inexistente']))
            ->assertOk();

        foreach ($inscricoes as $nome => $inscricao) {
            $response->assertSee($nome, false);
        }
    }

    /**
     * @param  list<string>  $ve
     * @param  list<string>  $naoVe
     */
    private function filtrarEReferenciar(string $filtro, array $ve, array $naoVe): void
    {
        $response = $this->actingAs($this->secretario)
            ->get(route('inscricoes.index', ['pagamento' => $filtro]))
            ->assertOk();

        foreach ($ve as $nome) {
            $response->assertSee($nome, false);
        }

        foreach ($naoVe as $nome) {
            $response->assertDontSee($nome, false);
        }
    }

    /**
     * @param  list<string>  $incluidos
     * @return list<string>
     */
    private function nomesDosCenariosExceto(array $incluidos): array
    {
        return array_values(array_diff(array_keys($this->cenariosDePagamento()), $incluidos));
    }

    /**
     * @return array<string, ResumoPagamentoInscricao>
     */
    private function cenariosDePagamento(): array
    {
        return [
            'Pagamento Caso 01 Sem Registro' => ResumoPagamentoInscricao::NaoAplicavel,
            'Pagamento Caso 02 Registro Vazio' => ResumoPagamentoInscricao::NaoAplicavel,
            'Pagamento Caso 03 Unico Pendente' => ResumoPagamentoInscricao::NaoPago,
            'Pagamento Caso 04 Pago Com Pendente' => ResumoPagamentoInscricao::NaoPago,
            'Pagamento Caso 05 Aguardando Isencao' => ResumoPagamentoInscricao::AguardandoIsencao,
            'Pagamento Caso 06 Aguardando Com Pendente' => ResumoPagamentoInscricao::AguardandoIsencao,
            'Pagamento Caso 07 Isento Unico' => ResumoPagamentoInscricao::Isento,
            'Pagamento Caso 08 Isentos' => ResumoPagamentoInscricao::Isento,
            'Pagamento Caso 09 Pago Unico' => ResumoPagamentoInscricao::Pago,
            'Pagamento Caso 10 Pagos' => ResumoPagamentoInscricao::Pago,
            'Pagamento Caso 11 Pago E Isento' => ResumoPagamentoInscricao::PagoOuIsento,
        ];
    }

    /**
     * @return array<string, Inscricao>
     */
    private function criarCenariosDePagamento(): array
    {
        $pagamentos = [
            'Pagamento Caso 01 Sem Registro' => null,
            'Pagamento Caso 02 Registro Vazio' => [],
            'Pagamento Caso 03 Unico Pendente' => ['obrigatoria' => PagamentoDisciplinaStatus::Pendente->value],
            'Pagamento Caso 04 Pago Com Pendente' => [
                'obrigatoria' => PagamentoDisciplinaStatus::Pago->value,
                'opcional_1' => PagamentoDisciplinaStatus::Pendente->value,
            ],
            'Pagamento Caso 05 Aguardando Isencao' => ['obrigatoria' => PagamentoDisciplinaStatus::AguardandoIsencao->value],
            'Pagamento Caso 06 Aguardando Com Pendente' => [
                'obrigatoria' => PagamentoDisciplinaStatus::AguardandoIsencao->value,
                'opcional_1' => PagamentoDisciplinaStatus::Pendente->value,
            ],
            'Pagamento Caso 07 Isento Unico' => ['obrigatoria' => PagamentoDisciplinaStatus::Isento->value],
            'Pagamento Caso 08 Isentos' => [
                'obrigatoria' => PagamentoDisciplinaStatus::Isento->value,
                'opcional_1' => PagamentoDisciplinaStatus::Isento->value,
            ],
            'Pagamento Caso 09 Pago Unico' => ['obrigatoria' => PagamentoDisciplinaStatus::Pago->value],
            'Pagamento Caso 10 Pagos' => [
                'obrigatoria' => PagamentoDisciplinaStatus::Pago->value,
                'opcional_1' => PagamentoDisciplinaStatus::Pago->value,
            ],
            'Pagamento Caso 11 Pago E Isento' => [
                'obrigatoria' => PagamentoDisciplinaStatus::Pago->value,
                'opcional_1' => PagamentoDisciplinaStatus::Isento->value,
            ],
        ];

        $inscricoes = [];

        foreach ($pagamentos as $nome => $slots) {
            $inscricao = Inscricao::factory()->concluida()->create([
                'periodo_id' => $this->periodo->id,
                'nome_completo' => $nome,
                'pagamentos_disciplinas' => $slots,
            ])->refresh();

            $this->assertSame(
                $this->cenariosDePagamento()[$nome],
                $inscricao->resumoPagamento(),
                sprintf('Resumo inesperado para "%s"', $nome),
            );

            $inscricoes[$nome] = $inscricao;
        }

        return $inscricoes;
    }
}

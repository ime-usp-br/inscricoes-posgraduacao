<?php

namespace Tests\Feature;

use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NormalizacaoNomesCandidatosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function etapa_1_salva_nome_completo_normalizado(): void
    {
        Periodo::factory()->create();

        $this->post(route('inscricao.etapa1'), [
            'nome_completo' => 'MARIA DA SILVA',
            'email' => 'maria@example.com',
            'perfil' => \App\Enums\PerfilCandidato::PublicoExterno->value,
        ])->assertRedirect(route('home'));

        $this->assertDatabaseHas('inscricaos', [
            'nome_completo' => 'Maria da Silva',
            'email' => 'maria@example.com',
        ]);
    }

    #[Test]
    public function etapa_2_salva_nome_da_mae_normalizado(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()->publicoExterno()->create([
            'periodo_id' => $periodo->id,
            'etapa_concluida' => 1,
        ]);

        $pdf = UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');

        $payload = [
            'pos_graduacao_externo' => 'nao',
            'formado_graduacao_usp' => 'nao',
            'curso_usp_anterior' => 'nao',
            'data_nascimento' => '1990-01-15',
            'genero' => 'Feminino',
            'nome_mae' => 'ANA DE SOUZA',
            'cpf' => '12345678901',
            'rg_rne_rnm' => '123456789',
            'orgao_expedidor' => 'SSP',
            'estado_expedicao' => 'SP',
            'data_expedicao' => '2010-05-20',
            'pais_nascimento' => 'Brasil',
            'estado_nascimento' => 'São Paulo',
            'municipio_provincia' => 'São Paulo',
            'nacionalidade' => 'Brasil',
            'endereco_completo' => 'Rua Exemplo, 100',
            'cep' => '01310100',
            'telefone' => '11999999999',
            'estrangeiro' => 'nao',
            'pdf_diploma_graduacao' => $pdf,
            'pdf_historico_graduacao' => $pdf,
            'pdf_rg_rne_rnm' => $pdf,
            'pdf_cpf' => $pdf,
        ];

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa2'), $payload)
            ->assertRedirect(route('home'));

        $inscricao->refresh();

        $this->assertSame('Ana de Souza', $inscricao->dados_etapa_2['nome_mae'] ?? null);
        $this->assertSame(2, $inscricao->etapa_concluida);
    }
}

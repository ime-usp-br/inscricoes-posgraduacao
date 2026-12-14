<?php

namespace Tests\Feature;

use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InscricaoEtapa2LocalidadesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function brasil_exige_e_persiste_estado_da_lista(): void
    {
        $inscricao = $this->criarInscricaoEtapa1();

        $this->postEtapa2($inscricao, [
            'pais_nascimento' => 'Brasil',
            'estado_nascimento' => 'São Paulo',
            'nacionalidade' => 'Brasil',
        ])->assertRedirect(route('home'));

        $inscricao->refresh();

        $this->assertSame('Brasil', $inscricao->dados_etapa_2['pais_nascimento'] ?? null);
        $this->assertSame('São Paulo', $inscricao->dados_etapa_2['estado_nascimento'] ?? null);
        $this->assertSame('Brasil', $inscricao->dados_etapa_2['nacionalidade'] ?? null);
    }

    #[Test]
    public function pais_estrangeiro_nao_exige_estado_e_limpa_o_campo(): void
    {
        $inscricao = $this->criarInscricaoEtapa1();

        $this->postEtapa2($inscricao, [
            'pais_nascimento' => 'Argentina',
            'estado_nascimento' => null,
            'nacionalidade' => 'Argentina',
        ])->assertRedirect(route('home'));

        $inscricao->refresh();

        $this->assertSame('Argentina', $inscricao->dados_etapa_2['pais_nascimento'] ?? null);
        $this->assertNull($inscricao->dados_etapa_2['estado_nascimento'] ?? null);
        $this->assertSame('Argentina', $inscricao->dados_etapa_2['nacionalidade'] ?? null);
    }

    #[Test]
    public function formulario_exibe_listas_de_paises_e_estados(): void
    {
        $inscricao = $this->criarInscricaoEtapa1();

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->get(route('home'))
            ->assertOk()
            ->assertSee('name="pais_nascimento"', false)
            ->assertSee('name="nacionalidade"', false)
            ->assertSee('wrap-estado-nascimento', false)
            ->assertSee('Brasil')
            ->assertSee('São Paulo');
    }

    #[Test]
    public function pais_estrangeiro_nao_pode_enviar_estado_brasileiro(): void
    {
        $inscricao = $this->criarInscricaoEtapa1();

        $this->from(route('home'))
            ->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa2'), $this->payload([
                'pais_nascimento' => 'Argentina',
                'estado_nascimento' => 'São Paulo',
                'nacionalidade' => 'Argentina',
            ]))
            ->assertSessionHasErrors('estado_nascimento');
    }

    #[Test]
    public function estado_invalido_para_brasil_e_rejeitado(): void
    {
        $inscricao = $this->criarInscricaoEtapa1();

        $this->from(route('home'))
            ->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa2'), $this->payload([
                'pais_nascimento' => 'Brasil',
                'estado_nascimento' => 'SP',
                'nacionalidade' => 'Brasil',
            ]))
            ->assertSessionHasErrors('estado_nascimento');
    }

    #[Test]
    public function pais_e_nacionalidade_precisam_estar_nas_listas(): void
    {
        $inscricao = $this->criarInscricaoEtapa1();

        $this->from(route('home'))
            ->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa2'), $this->payload([
                'pais_nascimento' => 'País Inexistente',
                'nacionalidade' => 'Nacionalidade Inexistente',
            ]))
            ->assertSessionHasErrors(['pais_nascimento', 'nacionalidade']);
    }

    private function criarInscricaoEtapa1(): Inscricao
    {
        $periodo = Periodo::factory()->create();

        return Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'aluno_usp' => false,
            'etapa_concluida' => 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return \Illuminate\Testing\TestResponse
     */
    private function postEtapa2(Inscricao $inscricao, array $overrides = [])
    {
        return $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa2'), $this->payload($overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        $pdf = UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');

        return array_merge([
            'pos_graduacao_externo' => 'nao',
            'formado_graduacao_usp' => 'nao',
            'curso_usp_anterior' => 'nao',
            'data_nascimento' => '1990-01-15',
            'genero' => 'Feminino',
            'nome_mae' => 'Maria da Silva',
            'cpf' => '12345678901',
            'rg_rne_rnm' => '123456789',
            'orgao_expedidor' => 'SSP',
            'estado_expedicao' => 'São Paulo',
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
        ], $overrides);
    }
}

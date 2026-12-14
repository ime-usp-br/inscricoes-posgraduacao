<?php

namespace Tests\Feature;

use App\Enums\PerfilCandidato;
use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InscricaoPerfisCandidatoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function aluno_usp_regular_e_salvo_com_numero_usp(): void
    {
        Periodo::factory()->create();

        $this->post(route('inscricao.etapa1'), [
            'nome_completo' => 'Maria da Silva',
            'email' => 'maria@example.com',
            'perfil' => PerfilCandidato::AlunoUspRegular->value,
            'numero_usp' => '12345678',
        ])->assertRedirect(route('home'));

        $this->assertDatabaseHas('inscricaos', [
            'email' => 'maria@example.com',
            'perfil' => PerfilCandidato::AlunoUspRegular->value,
            'aluno_usp' => true,
            'numero_usp' => '12345678',
        ]);
    }

    #[Test]
    public function ex_aluno_usp_regular_e_salvo_sem_exigir_numero_usp(): void
    {
        Periodo::factory()->create();

        $this->post(route('inscricao.etapa1'), [
            'nome_completo' => 'João da Silva',
            'email' => 'joao@example.com',
            'perfil' => PerfilCandidato::ExAlunoUspRegular->value,
        ])->assertRedirect(route('home'));

        $this->assertDatabaseHas('inscricaos', [
            'email' => 'joao@example.com',
            'perfil' => PerfilCandidato::ExAlunoUspRegular->value,
            'aluno_usp' => false,
            'numero_usp' => null,
        ]);
    }

    #[Test]
    public function publico_externo_e_salvo_sem_numero_usp(): void
    {
        Periodo::factory()->create();

        $this->post(route('inscricao.etapa1'), [
            'nome_completo' => 'Ana Souza',
            'email' => 'ana@example.com',
            'perfil' => PerfilCandidato::PublicoExterno->value,
        ])->assertRedirect(route('home'));

        $this->assertDatabaseHas('inscricaos', [
            'email' => 'ana@example.com',
            'perfil' => PerfilCandidato::PublicoExterno->value,
            'aluno_usp' => false,
            'numero_usp' => null,
        ]);
    }

    #[Test]
    public function aluno_usp_regular_sem_numero_usp_e_rejeitado(): void
    {
        Periodo::factory()->create();

        $this->from(route('home'))
            ->post(route('inscricao.etapa1'), [
                'nome_completo' => 'Maria da Silva',
                'email' => 'maria@example.com',
                'perfil' => PerfilCandidato::AlunoUspRegular->value,
            ])
            ->assertSessionHasErrors('numero_usp');
    }

    #[Test]
    public function ex_aluno_usp_regular_nao_precisa_informar_formacao_nem_curso_usp(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()
            ->exAlunoUspRegular()
            ->create([
                'periodo_id' => $periodo->id,
                'etapa_concluida' => 1,
                'dados_etapa_2' => null,
            ]);

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.etapa2'), $this->payloadExAluno())
            ->assertRedirect(route('home'));

        $inscricao->refresh();

        $this->assertSame(2, $inscricao->etapa_concluida);
        $this->assertSame(PerfilCandidato::ExAlunoUspRegular, $inscricao->perfil);
        $this->assertSame('ex_aluno_usp', $inscricao->dados_etapa_2['tipo'] ?? null);
        $this->assertSame('sim', $inscricao->dados_etapa_2['formado_graduacao_usp'] ?? null);
        $this->assertSame('sim', $inscricao->dados_etapa_2['curso_usp_anterior'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadExAluno(): array
    {
        $pdf = UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');

        return [
            'pos_graduacao_externo' => 'nao',
            'data_nascimento' => '1990-01-15',
            'genero' => 'Masculino',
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
        ];
    }
}

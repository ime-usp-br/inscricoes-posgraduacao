<?php

namespace Tests\Feature;

use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InscricaoReinicioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    #[Test]
    public function reiniciar_inscricao_em_andamento_remove_registro_arquivos_e_sessao(): void
    {
        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()->create([
            'periodo_id' => $periodo->id,
            'etapa_concluida' => 2,
        ]);
        $path = 'inscricoes/'.$inscricao->id.'/documento.pdf';
        Storage::disk('local')->put($path, 'conteudo');

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.reiniciar'))
            ->assertRedirect(route('home'))
            ->assertSessionMissing('inscricao_id');

        $this->assertDatabaseMissing('inscricaos', ['id' => $inscricao->id]);
        Storage::disk('local')->assertMissing($path);
    }

    #[Test]
    public function reiniciar_inscricao_concluida_preserva_registro_arquivos_e_sessao(): void
    {
        $inscricao = Inscricao::factory()->concluida()->create();
        $path = 'inscricoes/'.$inscricao->id.'/documento.pdf';
        Storage::disk('local')->put($path, 'conteudo');

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.reiniciar'))
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('fluxo')
            ->assertSessionHas('inscricao_id', $inscricao->id);

        $this->assertDatabaseHas('inscricaos', ['id' => $inscricao->id]);
        Storage::disk('local')->assertExists($path);
    }

    #[Test]
    public function reiniciar_inscricao_com_processo_iniciado_preserva_registro(): void
    {
        $inscricao = Inscricao::factory()->create([
            'etapa_concluida' => 2,
            'pix_idfpix' => 'PIX-EM-ANDAMENTO',
        ]);

        $this->withSession(['inscricao_id' => $inscricao->id])
            ->post(route('inscricao.reiniciar'))
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('fluxo');

        $this->assertDatabaseHas('inscricaos', ['id' => $inscricao->id]);
    }

    #[Test]
    public function reiniciar_sem_inscricao_na_sessao_apenas_redireciona(): void
    {
        $this->post(route('inscricao.reiniciar'))
            ->assertRedirect(route('home'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A navegação Anterior/Próxima do detalhe da Secretaria deve seguir a
 * ordenação da listagem (concluido_em DESC, id DESC) dentro dos filtros
 * ativos, e nunca um vizinho arbitrário por id.
 */
class InscricaoNavegacaoSecretariaTest extends TestCase
{
    use RefreshDatabase;

    private Periodo $periodo;

    private User $secretario;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);

        $this->periodo = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => now()->subWeek(),
            'data_fim_inscricao' => now()->addWeek(),
        ]);

        $this->secretario = User::factory()->create();
        $this->secretario->assignRole('Secretario');
    }

    #[Test]
    public function navega_na_ordem_da_listagem_e_nao_por_id(): void
    {
        $antiga = $this->criarInscricao(now()->subHours(3));
        $meio = $this->criarInscricao(now()->subHours(2));
        $recente = $this->criarInscricao(now()->subHours(1));

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', $meio))
            ->assertOk()
            ->assertSee($this->link('anterior', $recente), false)
            ->assertSee($this->link('proxima', $antiga), false)
            ->assertDontSee($this->link('anterior', $antiga), false)
            ->assertDontSee($this->link('proxima', $recente), false);
    }

    #[Test]
    public function desabilita_os_botoes_nas_pontas_da_listagem(): void
    {
        $antiga = $this->criarInscricao(now()->subHours(3));
        $meio = $this->criarInscricao(now()->subHours(2));
        $recente = $this->criarInscricao(now()->subHours(1));

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', $recente))
            ->assertOk()
            ->assertSee('data-nav="anterior" aria-disabled="true"', false)
            ->assertSee($this->link('proxima', $meio), false);

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', $antiga))
            ->assertOk()
            ->assertSee('data-nav="proxima" aria-disabled="true"', false)
            ->assertSee($this->link('anterior', $meio), false);

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', $meio))
            ->assertOk()
            ->assertDontSee('aria-disabled="true"', false);
    }

    #[Test]
    public function desempata_concluido_em_identico_por_id_desc(): void
    {
        $mesmoInstante = now()->subHour();
        $primeira = $this->criarInscricao($mesmoInstante);
        $segunda = $this->criarInscricao($mesmoInstante);
        $terceira = $this->criarInscricao($mesmoInstante);
        $foraDoBloco = $this->criarInscricao(now()->subHours(2));

        // Ordem esperada: terceira, segunda, primeira (id DESC), depois $foraDoBloco.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', $segunda))
            ->assertOk()
            ->assertSee($this->link('anterior', $terceira), false)
            ->assertSee($this->link('proxima', $primeira), false)
            ->assertDontSee($this->link('proxima', $foraDoBloco), false);

        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', $terceira))
            ->assertOk()
            ->assertSee($this->link('proxima', $segunda), false)
            ->assertDontSee($this->link('anterior', $primeira), false);
    }

    #[Test]
    public function respeita_os_filtros_ativos_na_navegacao(): void
    {
        $mariaAntiga = $this->criarInscricao(now()->subHours(3), ['nome_completo' => 'Maria Antiga']);
        $joaoNoMeio = $this->criarInscricao(now()->subHours(2), ['nome_completo' => 'João do Meio']);
        $mariaNova = $this->criarInscricao(now()->subHours(1), ['nome_completo' => 'Maria Nova']);

        $filtros = ['q' => 'Maria', 'page' => '2'];

        // $mariaNova é a mais recente do conjunto filtrado: sem anterior e
        // com a mais antiga como próxima, ambas carregando o filtro.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', array_merge(['inscricao' => $mariaNova], $filtros)))
            ->assertOk()
            ->assertSee($this->link('proxima', $mariaAntiga, $filtros), false)
            ->assertSee('data-nav="anterior" aria-disabled="true"', false)
            ->assertDontSee(route('inscricoes.show', $joaoNoMeio), false);

        // Voltar e navegar mantêm o filtro e a página no contexto.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', array_merge(['inscricao' => $mariaAntiga], $filtros)))
            ->assertOk()
            ->assertSee($this->link('anterior', $mariaNova, $filtros), false)
            ->assertSee('data-nav="proxima" aria-disabled="true"', false);
    }

    #[Test]
    public function inscricao_fora_do_filtro_navega_dentro_do_conjunto_filtrado(): void
    {
        $mariaAntiga = $this->criarInscricao(now()->subHours(3), ['nome_completo' => 'Maria Antiga']);
        $mariaNova = $this->criarInscricao(now()->subHours(1), ['nome_completo' => 'Maria Nova']);
        $reprovada = $this->criarInscricao(now()->subHours(2), ['nome_completo' => 'Zuleica Reprovada']);

        $filtros = ['q' => 'Maria'];

        // Mesmo sem aparecer no resultado do filtro, a navegação encontra
        // as vizinhas dentro do conjunto filtrado.
        $this->actingAs($this->secretario)
            ->get(route('inscricoes.show', array_merge(['inscricao' => $reprovada], $filtros)))
            ->assertOk()
            ->assertSee($this->link('proxima', $mariaAntiga, $filtros), false)
            ->assertSee($this->link('anterior', $mariaNova, $filtros), false);
    }

    /**
     * @param  array<string, scalar>  $filtros
     */
    private function link(string $direcao, Inscricao $inscricao, array $filtros = []): string
    {
        $url = route('inscricoes.show', array_merge(['inscricao' => $inscricao], $filtros));

        // {{ }} escapa "&" como "&amp;" no href renderizado.
        return sprintf('data-nav="%s" href="%s"', $direcao, str_replace('&', '&amp;', $url));
    }

    /**
     * @param  array<string, scalar>  $atributos
     */
    private function criarInscricao(?\DateTimeInterface $concluidoEm, array $atributos = []): Inscricao
    {
        return Inscricao::factory()->concluida()->create($atributos + [
            'periodo_id' => $this->periodo->id,
            'concluido_em' => $concluidoEm,
        ]);
    }
}

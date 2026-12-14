<?php

namespace Tests\Feature;

use App\Models\Inscricao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NormalizarNomesCandidatosCommandTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function comando_normaliza_nomes_existentes_com_dry_run(): void
    {
        $inscricao = Inscricao::factory()->create([
            'nome_completo' => 'MARIA DA SILVA',
            'dados_etapa_2' => [
                'nome_mae' => 'ANA DE SOUZA',
                'cpf' => '12345678901',
            ],
        ]);

        $this->artisan('nomes:normalizar', ['--dry-run' => true])->assertSuccessful();

        $inscricao->refresh();
        $this->assertSame('MARIA DA SILVA', $inscricao->nome_completo);

        $this->artisan('nomes:normalizar')->assertSuccessful();

        $inscricao->refresh();
        $this->assertSame('Maria da Silva', $inscricao->nome_completo);
        $this->assertSame('Ana de Souza', $inscricao->dados_etapa_2['nome_mae'] ?? null);
        $this->assertSame('12345678901', $inscricao->dados_etapa_2['cpf'] ?? null);
    }
}

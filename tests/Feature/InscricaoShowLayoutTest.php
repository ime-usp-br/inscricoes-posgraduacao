<?php

namespace Tests\Feature;

use App\Models\Inscricao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InscricaoShowLayoutTest extends TestCase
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
    public function secretaria_show_groups_academic_data_and_collapses_secondary_candidate_data(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()->concluida()->create([
            'dados_etapa_2' => [
                'tipo' => 'nao_usp',
                'formado_graduacao_usp' => 'nao',
                'cpf' => '12345678901',
                'endereco_completo' => 'Rua do Matão, 1010',
                'campo_extra' => 'Valor extra preservado',
            ],
        ]);

        $response = $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Etapa 2 — Dados complementares')
            ->assertSee('Dados acadêmicos')
            ->assertSee('Exibir dados pessoais, contato e endereço')
            ->assertSee('Não aluno USP')
            ->assertSee('12345678901')
            ->assertSee('Campo extra')
            ->assertSee('Valor extra preservado');

        $xpath = $this->xpathForHtml($response->getContent());
        $secaoAcademica = $xpath->query('//section[@aria-labelledby="dados-academicos-candidato"]')->item(0);
        $detalhes = $xpath->query('//details[contains(., "Exibir dados pessoais, contato e endereço")]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $secaoAcademica);
        $this->assertInstanceOf(\DOMElement::class, $detalhes);
        $this->assertFalse($detalhes->hasAttribute('open'));
        $this->assertStringNotContainsString('12345678901', $secaoAcademica->textContent);
        $this->assertStringContainsString('12345678901', $detalhes->textContent);
        $this->assertStringContainsString('Valor extra preservado', $detalhes->textContent);

        $gradeAcademica = $xpath->query('//section[@aria-labelledby="dados-academicos-candidato"]/dl')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $gradeAcademica);
        $this->assertStringContainsString('md:grid-cols-2', $gradeAcademica->getAttribute('class'));
    }

    private function xpathForHtml(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }
}

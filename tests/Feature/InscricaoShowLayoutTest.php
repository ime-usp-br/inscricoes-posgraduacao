<?php

namespace Tests\Feature;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\PagamentoDisciplinaStatus;
use App\Models\Inscricao;
use App\Models\Periodo;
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
            ->assertSee('Público externo')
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

        $endereco = $xpath->query('//details//dt[normalize-space(.)="Endereço completo"]/parent::div')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $endereco);
        $this->assertStringNotContainsString('md:col-span-2', $endereco->getAttribute('class'));

        $gradeAcademica = $xpath->query('//section[@aria-labelledby="dados-academicos-candidato"]/dl')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $gradeAcademica);
        $this->assertStringContainsString('md:grid-cols-2', $gradeAcademica->getAttribute('class'));
    }

    #[Test]
    public function show_exibe_todos_os_perfis_de_candidato(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $casos = [
            [$this->criarInscricaoComPerfil('alunoUspRegular'), 'Aluno USP regular'],
            [$this->criarInscricaoComPerfil('exAlunoUspRegular'), 'Ex-aluno USP regular'],
            [$this->criarInscricaoComPerfil('publicoExterno'), 'Público externo'],
        ];

        foreach ($casos as [$inscricao, $rotulo]) {
            $this->actingAs($admin)
                ->get(route('inscricoes.show', $inscricao))
                ->assertOk()
                ->assertSee($rotulo);
        }
    }

    #[Test]
    public function show_mantem_compatibilidade_com_aluno_usp_booleano_em_inscricoes_antigas(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $alunoLegado = Inscricao::factory()->concluida()->create([
            'perfil' => null,
            'aluno_usp' => true,
            'dados_etapa_2' => ['tipo' => 'usp'],
        ]);
        $exAlunoLegado = Inscricao::factory()->concluida()->create([
            'perfil' => null,
            'aluno_usp' => false,
            'dados_etapa_2' => [
                'tipo' => 'nao_usp',
                'formado_graduacao_usp' => 'sim',
            ],
        ]);
        $externoLegado = Inscricao::factory()->concluida()->create([
            'perfil' => null,
            'aluno_usp' => false,
            'dados_etapa_2' => [
                'tipo' => 'nao_usp',
                'formado_graduacao_usp' => 'nao',
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('inscricoes.show', $alunoLegado))
            ->assertOk()
            ->assertSee('Aluno USP regular');

        $this->actingAs($admin)
            ->get(route('inscricoes.show', $exAlunoLegado))
            ->assertOk()
            ->assertSee('Ex-aluno USP regular')
            ->assertDontSee('Não aluno USP');

        $this->actingAs($admin)
            ->get(route('inscricoes.show', $externoLegado))
            ->assertOk()
            ->assertSee('Público externo')
            ->assertDontSee('Não aluno USP');
    }

    private function criarInscricaoComPerfil(string $estadoFactory): Inscricao
    {
        return Inscricao::factory()
            ->{$estadoFactory}()
            ->concluida()
            ->create([
                'dados_etapa_2' => ['tipo' => 'nao_usp', 'formado_graduacao_usp' => 'nao'],
            ]);
    }

    #[Test]
    public function academic_grid_omits_empty_external_program_and_uses_uniform_cards(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $inscricao = Inscricao::factory()->concluida()->create([
            'dados_etapa_2' => [
                'tipo' => 'nao_usp',
                'pos_graduacao_externo' => 'nao',
                'nome_programa_externo' => null,
                'formado_graduacao_usp' => 'nao',
                'curso_usp_anterior' => 'sim',
            ],
        ]);

        $response = $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertDontSee('Nome do programa externo');

        $xpath = $this->xpathForHtml($response->getContent());
        $cards = $xpath->query('//section[@aria-labelledby="dados-academicos-candidato"]/dl/div');
        $this->assertCount(4, $cards);

        foreach ($cards as $card) {
            $this->assertInstanceOf(\DOMElement::class, $card);
            $this->assertStringNotContainsString('md:col-span-2', $card->getAttribute('class'));
        }

        $inscricao->update([
            'dados_etapa_2' => array_merge($inscricao->dados_etapa_2, [
                'pos_graduacao_externo' => 'sim',
                'nome_programa_externo' => 'Programa de Pós-Graduação em Computação',
            ]),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Nome do programa externo')
            ->assertSee('Programa de Pós-Graduação em Computação');

        $xpath = $this->xpathForHtml($response->getContent());
        $cards = $xpath->query('//section[@aria-labelledby="dados-academicos-candidato"]/dl/div');
        $this->assertCount(5, $cards);

        foreach ($cards as $card) {
            $this->assertInstanceOf(\DOMElement::class, $card);
            $this->assertStringNotContainsString('md:col-span-2', $card->getAttribute('class'));
        }
    }

    #[Test]
    public function stage_one_uses_two_columns_and_avoids_breaking_email_unnecessarily(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $inscricao = Inscricao::factory()->concluida()->create([
            'aluno_usp' => true,
            'numero_usp' => '12345678',
            'email' => 'candidato.com.nome.compeso@example.com',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk();

        $xpath = $this->xpathForHtml($response->getContent());
        $grade = $xpath->query('//dl[@aria-label="Identificação do candidato"]')->item(0);
        $email = $xpath->query('//dl[@aria-label="Identificação do candidato"]//div[dt="E-mail"]/dd')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $grade);
        $this->assertInstanceOf(\DOMElement::class, $email);
        $this->assertStringContainsString('sm:grid-cols-2', $grade->getAttribute('class'));
        $this->assertStringNotContainsString('lg:grid-cols-4', $grade->getAttribute('class'));
        $this->assertStringContainsString('break-words', $email->getAttribute('class'));
        $this->assertStringNotContainsString('break-all', $email->getAttribute('class'));
    }

    #[Test]
    public function secretaria_show_displays_summary_and_a_distinct_card_for_each_discipline(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $periodo = Periodo::factory()->create(['ano' => 2027, 'semestre' => 1]);

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'periodo_id' => $periodo->id,
                'dados_etapa_2' => ['formado_graduacao_usp' => 'nao'],
                'justificativa_disciplina_obrigatoria' => 'Justificativa da obrigatória.',
                'justificativa_disciplina_opcional_1' => 'Justificativa da primeira opcional.',
                'justificativa_disciplina_opcional_2' => 'Justificativa da segunda opcional.',
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Reprovado,
                'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Reprovado,
                'pagamentos_disciplinas' => [
                    'obrigatoria' => PagamentoDisciplinaStatus::Pago->value,
                    'opcional_1' => PagamentoDisciplinaStatus::Isento->value,
                    'opcional_2' => PagamentoDisciplinaStatus::AguardandoIsencao->value,
                ],
                'pix_valor' => 214,
                'pix_quantidade_disciplinas' => 2,
                'pix_status' => 'Concluído',
                'pix_pago_em' => now(),
            ]);

        $response = $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Resumo da inscrição')
            ->assertSee('Disciplinas selecionadas')
            ->assertSee('Pagamento Pix')
            ->assertSee('2027/1')
            ->assertSee('R$ 214,00')
            ->assertSee('3 disciplina(s)');

        $xpath = $this->xpathForHtml($response->getContent());
        $cartoes = $xpath->query('//article[@data-slot]');

        $this->assertCount(3, $cartoes);

        $obrigatoria = $xpath->query('//article[@data-slot="obrigatoria"]')->item(0);
        $opcional1 = $xpath->query('//article[@data-slot="opcional_1"]')->item(0);
        $opcional2 = $xpath->query('//article[@data-slot="opcional_2"]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $obrigatoria);
        $this->assertInstanceOf(\DOMElement::class, $opcional1);
        $this->assertInstanceOf(\DOMElement::class, $opcional2);

        $this->assertStringContainsString('Disciplina obrigatória', $obrigatoria->textContent);
        $this->assertStringContainsString('Justificativa da obrigatória.', $obrigatoria->textContent);
        $this->assertStringContainsString('Pago', $obrigatoria->textContent);
        $this->assertStringContainsString('Aprovado', $obrigatoria->textContent);
        $this->assertStringContainsString('Reprovado', $obrigatoria->textContent);

        $this->assertStringContainsString('Opcional 1', $opcional1->textContent);
        $this->assertStringContainsString('Justificativa da primeira opcional.', $opcional1->textContent);
        $this->assertStringContainsString('Isento', $opcional1->textContent);
        $this->assertStringContainsString('Reprovado', $opcional1->textContent);
        $this->assertStringContainsString('Pendente', $opcional1->textContent);

        $this->assertStringContainsString('Opcional 2', $opcional2->textContent);
        $this->assertStringContainsString('Justificativa da segunda opcional.', $opcional2->textContent);
        $this->assertStringContainsString('Aguardando isenção', $opcional2->textContent);

        $badgePago = $xpath->query('//span[@data-pagamento-slot="obrigatoria"]')->item(0);
        $badgeIsento = $xpath->query('//span[@data-pagamento-slot="opcional_1"]')->item(0);
        $badgeAguardando = $xpath->query('//span[@data-pagamento-slot="opcional_2"]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $badgePago);
        $this->assertInstanceOf(\DOMElement::class, $badgeIsento);
        $this->assertInstanceOf(\DOMElement::class, $badgeAguardando);
        $this->assertSame('Pago', trim($badgePago->textContent));
        $this->assertSame('Isento', trim($badgeIsento->textContent));
        $this->assertSame('Aguardando isenção', trim($badgeAguardando->textContent));
        $this->assertStringContainsString('bg-green-100', $badgePago->getAttribute('class'));
        $this->assertStringContainsString('bg-emerald-100', $badgeIsento->getAttribute('class'));
        $this->assertStringContainsString('bg-blue-100', $badgeAguardando->getAttribute('class'));

        $linhaPagamento = $xpath->query('//article[@data-slot="obrigatoria"]//dt[normalize-space(.)="Pagamento:"]/parent::div')->item(0);
        $linhaSecretaria = $xpath->query('//article[@data-slot="obrigatoria"]//dt[normalize-space(.)="Secretaria:"]/parent::div')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $linhaPagamento);
        $this->assertInstanceOf(\DOMElement::class, $linhaSecretaria);
        $this->assertStringContainsString('items-center', $linhaPagamento->getAttribute('class'));
        $this->assertStringContainsString('justify-between', $linhaPagamento->getAttribute('class'));
        $this->assertStringContainsString('items-center', $linhaSecretaria->getAttribute('class'));
        $this->assertStringContainsString('justify-between', $linhaSecretaria->getAttribute('class'));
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

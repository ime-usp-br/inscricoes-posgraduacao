<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\PagamentoDisciplinaStatus;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InscricaoAprovacaoSecretariaTest extends TestCase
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
    public function guest_cannot_access_inscricoes_list(): void
    {
        $this->get(route('inscricoes.index'))->assertRedirect(route('login.local'));
    }

    #[Test]
    public function non_admin_cannot_access_inscricoes_list(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('inscricoes.index'))
            ->assertForbidden();
    }

    #[Test]
    public function secretario_can_access_inscricoes_list(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $this->actingAs($secretario)
            ->get(route('inscricoes.index'))
            ->assertOk();
    }

    #[Test]
    public function secretario_can_approve_discipline_in_secretaria_area(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
    }

    #[Test]
    public function secretario_cannot_access_professor_routes(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $this->actingAs($secretario)
            ->get(route('professor'))
            ->assertForbidden();
    }

    #[Test]
    public function secretario_cannot_delete_periodo(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = \App\Models\Periodo::factory()->create();

        $this->actingAs($secretario)
            ->delete(route('periodo.destroy', $periodo))
            ->assertForbidden();

        $this->assertDatabaseHas('periodos', ['id' => $periodo->id]);
    }

    #[Test]
    public function secretario_cannot_delete_disciplina_ofertada(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $disciplina = \App\Models\DisciplinaOfertada::factory()->create();

        $this->actingAs($secretario)
            ->delete(route('disciplina-ofertada.destroy', $disciplina))
            ->assertForbidden();

        $this->assertDatabaseHas('disciplinas_ofertadas', ['id' => $disciplina->id]);
    }

    #[Test]
    public function admin_can_approve_discipline_and_updates_status_when_all_approved(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $inscricao->load(['disciplinaObrigatoria', 'disciplinaOpcional1', 'disciplinaOpcional2']);

        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(InscricaoStatus::AprovadoSecretaria, $inscricao->status);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), ['disciplina' => 'opcional_1']);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), ['disciplina' => 'opcional_2']);

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::AprovadoSecretaria, $inscricao->status);
    }

    #[Test]
    public function inscricoes_index_shows_status_column(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'status' => InscricaoStatus::AprovadoSecretaria,
            ]);

        $this->actingAs($admin)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSee('Aprovada pela Secretaria')
            ->assertSee($inscricao->nome_completo);
    }

    #[Test]
    public function rejecting_one_discipline_does_not_change_general_status(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Reprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(InscricaoStatus::Inscrito, $inscricao->status);
    }

    #[Test]
    public function admin_can_toggle_between_approved_and_rejected(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create(['aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado]);

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Reprovado, $inscricao->aprovacao_obrigatoria_secretaria);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
    }

    #[Test]
    public function mixed_approval_and_rejection_is_approved_when_at_least_one_approved(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), ['disciplina' => 'obrigatoria']);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), ['disciplina' => 'opcional_1']);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), ['disciplina' => 'opcional_2']);

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::AprovadoSecretaria, $inscricao->status);
    }

    #[Test]
    public function all_rejected_disciplines_marks_as_reprovada_secretaria(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), ['disciplina' => 'obrigatoria']);

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), ['disciplina' => 'opcional_1']);

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), ['disciplina' => 'opcional_2']);

        $inscricao->refresh();
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);
    }

    #[Test]
    public function can_filter_inscricoes_by_secretaria_approval(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $periodo = Periodo::factory()->create();

        $aprovada = Inscricao::factory()->concluida()->comTresDisciplinas($periodo)->create([
            'periodo_id' => $periodo->id,
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        Inscricao::factory()->concluida()->comTresDisciplinas($periodo)->create([
            'periodo_id' => $periodo->id,
        ]);

        $this->actingAs($admin)
            ->get(route('inscricoes.index', ['aprovacao' => 'secretaria_aprovada']))
            ->assertOk()
            ->assertSee($aprovada->nome_completo);
    }

    #[Test]
    public function show_page_displays_block_and_individual_approve_buttons(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $codigo = $inscricao->disciplinaObrigatoria->codigo_completo;

        $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Aprovação pela Secretaria (1ª etapa)')
            ->assertSee('Disciplinas sem taxa')
            ->assertSee('Disciplinas com taxa')
            ->assertSee('Aprovar todas sem taxa', false)
            ->assertSee('Aprovar '.$codigo, false)
            ->assertSee('Reprovar inscrição', false);
    }

    #[Test]
    public function mixed_inscricao_disables_only_paid_block_approval_controls(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $inscricao = $this->criarInscricaoComDisciplinasETaxas(['MAT', 'MAC']);

        $response = $this->actingAs($secretario)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Aprovar todas sem taxa', false)
            ->assertSee('Aprovar todas com taxa', false);

        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($response->getContent());
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);

        $botaoSemTaxa = $xpath->query('//section[@data-grupo="sem_taxa"]//button[contains(., "Aprovar todas sem taxa")]')->item(0);
        $botaoComTaxa = $xpath->query('//section[@data-grupo="com_taxa"]//button[contains(., "Aprovar todas com taxa")]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $botaoSemTaxa);
        $this->assertInstanceOf(\DOMElement::class, $botaoComTaxa);
        $this->assertFalse($botaoSemTaxa->hasAttribute('disabled'));
        $this->assertTrue($botaoComTaxa->hasAttribute('disabled'));
    }

    #[Test]
    public function secretario_can_bulk_approve_multiple_inscricoes(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $primeira = Inscricao::factory()->concluida()->comTresDisciplinas()->create();
        $segunda = Inscricao::factory()->concluida()->comTresDisciplinas()->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-bloco-secretaria'), [
                'inscricoes' => [$primeira->id, $segunda->id],
            ])
            ->assertRedirect(route('inscricoes.index'))
            ->assertSessionHas('success');

        $primeira->refresh();
        $segunda->refresh();

        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $primeira->aprovacao_obrigatoria_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $primeira->aprovacao_opcional_1_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $primeira->aprovacao_opcional_2_secretaria);
        $this->assertSame(InscricaoStatus::AprovadoSecretaria, $primeira->status);

        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $segunda->aprovacao_obrigatoria_secretaria);
        $this->assertSame(InscricaoStatus::AprovadoSecretaria, $segunda->status);
    }

    #[Test]
    public function bulk_approve_skips_already_fully_approved_inscricoes(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $aprovada = Inscricao::factory()->concluida()->comTresDisciplinas()->create([
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'status' => InscricaoStatus::AprovadoSecretaria,
        ]);

        $pendente = Inscricao::factory()->concluida()->comTresDisciplinas()->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-bloco-secretaria'), [
                'inscricoes' => [$aprovada->id, $pendente->id],
            ])
            ->assertRedirect(route('inscricoes.index'))
            ->assertSessionHas('success');

        $pendente->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $pendente->aprovacao_obrigatoria_secretaria);
    }

    #[Test]
    public function bulk_approve_requires_at_least_one_inscricao(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-bloco-secretaria'), [])
            ->assertSessionHasErrors('inscricoes');
    }

    #[Test]
    public function inscricoes_index_shows_bulk_approve_controls(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        Inscricao::factory()->concluida()->comTresDisciplinas()->create();

        $this->actingAs($secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSee('Aprovar selecionadas', false);
    }

    #[Test]
    public function secretario_can_approve_all_non_paid_disciplines_while_paid_block_is_pending(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $inscricao = $this->criarInscricaoComDisciplinasETaxas(['MAT', 'MAP', 'MAC']);

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'grupo' => Inscricao::GRUPO_DISCIPLINAS_SEM_TAXA,
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHas('success', '2 disciplina(s) sem taxa aprovada(s) pela secretaria.');

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_opcional_1_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_2_secretaria);
    }

    #[Test]
    public function secretario_can_approve_individual_non_paid_discipline_while_other_discipline_is_unpaid(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $inscricao = $this->criarInscricaoComDisciplinasETaxas(['MAT', 'MAC']);

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHas('success');

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_1_secretaria);
    }

    #[Test]
    public function secretario_cannot_approve_paid_block_or_discipline_while_payment_is_pending(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $inscricao = $this->criarInscricaoComDisciplinasETaxas(['MAT', 'MAC', 'MAE']);

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'grupo' => Inscricao::GRUPO_DISCIPLINAS_COM_TAXA,
            ])
            ->assertSessionHasErrors('aprovacao');

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'opcional_1',
            ])
            ->assertSessionHasErrors('aprovacao');

        $inscricao->refresh();
        $this->assertNull($inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_1_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_2_secretaria);
    }

    #[Test]
    public function secretario_can_approve_all_paid_disciplines_after_payment_is_settled(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $inscricao = $this->criarInscricaoComDisciplinasETaxas(
            ['MAT', 'MAC', 'MAE'],
            PagamentoDisciplinaStatus::Pago->value
        );

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'grupo' => Inscricao::GRUPO_DISCIPLINAS_COM_TAXA,
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHas('success', '2 disciplina(s) com taxa aprovada(s) pela secretaria.');

        $inscricao->refresh();
        $this->assertNull($inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_opcional_1_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_opcional_2_secretaria);
    }

    #[Test]
    public function paid_block_waits_for_exemption_without_blocking_non_paid_block(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $inscricao = $this->criarInscricaoComDisciplinasETaxas(
            ['MAT', 'MAC'],
            PagamentoDisciplinaStatus::AguardandoIsencao->value
        );

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'grupo' => Inscricao::GRUPO_DISCIPLINAS_SEM_TAXA,
            ])
            ->assertSessionHas('success');

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'grupo' => Inscricao::GRUPO_DISCIPLINAS_COM_TAXA,
            ])
            ->assertSessionHasErrors('aprovacao');

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_1_secretaria);
    }

    #[Test]
    public function bulk_approve_processes_only_liberated_disciplines_in_mixed_inscricao(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $inscricao = $this->criarInscricaoComDisciplinasETaxas(['MAT', 'MAC']);

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-bloco-secretaria'), [
                'inscricoes' => [$inscricao->id],
            ])
            ->assertRedirect(route('inscricoes.index'))
            ->assertSessionHas('success');

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertNull($inscricao->aprovacao_opcional_1_secretaria);
    }

    #[Test]
    public function inscricoes_mais_antigas_com_mesmo_email_recebem_tag_duplicata(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $email = 'candidato.duplicado@example.com';
        $periodo = Periodo::factory()->create();

        $antiga = Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Inscrição Antiga',
            'email' => $email,
        ]);

        $recente = Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Inscrição Recente',
            'email' => strtoupper($email),
        ]);

        $this->assertTrue($antiga->ehDuplicataPorEmail());
        $this->assertFalse($recente->ehDuplicataPorEmail());

        $this->actingAs($admin)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSee('Duplicata')
            ->assertSee($antiga->nome_completo)
            ->assertSee($recente->nome_completo);
    }

    #[Test]
    public function secretario_can_reject_inscription_with_justification(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Documentação incompatível com o edital.',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Reprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);
        $this->assertSame('Documentação incompatível com o edital.', $inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function rejecting_inscription_without_justification_keeps_field_null(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao))
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function rejecting_inscription_with_blank_justification_stores_null(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => "   \n  ",
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function approving_inscription_clears_rejection_justification(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Reprovar por inconsistência.',
            ]);

        $inscricao->refresh();
        $this->assertSame('Reprovar por inconsistência.', $inscricao->justificativa_reprovacao_secretaria);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao))
            ->assertRedirect(route('inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function bulk_approve_clears_rejection_justification(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Reprovar por inconsistência.',
            ]);

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-bloco-secretaria'), [
                'inscricoes' => [$inscricao->id],
            ])
            ->assertRedirect(route('inscricoes.index'));

        $inscricao->refresh();
        $this->assertSame(AprovacaoSecretariaDisciplina::Aprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function bulk_approve_does_not_set_justification_on_pending_inscricoes(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.aprovar-bloco-secretaria'), [
                'inscricoes' => [$inscricao->id],
            ])
            ->assertRedirect(route('inscricoes.index'));

        $inscricao->refresh();
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function professor_cannot_reject_inscription_via_secretaria_route(): void
    {
        $professor = User::factory()->create();
        $professor->assignRole('Professor');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($professor)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Tentativa indevida.',
            ])
            ->assertForbidden();

        $inscricao->refresh();
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function professor_rejection_does_not_write_secretaria_justification(): void
    {
        $professor = User::factory()->create();
        $professor->assignRole('Professor');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);

        $inscricao->disciplinaObrigatoria?->update(['professor_email' => $professor->email]);

        $this->actingAs($professor)
            ->post(route('professor.inscricoes.reprovar', $inscricao), [
                'disciplina' => 'obrigatoria',
                'justificativa' => 'Não deve ser gravada pela secretaria.',
            ])
            ->assertRedirect(route('professor.inscricoes.show', $inscricao));

        $inscricao->refresh();
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function show_page_displays_secretaria_rejection_justification(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Motivo registrado para conferência.',
            ]);

        $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Motivo da reprovação')
            ->assertSee('Motivo registrado para conferência.');
    }

    #[Test]
    public function reject_justification_must_not_exceed_max_length(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => str_repeat('a', 5001),
            ])
            ->assertSessionHasErrors('justificativa');

        $inscricao->refresh();
        $this->assertNotSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
    }

    #[Test]
    public function show_page_offers_edit_rejection_button_after_rejection(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($admin)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Motivo inicial.',
            ]);

        $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Editar reprovação')
            ->assertSee('Salvar justificativa')
            ->assertSee('Motivo inicial.')
            ->assertDontSee('Reprovar inscrição');
    }

    #[Test]
    public function secretario_can_update_rejection_justification(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Motivo inicial.',
            ]);

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Motivo revisado.',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHas('success', 'Reprovação atualizada pela secretaria.');

        $inscricao->refresh();
        $this->assertSame('Motivo revisado.', $inscricao->justificativa_reprovacao_secretaria);
        $this->assertSame(AprovacaoSecretariaDisciplina::Reprovado, $inscricao->aprovacao_obrigatoria_secretaria);
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);
    }

    #[Test]
    public function secretario_can_clear_rejection_justification_when_editing(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas()
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => 'Motivo inicial.',
            ]);

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'justificativa' => '',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHas('success', 'Reprovação atualizada pela secretaria.');

        $inscricao->refresh();
        $this->assertNull($inscricao->justificativa_reprovacao_secretaria);
        $this->assertSame(InscricaoStatus::ReprovadoSecretaria, $inscricao->status);
    }

    /**
     * @param  list<string>  $departamentos
     */
    private function criarInscricaoComDisciplinasETaxas(
        array $departamentos,
        string $statusPagamento = PagamentoDisciplinaStatus::Pendente->value,
    ): Inscricao {
        $periodo = Periodo::factory()->create();
        $disciplinas = [];
        $pagamentos = [];

        foreach ($departamentos as $indice => $departamento) {
            $slot = Inscricao::SLOTS_DISCIPLINA[$indice];
            $disciplina = DisciplinaOfertada::factory()->create([
                'periodo_id' => $periodo->id,
                'departamento' => $departamento,
            ]);
            $disciplinas[$slot] = $disciplina;

            if (Inscricao::departamentoRequerPagamento($disciplina)) {
                $pagamentos[$slot] = $statusPagamento;
            }
        }

        return Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'aluno_usp' => false,
            'dados_etapa_2' => ['formado_graduacao_usp' => 'nao'],
            'disciplina_obrigatoria_id' => $disciplinas['obrigatoria']->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa da obrigatória.',
            'disciplina_opcional_1_id' => ($disciplinas['opcional_1'] ?? null)?->id,
            'justificativa_disciplina_opcional_1' => isset($disciplinas['opcional_1']) ? 'Justificativa da opcional 1.' : null,
            'disciplina_opcional_2_id' => ($disciplinas['opcional_2'] ?? null)?->id,
            'justificativa_disciplina_opcional_2' => isset($disciplinas['opcional_2']) ? 'Justificativa da opcional 2.' : null,
            'pagamentos_disciplinas' => $pagamentos === [] ? null : $pagamentos,
        ]);
    }
}

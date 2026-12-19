<?php

namespace Tests\Feature;

use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\PerfilCandidato;
use App\Enums\PeriodoStatus;
use App\Enums\PeriodoTipo;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Services\ReplicadoDisciplinaOfertadaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PeriodoEtapasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function cadastro_de_periodo_exige_as_oito_datas_das_etapas(): void
    {
        $secretario = $this->usuarioComRole('Secretario');

        $this->actingAs($secretario)
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular->value,
            ])
            ->assertSessionHasErrors([
                'data_inicio_inscricao',
                'data_fim_inscricao',
                'data_inicio_analise_secretaria',
                'data_fim_analise_secretaria',
                'data_inicio_analise_professor',
                'data_fim_analise_professor',
                'data_inicio_aceite',
                'data_fim_aceite',
            ]);

        $this->assertDatabaseCount('periodos', 0);
    }

    #[Test]
    public function cadastro_de_periodo_rejeita_datas_fora_da_ordem_das_etapas(): void
    {
        $secretario = $this->usuarioComRole('Secretario');

        $this->actingAs($secretario)
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular->value,
                'data_inicio_inscricao' => '2026-06-01',
                'data_fim_inscricao' => '2026-06-10',
                'data_inicio_analise_secretaria' => '2026-05-31',
                'data_fim_analise_secretaria' => '2026-06-20',
                'data_inicio_analise_professor' => '2026-06-11',
                'data_fim_analise_professor' => '2026-06-20',
                'data_inicio_aceite' => '2026-06-21',
                'data_fim_aceite' => '2026-06-30',
            ])
            ->assertSessionHasErrors('data_inicio_analise_secretaria');

        $this->assertDatabaseCount('periodos', 0);
    }

    #[Test]
    public function cadastro_de_periodo_rejeita_datas_da_analise_dos_professores_fora_da_ordem(): void
    {
        $secretario = $this->usuarioComRole('Secretario');

        $this->actingAs($secretario)
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular->value,
                'data_inicio_inscricao' => '2026-06-01',
                'data_fim_inscricao' => '2026-06-10',
                'data_inicio_analise_secretaria' => '2026-06-11',
                'data_fim_analise_secretaria' => '2026-06-20',
                'data_inicio_analise_professor' => '2026-05-31',
                'data_fim_analise_professor' => '2026-06-20',
                'data_inicio_aceite' => '2026-06-21',
                'data_fim_aceite' => '2026-06-30',
            ])
            ->assertSessionHasErrors('data_inicio_analise_professor');

        $this->assertDatabaseCount('periodos', 0);
    }

    #[Test]
    public function cadastro_de_periodo_rejeita_fim_da_analise_antes_do_fim_das_inscricoes(): void
    {
        $secretario = $this->usuarioComRole('Secretario');

        $this->actingAs($secretario)
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular->value,
                'data_inicio_inscricao' => '2026-06-01',
                'data_fim_inscricao' => '2026-06-30',
                'data_inicio_analise_secretaria' => '2026-06-01',
                'data_fim_analise_secretaria' => '2026-06-20',
                'data_inicio_analise_professor' => '2026-06-01',
                'data_fim_analise_professor' => '2026-06-20',
                'data_inicio_aceite' => '2026-06-21',
                'data_fim_aceite' => '2026-07-31',
            ])
            ->assertSessionHasErrors([
                'data_fim_analise_secretaria',
                'data_fim_analise_professor',
            ]);

        $this->assertDatabaseCount('periodos', 0);
    }

    #[Test]
    public function periodo_permite_sobreposicao_entre_as_etapas_e_entre_as_analises(): void
    {
        $secretario = $this->usuarioComRole('Secretario');
        $this->mockReplicadoSemDisciplinas();

        $this->actingAs($secretario)
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular->value,
                'data_inicio_inscricao' => '2026-06-01',
                'data_fim_inscricao' => '2026-06-30',
                'data_inicio_analise_secretaria' => '2026-06-15',
                'data_fim_analise_secretaria' => '2026-07-31',
                'data_inicio_analise_professor' => '2026-07-10',
                'data_fim_analise_professor' => '2026-08-20',
                'data_inicio_aceite' => '2026-07-20',
                'data_fim_aceite' => '2026-08-31',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $periodo = Periodo::query()->firstOrFail();

        $this->assertSame('2026-06-01 00:00:00', $periodo->getRawOriginal('data_inicio_inscricao'));
        $this->assertSame('2026-06-30 23:59:59', $periodo->getRawOriginal('data_fim_inscricao'));
        $this->assertSame('2026-06-15 00:00:00', $periodo->getRawOriginal('data_inicio_analise_secretaria'));
        $this->assertSame('2026-07-31 23:59:59', $periodo->getRawOriginal('data_fim_analise_secretaria'));
        $this->assertSame('2026-07-10 00:00:00', $periodo->getRawOriginal('data_inicio_analise_professor'));
        $this->assertSame('2026-08-20 23:59:59', $periodo->getRawOriginal('data_fim_analise_professor'));
        $this->assertSame('2026-07-20 00:00:00', $periodo->getRawOriginal('data_inicio_aceite'));
        $this->assertSame('2026-08-31 23:59:59', $periodo->getRawOriginal('data_fim_aceite'));
    }

    #[Test]
    public function cadastro_de_periodo_rejeita_sobreposicao_de_analises_com_outro_periodo(): void
    {
        $secretario = $this->usuarioComRole('Secretario');

        Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 1,
            'tipo' => PeriodoTipo::Regular,
            'data_inicio_inscricao' => '2026-01-01',
            'data_fim_inscricao' => '2026-01-31',
            'data_inicio_analise_secretaria' => '2026-03-01',
            'data_fim_analise_secretaria' => '2026-03-31',
            'data_inicio_analise_professor' => '2026-04-01',
            'data_fim_analise_professor' => '2026-04-30',
            'data_inicio_aceite' => '2026-05-01',
            'data_fim_aceite' => '2026-05-31',
        ]);

        $this->actingAs($secretario)
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Verao->value,
                'data_inicio_inscricao' => '2026-02-01',
                'data_fim_inscricao' => '2026-02-28',
                'data_inicio_analise_secretaria' => '2026-03-15',
                'data_fim_analise_secretaria' => '2026-04-15',
                'data_inicio_analise_professor' => '2026-05-01',
                'data_fim_analise_professor' => '2026-05-31',
                'data_inicio_aceite' => '2026-06-01',
                'data_fim_aceite' => '2026-06-30',
            ])
            ->assertSessionHasErrors([
                'data_inicio_analise_secretaria',
                'data_inicio_analise_professor',
            ]);

        $this->assertDatabaseCount('periodos', 1);
    }

    #[Test]
    public function cadastro_de_periodo_rejeita_sobreposicao_cruzada_entre_analises_de_periodos(): void
    {
        $secretario = $this->usuarioComRole('Secretario');

        Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 1,
            'tipo' => PeriodoTipo::Regular,
            'data_inicio_inscricao' => '2026-01-01',
            'data_fim_inscricao' => '2026-01-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-08-01',
            'data_fim_analise_professor' => '2026-08-31',
            'data_inicio_aceite' => '2026-09-01',
            'data_fim_aceite' => '2026-09-30',
        ]);

        $this->actingAs($secretario)
            ->from(route('periodo.create'))
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Verao->value,
                'data_inicio_inscricao' => '2026-02-01',
                'data_fim_inscricao' => '2026-02-28',
                'data_inicio_analise_secretaria' => '2026-07-01',
                'data_fim_analise_secretaria' => '2026-07-31',
                'data_inicio_analise_professor' => '2026-06-15',
                'data_fim_analise_professor' => '2026-06-20',
                'data_inicio_aceite' => '2026-09-01',
                'data_fim_aceite' => '2026-09-30',
            ])
            ->assertSessionHasErrors([
                'data_inicio_analise_secretaria',
                'data_inicio_analise_professor',
            ]);

        $this->assertDatabaseCount('periodos', 1);
    }

    #[Test]
    public function cadastro_de_periodo_permite_analises_sequenciais_entre_periodos(): void
    {
        $secretario = $this->usuarioComRole('Secretario');
        $this->mockReplicadoSemDisciplinas();

        Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 1,
            'tipo' => PeriodoTipo::Regular,
            'data_inicio_inscricao' => '2026-01-01',
            'data_fim_inscricao' => '2026-01-31',
            'data_inicio_analise_secretaria' => '2026-03-01',
            'data_fim_analise_secretaria' => '2026-03-31',
            'data_inicio_analise_professor' => '2026-04-01',
            'data_fim_analise_professor' => '2026-04-30',
            'data_inicio_aceite' => '2026-05-01',
            'data_fim_aceite' => '2026-05-31',
        ]);

        $this->actingAs($secretario)
            ->post(route('periodo.salvar'), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Verao->value,
                'data_inicio_inscricao' => '2026-02-01',
                'data_fim_inscricao' => '2026-02-28',
                'data_inicio_analise_secretaria' => '2026-05-01',
                'data_fim_analise_secretaria' => '2026-05-31',
                'data_inicio_analise_professor' => '2026-05-01',
                'data_fim_analise_professor' => '2026-05-31',
                'data_inicio_aceite' => '2026-06-01',
                'data_fim_aceite' => '2026-06-30',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('periodos', 2);
    }

    #[Test]
    public function atualizacao_de_periodo_nao_conflita_com_as_proprias_janelas_de_analise(): void
    {
        $secretario = $this->usuarioComRole('Secretario');

        $periodo = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 1,
            'tipo' => PeriodoTipo::Regular,
            'nome' => 'Original',
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-07-01',
            'data_fim_analise_professor' => '2026-07-31',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);

        $this->actingAs($secretario)
            ->put(route('periodo.update', $periodo), [
                'ano' => 2026,
                'semestre' => 1,
                'tipo' => PeriodoTipo::Regular->value,
                'nome' => 'Atualizado',
                'data_inicio_inscricao' => '2026-05-01',
                'data_fim_inscricao' => '2026-05-31',
                'data_inicio_analise_secretaria' => '2026-06-01',
                'data_fim_analise_secretaria' => '2026-06-30',
                'data_inicio_analise_professor' => '2026-07-01',
                'data_fim_analise_professor' => '2026-07-31',
                'data_inicio_aceite' => '2026-08-01',
                'data_fim_aceite' => '2026-08-31',
            ])
            ->assertRedirect(route('periodo.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Atualizado', $periodo->refresh()->nome);
    }

    #[Test]
    public function listagem_de_periodos_exibe_as_janelas_e_badges_de_status(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $inscricoes = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 1,
            'data_inicio_inscricao' => '2026-06-01',
            'data_fim_inscricao' => '2026-06-30',
            'data_inicio_analise_secretaria' => '2026-07-01',
            'data_fim_analise_secretaria' => '2026-07-31',
            'data_inicio_analise_professor' => '2026-07-10',
            'data_fim_analise_professor' => '2026-08-15',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);
        $analise = Periodo::factory()->create([
            'ano' => 2026,
            'semestre' => 2,
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-06-01',
            'data_fim_analise_professor' => '2026-06-30',
            'data_inicio_aceite' => '2026-07-01',
            'data_fim_aceite' => '2026-07-31',
        ]);
        $aceite = Periodo::factory()->create([
            'ano' => 2025,
            'semestre' => 1,
            'data_inicio_inscricao' => '2026-04-01',
            'data_fim_inscricao' => '2026-04-30',
            'data_inicio_analise_secretaria' => '2026-05-01',
            'data_fim_analise_secretaria' => '2026-05-31',
            'data_inicio_analise_professor' => '2026-05-01',
            'data_fim_analise_professor' => '2026-05-31',
            'data_inicio_aceite' => '2026-06-01',
            'data_fim_aceite' => '2026-06-30',
        ]);
        $fechado = Periodo::factory()->create([
            'ano' => 2024,
            'semestre' => 1,
            'data_inicio_inscricao' => '2024-01-01',
            'data_fim_inscricao' => '2024-01-31',
            'data_inicio_analise_secretaria' => '2024-02-01',
            'data_fim_analise_secretaria' => '2024-02-29',
            'data_inicio_analise_professor' => '2024-02-01',
            'data_fim_analise_professor' => '2024-02-29',
            'data_inicio_aceite' => '2024-03-01',
            'data_fim_aceite' => '2024-03-31',
        ]);

        $this->assertSame(PeriodoStatus::Inscricoes, $inscricoes->status);
        $this->assertSame(PeriodoStatus::Analise, $analise->status);
        $this->assertSame(PeriodoStatus::Aceite, $aceite->status);
        $this->assertSame(PeriodoStatus::Fechado, $fechado->status);

        $secretario = $this->usuarioComRole('Secretario');

        $this->actingAs($secretario)
            ->get(route('periodo.index'))
            ->assertOk()
            ->assertSeeText('Inscrições')
            ->assertSeeText('Secretaria')
            ->assertSeeText('Professores')
            ->assertSeeText('Aceite')
            ->assertSeeText('Fechado')
            ->assertSeeText('01/06/2026')
            ->assertSeeText('30/06/2026')
            ->assertSeeText('01/07/2026')
            ->assertSeeText('31/07/2026')
            ->assertSeeText('10/07/2026')
            ->assertSeeText('15/08/2026')
            ->assertSeeText('01/08/2026')
            ->assertSeeText('31/08/2026');
    }

    #[Test]
    public function inscricao_fica_bloqueada_fora_da_janela_de_inscricoes_com_analise_aberta(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-06-01',
            'data_fim_analise_professor' => '2026-06-30',
            'data_inicio_aceite' => '2026-07-01',
            'data_fim_aceite' => '2026-07-31',
        ]);

        $this->assertTrue($periodo->analiseSecretariaAberta());
        $this->assertTrue($periodo->analiseProfessorAberta());
        $this->assertFalse($periodo->inscricoesAbertas());

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeText('Fora do Periodo de inscrições');

        $this->post(route('inscricao.etapa1'), [
            'nome_completo' => 'Maria da Silva',
            'email' => 'maria@example.com',
            'perfil' => PerfilCandidato::PublicoExterno->value,
        ])->assertRedirect(route('home'))
            ->assertSessionHasErrors('periodo');

        $this->assertDatabaseCount('inscricaos', 0);
    }

    #[Test]
    public function professor_nao_analisa_fora_do_periodo_de_analise(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-06-01',
            'data_fim_inscricao' => '2026-06-30',
            'data_inicio_analise_secretaria' => '2026-07-01',
            'data_fim_analise_secretaria' => '2026-07-31',
            'data_inicio_analise_professor' => '2026-07-01',
            'data_fim_analise_professor' => '2026-07-31',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);

        $professor = User::factory()->create(['email' => 'professor@ime.usp.br']);
        $professor->assignRole('Professor');

        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Disciplina Atual',
            'professor_email' => $professor->email,
        ]);

        $inscricao = Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Candidato Atual',
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        $this->assertTrue($periodo->inscricoesAbertas());
        $this->assertFalse($periodo->analiseSecretariaAberta());
        $this->assertFalse($periodo->analiseProfessorAberta());

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.index'))
            ->assertOk()
            ->assertSeeText('Nenhum período de análise está ativo no momento.')
            ->assertDontSee('Candidato Atual');

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.show', $inscricao))
            ->assertNotFound();

        $this->actingAs($professor)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertNotFound();

        $this->assertNull($inscricao->refresh()->aprovacao_obrigatoria_professor);
    }

    #[Test]
    public function secretaria_nao_aprova_fora_do_periodo_de_analise(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-06-01',
            'data_fim_inscricao' => '2026-06-30',
            'data_inicio_analise_secretaria' => '2026-07-01',
            'data_fim_analise_secretaria' => '2026-07-31',
            'data_inicio_analise_professor' => '2026-07-01',
            'data_fim_analise_professor' => '2026-07-31',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);

        $secretario = $this->usuarioComRole('Secretario');
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create();

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHasErrors('aprovacao');

        $this->assertNull($inscricao->refresh()->aprovacao_obrigatoria_secretaria);
    }

    #[Test]
    public function periodos_de_analise_sobrepostos_mantem_ativos_independentes_por_perfil(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-20',
            'data_inicio_analise_professor' => '2026-06-10',
            'data_fim_analise_professor' => '2026-06-30',
            'data_inicio_aceite' => '2026-07-01',
            'data_fim_aceite' => '2026-07-31',
        ]);

        $this->assertTrue($periodo->analiseSecretariaAberta());
        $this->assertTrue($periodo->analiseProfessorAberta());
        $this->assertSame(PeriodoStatus::Analise, $periodo->statusAtual());
        $this->assertTrue($periodo->is(Periodo::ativoParaAnaliseSecretaria()));
        $this->assertTrue($periodo->is(Periodo::ativoParaAnaliseProfessor()));

        Carbon::setTestNow(Carbon::create(2026, 6, 25, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $this->assertFalse($periodo->analiseSecretariaAberta());
        $this->assertTrue($periodo->analiseProfessorAberta());
        $this->assertSame(PeriodoStatus::Analise, $periodo->statusAtual());
        $this->assertNull(Periodo::ativoParaAnaliseSecretaria());
        $this->assertTrue($periodo->is(Periodo::ativoParaAnaliseProfessor()));
    }

    #[Test]
    public function professor_nao_analisa_durante_apenas_o_periodo_de_analise_da_secretaria(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-07-01',
            'data_fim_analise_professor' => '2026-07-31',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);

        $professor = User::factory()->create(['email' => 'professor@ime.usp.br']);
        $professor->assignRole('Professor');

        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Disciplina Atual',
            'professor_email' => $professor->email,
        ]);

        $inscricao = Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Candidato Atual',
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        $this->assertTrue($periodo->analiseSecretariaAberta());
        $this->assertFalse($periodo->analiseProfessorAberta());
        $this->assertSame(PeriodoStatus::Analise, $periodo->status);

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.index'))
            ->assertOk()
            ->assertSeeText('Nenhum período de análise está ativo no momento.')
            ->assertDontSee('Candidato Atual');

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.show', $inscricao))
            ->assertNotFound();

        $this->actingAs($professor)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertNotFound();

        $this->actingAs($professor)
            ->post(route('professor.inscricoes.reprovar', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertNotFound();

        $inscricao->refresh();
        $this->assertNull($inscricao->aprovacao_obrigatoria_professor);
    }

    #[Test]
    public function professor_analisa_durante_seu_periodo_mesmo_com_analise_da_secretaria_encerrada(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-10',
            'data_inicio_analise_professor' => '2026-06-11',
            'data_fim_analise_professor' => '2026-06-30',
            'data_inicio_aceite' => '2026-07-01',
            'data_fim_aceite' => '2026-07-31',
        ]);

        $professor = User::factory()->create(['email' => 'professor@ime.usp.br']);
        $professor->assignRole('Professor');

        $disciplina = DisciplinaOfertada::factory()->create([
            'periodo_id' => $periodo->id,
            'departamento' => 'MAT',
            'codigo' => '0101',
            'nome' => 'Disciplina Atual',
            'professor_email' => $professor->email,
        ]);

        $inscricao = Inscricao::factory()->concluida()->create([
            'periodo_id' => $periodo->id,
            'nome_completo' => 'Candidato Atual',
            'disciplina_obrigatoria_id' => $disciplina->id,
            'justificativa_disciplina_obrigatoria' => 'Justificativa.',
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
        ]);

        $this->assertFalse($periodo->analiseSecretariaAberta());
        $this->assertTrue($periodo->analiseProfessorAberta());
        $this->assertSame(PeriodoStatus::Analise, $periodo->status);

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.index'))
            ->assertOk()
            ->assertSee('Candidato Atual');

        $this->actingAs($professor)
            ->get(route('professor.inscricoes.show', $inscricao))
            ->assertOk();

        $this->actingAs($professor)
            ->post(route('professor.inscricoes.aprovar', $inscricao), ['disciplina' => 'obrigatoria'])
            ->assertRedirect(route('professor.inscricoes.show', $inscricao))
            ->assertSessionHas('success');

        $this->assertSame(
            AprovacaoProfessorDisciplina::Aprovado,
            $inscricao->refresh()->aprovacao_obrigatoria_professor,
        );
    }

    #[Test]
    public function secretaria_nao_aprova_nem_reprova_durante_apenas_o_periodo_de_analise_dos_professores(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-07-01',
            'data_fim_analise_secretaria' => '2026-07-31',
            'data_inicio_analise_professor' => '2026-06-01',
            'data_fim_analise_professor' => '2026-06-30',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);

        $secretario = $this->usuarioComRole('Secretario');
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create();

        $this->assertFalse($periodo->analiseSecretariaAberta());
        $this->assertTrue($periodo->analiseProfessorAberta());
        $this->assertSame(PeriodoStatus::Analise, $periodo->status);

        $this->actingAs($secretario)
            ->get(route('inscricoes.index'))
            ->assertOk()
            ->assertSeeText('As aprovações pela Secretaria estão disponíveis somente durante o período de análise da Secretaria.');

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHasErrors('aprovacao');

        $this->actingAs($secretario)
            ->post(route('inscricoes.reprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHasErrors('aprovacao');

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-bloco-secretaria'), [
                'inscricoes' => [$inscricao->id],
            ])
            ->assertRedirect(route('inscricoes.index'))
            ->assertSessionHasErrors('aprovacao');

        $inscricao->refresh();
        $this->assertNull($inscricao->aprovacao_obrigatoria_secretaria);
    }

    #[Test]
    public function secretaria_aprova_durante_seu_periodo_mesmo_com_analise_dos_professores_futura(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 12, 0, 0, Periodo::BRASILIA_TIMEZONE));

        $periodo = Periodo::factory()->create([
            'data_inicio_inscricao' => '2026-05-01',
            'data_fim_inscricao' => '2026-05-31',
            'data_inicio_analise_secretaria' => '2026-06-01',
            'data_fim_analise_secretaria' => '2026-06-30',
            'data_inicio_analise_professor' => '2026-07-01',
            'data_fim_analise_professor' => '2026-07-31',
            'data_inicio_aceite' => '2026-08-01',
            'data_fim_aceite' => '2026-08-31',
        ]);

        $secretario = $this->usuarioComRole('Secretario');
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create();

        $this->assertTrue($periodo->analiseSecretariaAberta());
        $this->assertFalse($periodo->analiseProfessorAberta());
        $this->assertSame(PeriodoStatus::Analise, $periodo->status);

        $this->actingAs($secretario)
            ->post(route('inscricoes.aprovar-secretaria', $inscricao), [
                'disciplina' => 'obrigatoria',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHas('success');

        $this->assertSame(
            AprovacaoSecretariaDisciplina::Aprovado,
            $inscricao->refresh()->aprovacao_obrigatoria_secretaria,
        );
    }

    private function mockReplicadoSemDisciplinas(): void
    {
        $service = $this->mock(ReplicadoDisciplinaOfertadaService::class);
        $service->shouldReceive('importarParaPeriodo')->andReturn(0);
        $service->shouldReceive('resumoUltimaImportacao')->andReturn([
            'atribuidas' => 0,
            'multiplos_ministrantes' => 0,
            'sem_ministrantes' => 0,
            'sem_email' => 0,
            'manuais_preservadas' => 0,
            'sincronizacao_falhou' => false,
        ]);
    }

    private function usuarioComRole(string $role): User
    {
        $usuario = User::factory()->create();
        $usuario->assignRole($role);

        return $usuario;
    }
}

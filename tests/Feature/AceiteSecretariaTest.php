<?php

namespace Tests\Feature;

use App\Enums\AceiteInscricaoStatus;
use App\Enums\AprovacaoProfessorDisciplina;
use App\Enums\AprovacaoSecretariaDisciplina;
use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use App\Models\Periodo;
use App\Models\User;
use App\Services\AceiteInscricaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AceiteSecretariaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'aceite.habilitado' => true,
            'aceite.envio_automatico' => true,
        ]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Secretario', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Professor', 'guard_name' => 'web']);
    }

    #[Test]
    public function card_e_tela_de_aceites_ficam_disponiveis_para_secretaria(): void
    {
        Periodo::factory()->create();

        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $this->actingAs($secretario)
            ->get(route('secretaria'))
            ->assertOk()
            ->assertSee('Aceites de disciplinas')
            ->assertSee('Gerar relatório')
            ->assertSee(route('secretaria.aceites.relatorio'), false)
            ->assertDontSee('Sincronizar notificações')
            ->assertDontSee('sincronizar=1', false);

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index'))
            ->assertOk()
            ->assertSee('Aceites de disciplinas')
            ->assertSee('Reenviar convites pendentes')
            ->assertSee('Exportar XLSX')
            ->assertDontSee('Sincronizar notificações')
            ->assertDontSee('Reprocessar envios pendentes');
    }

    #[Test]
    public function admin_ve_acao_de_reprocessar_envios_pendentes_e_secretario_nao_pode_executar(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');
        $periodo = Periodo::factory()->create();

        $this->actingAs($admin)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSee('Reprocessar envios pendentes')
            ->assertSee(route('secretaria.aceites.reprocessar'), false)
            ->assertDontSee('Sincronizar notificações');

        $this->actingAs($secretario)
            ->post(route('secretaria.aceites.reprocessar'), ['periodo_id' => $periodo->id])
            ->assertForbidden();
    }

    #[Test]
    public function tela_de_aceites_usa_rotulo_completo_do_periodo(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->verao()->create([
            'ano' => 2027,
            'semestre' => 1,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);
        app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSee('2027/1 — Verão');
    }

    #[Test]
    public function tela_de_aceites_agrupa_acoes_no_menu_e_modais_para_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->actingAs($admin)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSee('Abrir aceite')
            ->assertSee('Copiar link')
            ->assertSee('Reenviar e-mail')
            ->assertSee('Reabrir aceite')
            ->assertSee('Cancelar convite')
            ->assertSee('Confirmar reabertura')
            ->assertSee('Confirmar cancelamento')
            ->assertSee(route('secretaria.aceites.reabrir', $aceite), false)
            ->assertSee(route('secretaria.aceites.cancelar', $aceite), false)
            ->assertSee('name="novo_prazo"', false)
            ->assertDontSee('w-64', false);
    }

    #[Test]
    public function tela_de_aceites_oculta_acoes_administrativas_para_secretaria(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertSee('Abrir aceite')
            ->assertSee('Copiar link')
            ->assertSee('Reenviar e-mail')
            ->assertDontSee('Reabrir aceite')
            ->assertDontSee('Cancelar convite')
            ->assertDontSee(route('secretaria.aceites.reabrir', $aceite), false)
            ->assertDontSee(route('secretaria.aceites.cancelar', $aceite), false);
    }

    #[Test]
    public function detalhe_da_inscricao_agrupa_acoes_do_aceite_para_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->actingAs($admin)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Ações')
            ->assertSee('Abrir aceite')
            ->assertSee('Copiar link')
            ->assertSee('Reenviar e-mail')
            ->assertSee('Reabrir aceite')
            ->assertSee('Cancelar convite')
            ->assertSee('Confirmar reabertura')
            ->assertSee('Confirmar cancelamento')
            ->assertSee(route('secretaria.aceites.reabrir', $aceite), false)
            ->assertSee(route('secretaria.aceites.cancelar', $aceite), false)
            ->assertSee('name="novo_prazo"', false)
            ->assertDontSee('Abrir link do aceite');
    }

    #[Test]
    public function detalhe_da_inscricao_oculta_acoes_administrativas_para_secretaria(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->actingAs($secretario)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertSee('Abrir aceite')
            ->assertSee('Copiar link')
            ->assertSee('Reenviar e-mail')
            ->assertDontSee('Reabrir aceite')
            ->assertDontSee('Cancelar convite')
            ->assertDontSee(route('secretaria.aceites.reabrir', $aceite), false)
            ->assertDontSee(route('secretaria.aceites.cancelar', $aceite), false);
    }

    #[Test]
    public function detalhe_reabre_modal_individual_com_valores_preservados_em_erro_de_validacao(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);

        $this->actingAs($admin)
            ->from(route('inscricoes.show', $inscricao))
            ->post(route('secretaria.aceites.reabrir', $aceite), [
                'novo_prazo' => '2020-01-01',
                'motivo' => 'Motivo detalhe',
            ])
            ->assertRedirect(route('inscricoes.show', $inscricao))
            ->assertSessionHasErrors('novo_prazo', null, 'reabrir-aceite-'.$aceite->id);

        $response = $this->actingAs($admin)->get(route('inscricoes.show', $inscricao));

        $response->assertOk();
        $response->assertSeeInOrder([
            "x-on:open-modal.window=\"\$event.detail == 'reabrir-aceite-{$aceite->id}' ? show = true : null\"",
            'style="display: block;"',
        ], false);
        $response->assertSee('value="2020-01-01"', false);
        $response->assertSee('value="Motivo detalhe"', false);
    }

    #[Test]
    public function menu_de_acoes_nao_e_exibido_quando_nao_ha_acoes_disponiveis(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);
        AceiteInscricao::factory()->paraInscricao($inscricao)->create([
            'status' => AceiteInscricaoStatus::Cancelado,
            'prazo_aceite_em' => null,
        ]);

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertOk()
            ->assertDontSee('aria-haspopup="menu"', false)
            ->assertDontSee('Abrir aceite');

        $this->actingAs($secretario)
            ->get(route('inscricoes.show', $inscricao))
            ->assertOk()
            ->assertDontSee('Ações')
            ->assertDontSee('Abrir aceite');
    }

    #[Test]
    public function professor_nao_acessa_tela_de_aceites(): void
    {
        $professor = User::factory()->create();
        $professor->assignRole('Professor');

        $this->actingAs($professor)
            ->get(route('secretaria.aceites.index'))
            ->assertForbidden();
    }

    #[Test]
    public function feature_flag_desligada_esconde_card_e_bloqueia_tela(): void
    {
        config(['aceite.habilitado' => false]);

        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $this->actingAs($secretario)
            ->get(route('secretaria'))
            ->assertOk()
            ->assertDontSee('Aceites de disciplinas');

        $this->actingAs($secretario)
            ->get(route('secretaria.aceites.index'))
            ->assertNotFound();
    }

    #[Test]
    public function sincronizacao_cria_convites_e_e_idempotente(): void
    {
        Queue::fake();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $periodo = Periodo::factory()->create();
        $inscricoes = [
            $this->criarInscricaoAprovada($periodo),
            $this->criarInscricaoAprovada($periodo),
        ];

        $this->actingAs($admin)
            ->post(route('secretaria.aceites.reprocessar'), ['periodo_id' => $periodo->id])
            ->assertRedirect(route('secretaria.aceites.index', ['periodo_id' => $periodo->id]))
            ->assertSessionHas('success');

        $ultimaSincronizacao = Cache::get(AceiteInscricaoService::chaveUltimaSincronizacao($periodo->id));
        $this->assertIsArray($ultimaSincronizacao);
        $this->assertSame('manual', $ultimaSincronizacao['origem'] ?? null);

        $this->assertSame(2, AceiteInscricao::query()->count());
        $this->assertSame(2, AceiteInscricao::query()->where('notificacao_status', 'agendada')->count());
        Queue::assertPushed(\App\Jobs\EnviarConviteAceiteJob::class, 2);

        $this->actingAs($admin)
            ->post(route('secretaria.aceites.reprocessar'), ['periodo_id' => $periodo->id])
            ->assertSessionHas('success');

        $this->assertSame(2, AceiteInscricao::query()->count());
        Queue::assertPushed(\App\Jobs\EnviarConviteAceiteJob::class, 2);

        foreach ($inscricoes as $inscricao) {
            $this->assertDatabaseHas('aceites_inscricoes', [
                'inscricao_id' => $inscricao->id,
                'periodo_id' => $periodo->id,
            ]);
        }
    }

    #[Test]
    public function sincronizacao_ignora_inscricao_com_analise_do_professor_incompleta(): void
    {
        Queue::fake();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $periodo = Periodo::factory()->create();
        $inscricao = Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            ]);

        $this->actingAs($admin)
            ->post(route('secretaria.aceites.reprocessar'), ['periodo_id' => $periodo->id]);

        $this->assertDatabaseMissing('aceites_inscricoes', ['inscricao_id' => $inscricao->id]);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function relatorio_exporta_somente_disciplinas_aceitas(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->verao()->create([
            'ano' => 2027,
            'semestre' => 1,
        ]);
        $inscricao = $this->criarInscricaoAprovada($periodo);

        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);
        $aceite = app(AceiteInscricaoService::class)->responder($aceite, ['obrigatoria', 'opcional_1']);

        $response = $this->actingAs($secretario)
            ->get(route('secretaria.aceites.relatorio', ['periodo_id' => $periodo->id]));

        $response->assertOk();
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $tempPath = tempnam(sys_get_temp_dir(), 'aceites_').'.xlsx';
        file_put_contents($tempPath, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tempPath);
            $sheet = $spreadsheet->getSheet(0);

            $this->assertSame('Aceites', $sheet->getTitle());
            $this->assertSame('ID inscrição', $sheet->getCell('A1')->getValue());
            $this->assertSame('Disciplinas aceitas', $sheet->getCell('M1')->getValue());
            $this->assertSame('Última resposta', $sheet->getCell('N1')->getValue());
            $this->assertSame('Status do aceite', $sheet->getCell('O1')->getValue());
            $this->assertSame('2027/1 — Verão', $sheet->getCell('B2')->getValue());
            $this->assertSame($inscricao->nome_completo, $sheet->getCell('C2')->getValue());
            $this->assertSame('Público externo', $sheet->getCell('L2')->getValue());
            $this->assertSame(2, $sheet->getHighestDataRow());

            $resumo = (string) $sheet->getCell('M2')->getValue();
            $this->assertStringContainsString($inscricao->disciplinaObrigatoria->codigo_completo, $resumo);
            $this->assertStringContainsString('Obrigatória', $resumo);
            $this->assertStringContainsString($inscricao->disciplinaOpcional1->codigo_completo, $resumo);
            $this->assertStringContainsString('Opcional 1', $resumo);

            $this->assertSame('Situação geral', $spreadsheet->getSheet(1)->getTitle());
        } finally {
            @unlink($tempPath);
        }
    }

    #[Test]
    public function relatorio_inclui_inscricao_sem_disciplinas_aceitas_como_linha_unica(): void
    {
        $secretario = User::factory()->create();
        $secretario->assignRole('Secretario');

        $periodo = Periodo::factory()->create();
        $inscricao = $this->criarInscricaoAprovada($periodo);

        $aceite = app(AceiteInscricaoService::class)->criarConvite($inscricao, false);
        app(AceiteInscricaoService::class)->responder($aceite, []);

        $response = $this->actingAs($secretario)
            ->get(route('secretaria.aceites.relatorio', ['periodo_id' => $periodo->id]));

        $response->assertOk();

        $tempPath = tempnam(sys_get_temp_dir(), 'aceites_').'.xlsx';
        file_put_contents($tempPath, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tempPath);
            $sheet = $spreadsheet->getSheet(0);

            $this->assertSame('Aceites', $sheet->getTitle());
            $this->assertSame(2, $sheet->getHighestDataRow());
            $this->assertSame($inscricao->id, $sheet->getCell('A2')->getValue());
            $this->assertSame('', (string) $sheet->getCell('M2')->getValue());
        } finally {
            @unlink($tempPath);
        }
    }

    private function criarInscricaoAprovada(Periodo $periodo): Inscricao
    {
        return Inscricao::factory()
            ->concluida()
            ->comTresDisciplinas($periodo)
            ->create([
                'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_1_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_opcional_2_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
                'aprovacao_obrigatoria_professor' => AprovacaoProfessorDisciplina::Aprovado,
                'aprovacao_opcional_1_professor' => AprovacaoProfessorDisciplina::Aprovado,
                'aprovacao_opcional_2_professor' => AprovacaoProfessorDisciplina::Aprovado,
            ]);
    }
}

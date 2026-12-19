<?php

namespace Tests\Feature;

use App\Enums\AprovacaoSecretariaDisciplina;
use App\Enums\InscricaoStatus;
use App\Enums\OrigemAtribuicaoDocente;
use App\Models\DisciplinaOfertada;
use App\Models\Inscricao;
use App\Models\Periodo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Contracts\Auditable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditoriaModelosCriticosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function modelos_criticos_sao_auditaveis(): void
    {
        $this->assertInstanceOf(Auditable::class, new Inscricao);
        $this->assertInstanceOf(Auditable::class, new Periodo);
        $this->assertInstanceOf(Auditable::class, new DisciplinaOfertada);
    }

    #[Test]
    public function periodo_registra_auditoria_de_criacao_e_atualizacao(): void
    {
        $periodo = Periodo::factory()->create([
            'nome' => 'Nome original',
        ]);

        $criacao = $periodo->audits()->where('event', 'created')->latest('id')->first();
        $this->assertNotNull($criacao);
        $this->assertSame('Nome original', $criacao->new_values['nome'] ?? null);
        $this->assertArrayNotHasKey('created_at', $criacao->new_values ?? []);

        $periodo->update(['nome' => 'Nome atualizado']);

        $atualizacao = $periodo->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertNotNull($atualizacao);
        $this->assertSame('Nome original', $atualizacao->old_values['nome'] ?? null);
        $this->assertSame('Nome atualizado', $atualizacao->new_values['nome'] ?? null);
    }

    #[Test]
    public function exclusao_de_periodo_registra_auditoria(): void
    {
        $periodo = Periodo::factory()->create(['nome' => 'Período excluído']);
        $periodoId = $periodo->id;

        $periodo->delete();

        $auditoria = $periodo->audits()
            ->where('event', 'deleted')
            ->latest('id')
            ->first();

        $this->assertNotNull($auditoria);
        $this->assertSame($periodoId, (int) $auditoria->auditable_id);
        $this->assertSame('Período excluído', $auditoria->old_values['nome'] ?? null);
    }

    #[Test]
    public function inscricao_registra_auditoria_de_aprovacao_e_exclui_dados_sensiveis(): void
    {
        $inscricao = Inscricao::factory()->concluida()->comTresDisciplinas()->create([
            'dados_etapa_2' => [
                'cpf' => '52998224725',
                'nome_mae' => 'Maria da Silva',
            ],
            'pix_qr_code' => '00020126580014BR.GOV.BCB.PIX',
        ]);

        $criacao = $inscricao->audits()->where('event', 'created')->latest('id')->first();
        $this->assertNotNull($criacao);
        $this->assertArrayNotHasKey('dados_etapa_2', $criacao->new_values ?? []);
        $this->assertArrayNotHasKey('pix_qr_code', $criacao->new_values ?? []);

        $inscricao->update([
            'aprovacao_obrigatoria_secretaria' => AprovacaoSecretariaDisciplina::Aprovado,
            'status' => InscricaoStatus::AprovadoSecretaria,
        ]);

        $atualizacao = $inscricao->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertNotNull($atualizacao);
        $this->assertSame('aprovado', $atualizacao->new_values['aprovacao_obrigatoria_secretaria'] ?? null);
        $this->assertSame('aprovado_secretaria', $atualizacao->new_values['status'] ?? null);
    }

    #[Test]
    public function disciplina_registra_auditoria_de_atribuicao_docente(): void
    {
        $disciplina = DisciplinaOfertada::factory()->create([
            'professor_nome' => null,
            'professor_email' => null,
            'professor_codpes' => null,
        ]);

        $disciplina->update([
            'professor_nome' => 'Ana Souza',
            'professor_email' => 'ana.souza@ime.usp.br',
            'professor_codpes' => 123456,
            'professor_atribuicao_origem' => OrigemAtribuicaoDocente::Manual,
        ]);

        $atualizacao = $disciplina->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertNotNull($atualizacao);
        $this->assertSame('Ana Souza', $atualizacao->new_values['professor_nome'] ?? null);
        $this->assertSame('ana.souza@ime.usp.br', $atualizacao->new_values['professor_email'] ?? null);
        $this->assertSame(123456, $atualizacao->new_values['professor_codpes'] ?? null);
        $this->assertArrayNotHasKey('ministrantes_replicado', $atualizacao->new_values ?? []);
    }
}

<?php

namespace Tests\Feature;

use App\Services\IntegracoesUspService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CheckIntegracoesUspCommandTest extends TestCase
{
    #[Test]
    public function comando_exibe_resultado_e_retorna_sucesso_quando_integracoes_estao_ok(): void
    {
        $service = $this->mock(IntegracoesUspService::class);

        $service->shouldReceive('verificarSenhaUnica')
            ->once()
            ->with(false)
            ->andReturn([
                'integracao' => 'Senha Única',
                'status' => 'OK',
                'detalhe' => 'Credenciais configuradas.',
            ]);

        $service->shouldReceive('verificarReplicado')
            ->once()
            ->with(false)
            ->andReturn([
                'integracao' => 'Replicado',
                'status' => 'OK',
                'detalhe' => 'Configurações presentes.',
            ]);

        $service->shouldReceive('verificarWspix')
            ->once()
            ->with(false)
            ->andReturn([
                'integracao' => 'WSPIX',
                'status' => 'OK',
                'detalhe' => 'Configurações presentes.',
            ]);

        $this->artisan('usp:check-integrations')
            ->expectsOutputToContain('Senha Única')
            ->expectsOutputToContain('Replicado')
            ->expectsOutputToContain('WSPIX')
            ->expectsOutputToContain('Todas as integrações verificadas estão OK.')
            ->assertSuccessful();
    }

    #[Test]
    public function comando_retorna_falha_quando_alguma_integracao_falha(): void
    {
        $service = $this->mock(IntegracoesUspService::class);

        $service->shouldReceive('verificarSenhaUnica')
            ->once()
            ->with(false)
            ->andReturn([
                'integracao' => 'Senha Única',
                'status' => 'FALHA',
                'detalhe' => 'Variáveis ausentes: SENHAUNICA_KEY.',
            ]);

        $service->shouldReceive('verificarReplicado')
            ->once()
            ->with(false)
            ->andReturn([
                'integracao' => 'Replicado',
                'status' => 'OK',
                'detalhe' => 'Configurações presentes.',
            ]);

        $service->shouldReceive('verificarWspix')
            ->once()
            ->with(false)
            ->andReturn([
                'integracao' => 'WSPIX',
                'status' => 'OK',
                'detalhe' => 'Configurações presentes.',
            ]);

        $this->artisan('usp:check-integrations')
            ->expectsOutputToContain('SENHAUNICA_KEY')
            ->expectsOutputToContain('Uma ou mais integrações apresentaram falha na verificação.')
            ->assertFailed();
    }

    #[Test]
    public function opcao_testar_conexao_e_repassada_para_os_servicos(): void
    {
        $service = $this->mock(IntegracoesUspService::class);

        $service->shouldReceive('verificarSenhaUnica')
            ->once()
            ->with(true)
            ->andReturn([
                'integracao' => 'Senha Única',
                'status' => 'OK',
                'detalhe' => 'Endpoint acessível.',
            ]);

        $service->shouldReceive('verificarReplicado')
            ->once()
            ->with(true)
            ->andReturn([
                'integracao' => 'Replicado',
                'status' => 'OK',
                'detalhe' => 'Conexão realizada com sucesso.',
            ]);

        $service->shouldReceive('verificarWspix')
            ->once()
            ->with(true)
            ->andReturn([
                'integracao' => 'WSPIX',
                'status' => 'OK',
                'detalhe' => 'Endpoint acessível.',
            ]);

        $this->artisan('usp:check-integrations', ['--testar-conexao' => true])
            ->assertSuccessful();
    }
}

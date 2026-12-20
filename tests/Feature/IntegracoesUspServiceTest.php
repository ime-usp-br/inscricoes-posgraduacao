<?php

namespace Tests\Feature;

use App\Services\IntegracoesUspService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class IntegracoesUspServiceTest extends TestCase
{
    #[Test]
    public function senha_unica_detecta_configuracao_incompleta(): void
    {
        config([
            'services.senhaunica.client_id' => null,
            'services.senhaunica.client_secret' => null,
            'senhaunica.callback_id' => null,
        ]);

        $resultado = app(IntegracoesUspService::class)->verificarSenhaUnica();

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('SENHAUNICA_KEY', $resultado['detalhe']);
        $this->assertStringContainsString('SENHAUNICA_SECRET', $resultado['detalhe']);
        $this->assertStringContainsString('SENHAUNICA_CALLBACK_ID', $resultado['detalhe']);
    }

    #[Test]
    public function senha_unica_confirma_credenciais_sem_testar_conexao(): void
    {
        $this->configurarSenhaUnica();

        $resultado = app(IntegracoesUspService::class)->verificarSenhaUnica();

        $this->assertSame('OK', $resultado['status']);
        $this->assertStringContainsString('não testada', $resultado['detalhe']);
    }

    #[Test]
    public function senha_unica_testa_endpoint_e_retorna_ok(): void
    {
        $this->configurarSenhaUnica();
        Http::fake(['*' => Http::response('', 200)]);

        $resultado = app(IntegracoesUspService::class)->verificarSenhaUnica(true);

        $this->assertSame('OK', $resultado['status']);
        $this->assertStringContainsString('HTTP 200', $resultado['detalhe']);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/request_token'));
    }

    #[Test]
    public function senha_unica_reporta_erro_http_do_endpoint(): void
    {
        $this->configurarSenhaUnica();
        Http::fake(['*' => Http::response('', 503)]);

        $resultado = app(IntegracoesUspService::class)->verificarSenhaUnica(true);

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('HTTP 503', $resultado['detalhe']);
    }

    #[Test]
    public function senha_unica_reporta_falha_de_conexao(): void
    {
        $this->configurarSenhaUnica();
        Http::fake(function (): never {
            throw new ConnectionException('timeout simulado');
        });

        $resultado = app(IntegracoesUspService::class)->verificarSenhaUnica(true);

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('timeout simulado', $resultado['detalhe']);
    }

    #[Test]
    public function replicado_detecta_configuracao_incompleta(): void
    {
        config([
            'replicado.host' => null,
            'replicado.port' => 0,
            'replicado.database' => null,
            'replicado.username' => null,
            'replicado.password' => null,
        ]);

        $resultado = app(IntegracoesUspService::class)->verificarReplicado();

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('REPLICADO_HOST', $resultado['detalhe']);
        $this->assertStringContainsString('REPLICADO_PORT', $resultado['detalhe']);
        $this->assertStringContainsString('REPLICADO_DATABASE', $resultado['detalhe']);
        $this->assertStringContainsString('REPLICADO_USERNAME', $resultado['detalhe']);
        $this->assertStringContainsString('REPLICADO_PASSWORD', $resultado['detalhe']);
    }

    #[Test]
    public function replicado_confirma_configuracao_sem_testar_conexao(): void
    {
        $this->configurarReplicado();

        $resultado = app(IntegracoesUspService::class)->verificarReplicado();

        $this->assertSame('OK', $resultado['status']);
        $this->assertStringContainsString('não testada', $resultado['detalhe']);
    }

    #[Test]
    public function replicado_testa_conexao_com_sucesso(): void
    {
        $this->configurarReplicado();

        $service = new class extends IntegracoesUspService
        {
            /** @var array<string, mixed> */
            public array $configRecebida = [];

            protected function executarPingReplicado(array $config): void
            {
                $this->configRecebida = $config;
            }
        };

        $resultado = $service->verificarReplicado(true);

        $this->assertSame('OK', $resultado['status']);
        $this->assertStringContainsString('realizada com sucesso', $resultado['detalhe']);
        $this->assertSame('replicado.example', $service->configRecebida['host'] ?? null);
        $this->assertSame(1433, $service->configRecebida['port'] ?? null);
        $this->assertSame('replicado', $service->configRecebida['database'] ?? null);
        $this->assertSame('usuario', $service->configRecebida['username'] ?? null);
        $this->assertSame('segredo', $service->configRecebida['password'] ?? null);
    }

    #[Test]
    public function replicado_reporta_falha_de_conexao(): void
    {
        $this->configurarReplicado();

        $service = new class extends IntegracoesUspService
        {
            protected function executarPingReplicado(array $config): void
            {
                throw new RuntimeException('sem rota para o replicado');
            }
        };

        $resultado = $service->verificarReplicado(true);

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('sem rota para o replicado', $resultado['detalhe']);
    }

    #[Test]
    public function wspix_detecta_configuracao_incompleta(): void
    {
        config([
            'wspix.base_url' => null,
            'wspix.username' => null,
            'wspix.password' => null,
            'wspix.webhook_token' => null,
        ]);

        $resultado = app(IntegracoesUspService::class)->verificarWspix();

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('WSPIX_BASE_URL', $resultado['detalhe']);
        $this->assertStringContainsString('WSPIX_USERNAME', $resultado['detalhe']);
        $this->assertStringContainsString('WSPIX_PASSWORD', $resultado['detalhe']);
        $this->assertStringContainsString('WSPIX_WEBHOOK_TOKEN', $resultado['detalhe']);
    }

    #[Test]
    public function wspix_confirma_configuracao_sem_testar_conexao(): void
    {
        $this->configurarWspix();

        $resultado = app(IntegracoesUspService::class)->verificarWspix();

        $this->assertSame('OK', $resultado['status']);
        $this->assertStringContainsString('não testada', $resultado['detalhe']);
    }

    #[Test]
    public function wspix_testa_endpoint_com_credenciais_e_retorna_ok(): void
    {
        $this->configurarWspix();
        Http::fake(['*' => Http::response('', 200)]);

        $resultado = app(IntegracoesUspService::class)->verificarWspix(true);

        $this->assertSame('OK', $resultado['status']);
        $this->assertStringContainsString('HTTP 200', $resultado['detalhe']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://wspix.example/api'
            && $request->hasHeader('X-Username', 'usuario-wspix')
            && $request->hasHeader('X-Password', 'segredo-wspix'));
    }

    #[Test]
    public function wspix_reporta_erro_http_do_endpoint(): void
    {
        $this->configurarWspix();
        Http::fake(['*' => Http::response('', 502)]);

        $resultado = app(IntegracoesUspService::class)->verificarWspix(true);

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('HTTP 502', $resultado['detalhe']);
    }

    #[Test]
    public function wspix_reporta_falha_de_conexao(): void
    {
        $this->configurarWspix();
        Http::fake(function (): never {
            throw new ConnectionException('timeout wspix');
        });

        $resultado = app(IntegracoesUspService::class)->verificarWspix(true);

        $this->assertSame('FALHA', $resultado['status']);
        $this->assertStringContainsString('timeout wspix', $resultado['detalhe']);
    }

    private function configurarSenhaUnica(): void
    {
        config([
            'services.senhaunica.client_id' => 'chave-teste',
            'services.senhaunica.client_secret' => 'segredo-teste',
            'senhaunica.callback_id' => 'callback-teste',
            'senhaunica.dev' => 'no',
        ]);
    }

    private function configurarReplicado(): void
    {
        config([
            'replicado.host' => 'replicado.example',
            'replicado.port' => 1433,
            'replicado.database' => 'replicado',
            'replicado.username' => 'usuario',
            'replicado.password' => 'segredo',
            'replicado.timeout' => 5,
        ]);
    }

    private function configurarWspix(): void
    {
        config([
            'wspix.base_url' => 'https://wspix.example/api/',
            'wspix.username' => 'usuario-wspix',
            'wspix.password' => 'segredo-wspix',
            'wspix.webhook_token' => 'token-webhook',
        ]);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RateLimitingRotasPublicasTest extends TestCase
{
    #[Test]
    public function rotas_publicas_do_candidato_possuem_throttle(): void
    {
        $rotas = [
            'inscricao.etapa1',
            'inscricao.etapa2',
            'inscricao.etapa3',
            'inscricao.reiniciar',
            'inscricao.acompanhar',
            'inscricao.acompanhar.retomar',
            'inscricao.pagamento',
            'inscricao.pagamento.assinada',
            'inscricao.pagamento.gerar',
            'inscricao.pagamento.verificar',
            'inscricao.isencao.show',
            'inscricao.isencao.assinada',
            'inscricao.isencao.edit',
            'inscricao.isencao.store',
            'inscricao.isencao.update',
            'inscricao.isencao.cancelar',
            'inscricao.isencao.documento',
            'inscricao.isencao.documento.assinado',
            'inscricao.aceite.show',
            'inscricao.aceite.store',
        ];

        foreach ($rotas as $nome) {
            $rota = Route::getRoutes()->getByName($nome);

            $this->assertNotNull($rota, "A rota {$nome} não foi encontrada.");
            $this->assertContains(
                'throttle:candidato-publico',
                $rota->gatherMiddleware(),
                "A rota {$nome} não possui o middleware de rate limiting."
            );
        }
    }

    #[Test]
    public function limite_publico_bloqueia_excesso_por_rota_e_ip(): void
    {
        config(['inscricoes.throttle_publico_por_minuto' => 2]);

        $this->post(route('inscricao.reiniciar'))->assertStatus(302);
        $this->post(route('inscricao.reiniciar'))->assertStatus(302);
        $this->post(route('inscricao.reiniciar'))->assertStatus(429);

        $this->post(route('inscricao.pagamento.gerar'))->assertStatus(302);
        $this->post(route('inscricao.pagamento.gerar'))->assertStatus(302);
        $this->post(route('inscricao.pagamento.gerar'))->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->post(route('inscricao.reiniciar'))
            ->assertStatus(302);
    }
}

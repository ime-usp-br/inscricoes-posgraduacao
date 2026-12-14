<?php

namespace Database\Factories;

use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Models\AceiteInscricao;
use App\Models\Inscricao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AceiteInscricao>
 */
class AceiteInscricaoFactory extends Factory
{
    protected $model = AceiteInscricao::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inscricao_id' => Inscricao::factory(),
            'periodo_id' => null,
            'status' => AceiteInscricaoStatus::Pendente,
            'prazo_aceite_em' => now()->addDays(5)->endOfDay(),
            'notificacao_status' => AceiteNotificacaoStatus::NaoEnviada,
            'notificacao_agendada_em' => null,
            'notificacao_enviada_em' => null,
            'notificacao_falhou_em' => null,
            'notificacao_erro' => null,
            'notificacao_tentativas' => 0,
            'lembrete_status' => AceiteNotificacaoStatus::NaoEnviada,
            'lembrete_agendado_em' => null,
            'lembrete_enviado_em' => null,
            'lembrete_falhou_em' => null,
            'lembrete_erro' => null,
            'lembrete_tentativas' => 0,
            'respondido_em' => null,
            'ip_origem' => null,
            'user_agent' => null,
            'cancelado_em' => null,
            'motivo_cancelamento' => null,
        ];
    }

    public function paraInscricao(Inscricao $inscricao): static
    {
        return $this->state(fn (): array => [
            'inscricao_id' => $inscricao->id,
            'periodo_id' => $inscricao->periodo_id,
        ]);
    }

    public function pendente(): static
    {
        return $this->state(fn (): array => [
            'status' => AceiteInscricaoStatus::Pendente,
        ]);
    }

    public function respondido(): static
    {
        return $this->state(fn (): array => [
            'status' => AceiteInscricaoStatus::Respondido,
            'respondido_em' => now(),
        ]);
    }

    public function expirado(): static
    {
        return $this->state(fn (): array => [
            'status' => AceiteInscricaoStatus::Expirado,
            'prazo_aceite_em' => now()->subDay()->endOfDay(),
        ]);
    }

    public function notificacaoEnviada(): static
    {
        return $this->state(fn (): array => [
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now()->subDay(),
            'notificacao_tentativas' => 1,
        ]);
    }
}

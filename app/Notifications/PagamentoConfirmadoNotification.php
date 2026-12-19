<?php

namespace App\Notifications;

use App\Models\Inscricao;
use App\Notifications\Concerns\WithEmailLogging;
use App\Support\LinksInscricao;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PagamentoConfirmadoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @use WithEmailLogging<Inscricao> */
    use WithEmailLogging;

    public function __construct(
        private readonly Inscricao $inscricao,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  Inscricao  $notifiable
     */
    protected function toMailMessage($notifiable): MailMessage
    {
        $inscricao = $this->inscricao->fresh(['periodo']) ?? $this->inscricao;
        $periodoLabel = $inscricao->periodo?->nomeExibicao() ?? 'período atual';
        $nome = filled($inscricao->nome_completo) ? $inscricao->nome_completo : 'candidato';

        $message = (new MailMessage)
            ->subject('Pagamento confirmado — '.$periodoLabel)
            ->greeting('Olá, '.$nome.',');

        $message->line('Confirmamos o recebimento do pagamento da sua inscrição no período '.$periodoLabel.'.');

        if ($inscricao->pix_valor !== null) {
            $message->line('Valor pago: R$ '.number_format((float) $inscricao->pix_valor, 2, ',', '.').'.');
        }

        if ($inscricao->pix_pago_em !== null) {
            $message->line('Pagamento confirmado em '.$inscricao->pix_pago_em->format('d/m/Y H:i').'.');
        }

        $message->line('As disciplinas com taxa de inscrição foram marcadas como pagas e sua inscrição seguirá para análise.')
            ->line('Acompanhe sua inscrição: '.LinksInscricao::acompanhamento($inscricao));

        return $message->line('Em caso de dúvidas, entre em contato com a secretaria.');
    }
}

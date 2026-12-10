<?php

namespace App\Notifications;

use App\Models\Inscricao;
use App\Models\SolicitacaoIsencao;
use App\Notifications\Concerns\WithEmailLogging;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class SolicitacaoIsencaoEnviada extends Notification implements ShouldQueue
{
    use Queueable;

    /** @use WithEmailLogging<SolicitacaoIsencao> */
    use WithEmailLogging;

    public function __construct(
        private readonly SolicitacaoIsencao $solicitacao,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMailMessage($notifiable): MailMessage
    {
        return $this->buildMail($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->buildMail($notifiable);
    }

    private function buildMail(object $notifiable): MailMessage
    {
        $inscricao = $this->solicitacao->inscricao ?? Inscricao::find($this->solicitacao->inscricao_id);
        $validadeDias = config('isencao.link_validade_dias', 30);
        $nome = $inscricao->nome_completo ?? $notifiable->name ?? 'candidato';
        $nome = is_string($nome) ? $nome : 'candidato';

        try {
            $expira = $inscricao?->prazoPagamento() ?? now()->addDays(is_scalar($validadeDias) ? (int) $validadeDias : 30);
            $url = $inscricao
                ? URL::temporarySignedRoute('inscricao.isencao.assinada', $expira, ['inscricao' => $inscricao->id])
                : route('inscricao.isencao.show');
        } catch (\Throwable) {
            $url = route('inscricao.isencao.show');
        }

        return (new MailMessage)
            ->subject('Solicitação de isenção recebida')
            ->greeting('Olá, '.$nome.',')
            ->line('Recebemos sua solicitação de isenção da taxa de inscrição.')
            ->line('A secretaria analisará o pedido e você será notificado sobre a decisão.')
            ->action('Acompanhar solicitação', $url)
            ->line('Caso já tenha dúvida, acompanhe o status pelo link acima.');
    }
}

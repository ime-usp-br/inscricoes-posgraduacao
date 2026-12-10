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

class SolicitacaoIsencaoDecidida extends Notification implements ShouldQueue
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
        $aprovada = $this->solicitacao->status->value === 'aprovada';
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

        $message = (new MailMessage)
            ->subject($aprovada ? 'Solicitação de isenção aprovada' : 'Solicitação de isenção reprovada')
            ->greeting('Olá, '.$nome.',');

        if ($aprovada) {
            $prazoPagamentoDias = config('isencao.prazo_pagamento_dias', 5);
            $prazoPagamentoDias = is_scalar($prazoPagamentoDias) ? (int) $prazoPagamentoDias : 5;

            $message->line('Sua solicitação de isenção foi aprovada pela secretaria.')
                ->line('As disciplinas solicitadas estão isentas da taxa de inscrição.')
                ->line('Você tem '.$prazoPagamentoDias.' dias corridos para gerar o Pix e efetuar o pagamento.');

            try {
                $expira = $inscricao?->prazoPagamento() ?? now()->addDays(30);
                $urlAssinada = URL::temporarySignedRoute('inscricao.pagamento.assinada', $expira, ['inscricao' => $inscricao?->id]);
                $message->action('Pagar via link assinado', $urlAssinada);
            } catch (\Throwable) {
                $message->action('Acessar página de pagamento', route('inscricao.pagamento'));
            }
        } else {
            $message->line('Sua solicitação de isenção foi reprovada pela secretaria.');
            if ($this->solicitacao->motivo_reprovacao) {
                $message->line('Motivo: '.$this->solicitacao->motivo_reprovacao);
            }
        }

        if ($this->solicitacao->resposta_secretaria) {
            $message->line('Resposta da secretaria: '.$this->solicitacao->resposta_secretaria);
        }

        if (! $aprovada) {
            $message->line('Caso o prazo esteja aberto, você pode seguir com o pagamento da taxa pelo link abaixo.');
        }

        return $message
            ->action('Ver solicitação', $url)
            ->line('Em caso de dúvidas, entre em contato com a secretaria.');
    }
}

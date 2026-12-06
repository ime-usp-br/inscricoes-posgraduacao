<?php

namespace App\Notifications;

use App\Models\Inscricao;
use App\Models\SolicitacaoIsencao;
use App\Models\User;
use App\Notifications\Concerns\WithEmailLogging;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SolicitacaoIsencaoRecebida extends Notification implements ShouldQueue
{
    use Queueable;

    /** @use WithEmailLogging<User> */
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
        $url = route('inscricoes.show', $inscricao);
        $nome = $notifiable->name ?? 'secretaria';
        $nome = is_string($nome) ? $nome : 'secretaria';
        $nomeCandidato = $inscricao->nome_completo ?? null;
        $nomeCandidato = is_string($nomeCandidato) ? $nomeCandidato : '—';
        $emailCandidato = $inscricao->email ?? null;
        $emailCandidato = is_string($emailCandidato) ? $emailCandidato : '—';

        return (new MailMessage)
            ->subject('Nova solicitação de isenção para análise')
            ->greeting('Olá, '.$nome.',')
            ->line('Foi recebida uma nova solicitação de isenção.')
            ->line('Candidato: '.$nomeCandidato)
            ->line('E-mail: '.$emailCandidato)
            ->action('Analisar solicitação', $url)
            ->line('Acesse a inscrição para avaliar e decidir sobre a isenção.');
    }
}

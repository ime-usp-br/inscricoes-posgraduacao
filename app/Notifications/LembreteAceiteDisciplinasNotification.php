<?php

namespace App\Notifications;

use App\Models\AceiteInscricao;
use App\Notifications\Concerns\WithEmailLogging;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class LembreteAceiteDisciplinasNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @use WithEmailLogging<AceiteInscricao> */
    use WithEmailLogging;

    public function __construct(
        private readonly AceiteInscricao $aceite,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  AceiteInscricao  $notifiable
     */
    protected function toMailMessage($notifiable): MailMessage
    {
        $aceite = $this->aceite;
        $aceite->loadMissing([
            'inscricao.periodo',
            'inscricao.disciplinaObrigatoria',
            'inscricao.disciplinaOpcional1',
            'inscricao.disciplinaOpcional2',
            'disciplinas',
        ]);

        $inscricao = $aceite->inscricao;
        $periodo = $inscricao?->periodo;
        $periodoLabel = $periodo !== null ? $periodo->ano.'/'.$periodo->semestre : 'período atual';
        $nome = $inscricao?->nome_completo ?: 'candidato';
        $pendentes = $aceite->disciplinasPendentesDeDecisao();

        $message = (new MailMessage)
            ->subject('Último dia para confirmar seu aceite — '.$periodoLabel)
            ->greeting('Olá, '.$nome.',');

        $message->line('Hoje é o último dia para confirmar seu aceite de disciplinas.');

        if ($pendentes !== []) {
            $message->line('Ainda precisam da sua confirmação:');

            foreach ($pendentes as $item) {
                $message->line(sprintf(
                    '- %s — %s',
                    $item['disciplina']->codigo_completo,
                    $item['disciplina']->nome
                ));
            }
        } else {
            $message->line('Houve alteração nas disciplinas da sua inscrição. Confira o resumo atualizado no link abaixo.');
        }

        $message->action('Confirmar meu aceite', $this->urlAceite($aceite))
            ->line('Prazo final: '.$this->prazoLabel($aceite).'.')
            ->line('Este link é pessoal e intransferível. Não compartilhe com terceiros.');

        return $message;
    }

    private function urlAceite(AceiteInscricao $aceite): string
    {
        $inscricao = $aceite->inscricao;

        if ($inscricao === null || $aceite->prazo_aceite_em === null) {
            return route('home');
        }

        return URL::temporarySignedRoute('inscricao.aceite.show', $aceite->prazo_aceite_em, [
            'inscricao' => $inscricao->id,
        ]);
    }

    private function prazoLabel(AceiteInscricao $aceite): string
    {
        return $aceite->prazo_aceite_em?->format('d/m/Y H:i') ?? 'em breve';
    }
}

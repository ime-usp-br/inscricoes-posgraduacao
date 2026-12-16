<?php

namespace App\Notifications;

use App\Models\AceiteInscricao;
use App\Notifications\Concerns\WithEmailLogging;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class ConviteAceiteDisciplinasNotification extends Notification implements ShouldQueue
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
        ]);

        $inscricao = $aceite->inscricao;
        $periodo = $inscricao?->periodo;
        $periodoLabel = $periodo !== null ? $periodo->ano.'/'.$periodo->semestre : 'período atual';
        $nome = $inscricao?->nome_completo ?: 'candidato';
        $url = $this->urlAceite($aceite);

        $message = (new MailMessage)
            ->subject('Aceite das disciplinas aprovadas — '.$periodoLabel)
            ->greeting('Olá, '.$nome.',');

        $message->line('Sua inscrição foi aprovada e já está disponível para o aceite das disciplinas.')
            ->line('Você pode aceitar no máximo '.AceiteInscricao::MAX_DISCIPLINAS_ACEITAS.' disciplinas.')
            ->line('O resumo abaixo considera as resoluções mais recentes. O link é atualizado automaticamente até o fim do prazo.');

        foreach ($inscricao?->disciplinasComResolucaoFinal() ?? [] as $item) {
            $message->line(sprintf(
                '- %s — %s: %s',
                $item['disciplina']->codigo_completo,
                $item['disciplina']->nome,
                $this->resultadoLabel($item['resultado'])
            ));
        }

        $message->action('Escolher disciplinas', $url)
            ->line('Prazo para responder: '.$this->prazoLabel($aceite).'.')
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

    private function resultadoLabel(string $resultado): string
    {
        return match ($resultado) {
            'aprovada' => 'Aprovada',
            'reprovada_secretaria' => 'Reprovada pela Secretaria',
            'reprovada_professor' => 'Reprovada pelo professor',
            default => 'Em análise',
        };
    }
}

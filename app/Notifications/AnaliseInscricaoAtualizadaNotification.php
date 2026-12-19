<?php

namespace App\Notifications;

use App\Enums\InscricaoStatus;
use App\Models\Inscricao;
use App\Notifications\Concerns\WithEmailLogging;
use App\Support\LinksInscricao;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AnaliseInscricaoAtualizadaNotification extends Notification implements ShouldQueue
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
        $inscricao = $this->inscricao->fresh([
            'periodo',
            'disciplinaObrigatoria',
            'disciplinaOpcional1',
            'disciplinaOpcional2',
        ]) ?? $this->inscricao;

        $periodoLabel = $inscricao->periodo?->nomeExibicao() ?? 'período atual';
        $nome = filled($inscricao->nome_completo) ? $inscricao->nome_completo : 'candidato';
        $status = $inscricao->status;

        $assunto = match ($status) {
            InscricaoStatus::AprovadoSecretaria => 'Inscrição aprovada pela Secretaria — '.$periodoLabel,
            InscricaoStatus::ReprovadoSecretaria => 'Inscrição reprovada pela Secretaria — '.$periodoLabel,
            InscricaoStatus::AprovadoProfessor => 'Inscrição aprovada pelo professor — '.$periodoLabel,
            InscricaoStatus::ReprovadoProfessor => 'Inscrição reprovada pelo professor — '.$periodoLabel,
            default => 'Atualização da inscrição — '.$periodoLabel,
        };

        $message = (new MailMessage)
            ->subject($assunto)
            ->greeting('Olá, '.$nome.',');

        $message->line('Sua inscrição no período '.$periodoLabel.' foi atualizada.')
            ->line('Situação atual: '.$inscricao->statusLabel().'.');

        $disciplinas = $inscricao->disciplinasComResolucaoFinal();
        if ($disciplinas !== []) {
            $message->line('Resumo das disciplinas:');
            foreach ($disciplinas as $item) {
                $message->line(sprintf(
                    '- %s — %s: %s',
                    $item['disciplina']->codigo_completo,
                    $item['disciplina']->nome,
                    $this->resultadoLabel($item['resultado']),
                ));
            }
        }

        if ($status === InscricaoStatus::ReprovadoSecretaria) {
            if (filled($inscricao->justificativa_reprovacao_secretaria)) {
                $message->line('Motivo informado pela Secretaria: '.$inscricao->justificativa_reprovacao_secretaria);
            }
        } elseif ($status === InscricaoStatus::AprovadoSecretaria) {
            $message->line('Sua inscrição aguarda a análise dos professores.');
        } elseif ($status === InscricaoStatus::AprovadoProfessor) {
            $message->line('Sua inscrição foi aprovada pelo professor. As próximas orientações serão enviadas por e-mail.');
        } elseif ($status === InscricaoStatus::ReprovadoProfessor) {
            $message->line('Sua inscrição foi reprovada pelo professor.');
        }

        $message->line('Acompanhe sua inscrição: '.LinksInscricao::acompanhamento($inscricao));

        return $message->line('Em caso de dúvidas, entre em contato com a secretaria.');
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

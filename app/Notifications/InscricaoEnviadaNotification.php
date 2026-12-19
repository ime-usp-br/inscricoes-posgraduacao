<?php

namespace App\Notifications;

use App\Models\Inscricao;
use App\Notifications\Concerns\WithEmailLogging;
use App\Support\LinksInscricao;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Throwable;

class InscricaoEnviadaNotification extends Notification implements ShouldQueue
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

        $message = (new MailMessage)
            ->subject('Inscrição recebida — '.$periodoLabel)
            ->greeting('Olá, '.$nome.',');

        $message->line('Recebemos sua inscrição no período '.$periodoLabel.'. Protocolo: #'.$inscricao->id.'.');

        $disciplinas = $inscricao->disciplinasComResolucaoFinal();
        if ($disciplinas !== []) {
            $message->line('Disciplinas selecionadas:');
            foreach ($disciplinas as $item) {
                $message->line('- '.$item['disciplina']->codigo_completo.' — '.$item['disciplina']->nome);
            }
        }

        if ($inscricao->temPagamentoPendente()) {
            $message->line('Sua inscrição possui disciplinas com taxa. Para concluir, efetue o pagamento via Pix pelo link abaixo.');

            try {
                $expira = $inscricao->prazoPagamento() ?? now()->addDays(30);
                $url = URL::temporarySignedRoute('inscricao.pagamento.assinada', $expira, [
                    'inscricao' => $inscricao->id,
                ]);
                $message->action('Pagar inscrição', $url);
            } catch (Throwable) {
                // Mantém o e-mail informativo mesmo se a rota ainda não estiver disponível.
            }
        } else {
            $message->line('Não há pagamento pendente para sua inscrição. Ela seguirá para análise da Secretaria e dos professores.');
        }

        $message->line('Acompanhe sua inscrição: '.LinksInscricao::acompanhamento($inscricao));

        return $message->line('Em caso de dúvidas, entre em contato com a secretaria.');
    }
}

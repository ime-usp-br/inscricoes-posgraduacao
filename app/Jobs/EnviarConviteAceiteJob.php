<?php

namespace App\Jobs;

use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Models\AceiteInscricao;
use App\Notifications\ConviteAceiteDisciplinasNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class EnviarConviteAceiteJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $aceiteId,
    ) {}

    public function uniqueId(): string
    {
        return 'aceite-convite-'.$this->aceiteId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $aceite = AceiteInscricao::query()->find($this->aceiteId);

        if ($aceite === null) {
            return;
        }

        $aceite->loadMissing('inscricao.periodo');

        if (
            $aceite->status !== AceiteInscricaoStatus::Pendente
            || $aceite->notificacao_status !== AceiteNotificacaoStatus::Agendada
        ) {
            return;
        }

        $inicioAceite = $aceite->inscricao?->periodo?->data_inicio_aceite;

        if (
            $inicioAceite === null
            || now()->lessThan($inicioAceite)
            || $aceite->prazo_aceite_em === null
            || now()->greaterThan($aceite->prazo_aceite_em)
        ) {
            $aceite->fill([
                'notificacao_status' => AceiteNotificacaoStatus::NaoEnviada,
                'notificacao_agendada_em' => null,
            ])->save();

            return;
        }

        if (! filled($aceite->inscricao?->email)) {
            $aceite->fill([
                'notificacao_status' => AceiteNotificacaoStatus::NaoEnviada,
            ])->save();

            return;
        }

        Notification::sendNow($aceite, new ConviteAceiteDisciplinasNotification($aceite));

        $aceite->fill([
            'notificacao_status' => AceiteNotificacaoStatus::Enviada,
            'notificacao_enviada_em' => now(),
            'notificacao_falhou_em' => null,
            'notificacao_erro' => null,
            'notificacao_tentativas' => $aceite->notificacao_tentativas + 1,
        ])->save();
    }

    public function failed(Throwable $exception): void
    {
        $aceite = AceiteInscricao::query()->find($this->aceiteId);

        if ($aceite === null) {
            return;
        }

        $aceite->fill([
            'notificacao_status' => AceiteNotificacaoStatus::Falhou,
            'notificacao_falhou_em' => now(),
            'notificacao_erro' => mb_substr($exception->getMessage(), 0, 1000),
            'notificacao_tentativas' => $aceite->notificacao_tentativas + 1,
        ])->save();

        Log::warning('Falha ao enviar convite de aceite.', [
            'aceite_id' => $this->aceiteId,
            'erro' => $exception->getMessage(),
        ]);
    }
}

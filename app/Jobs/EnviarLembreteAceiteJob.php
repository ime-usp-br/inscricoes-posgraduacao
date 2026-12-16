<?php

namespace App\Jobs;

use App\Enums\AceiteInscricaoStatus;
use App\Enums\AceiteNotificacaoStatus;
use App\Models\AceiteInscricao;
use App\Notifications\LembreteAceiteDisciplinasNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class EnviarLembreteAceiteJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $aceiteId,
    ) {}

    public function uniqueId(): string
    {
        return 'aceite-lembrete-'.$this->aceiteId;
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

        $aceite->loadMissing([
            'inscricao.periodo',
            'inscricao.disciplinaObrigatoria',
            'inscricao.disciplinaOpcional1',
            'inscricao.disciplinaOpcional2',
            'disciplinas',
        ]);

        $inicioAceite = $aceite->inscricao?->periodo?->data_inicio_aceite;

        if (
            $aceite->lembrete_status !== AceiteNotificacaoStatus::Agendada
            || in_array($aceite->status, [AceiteInscricaoStatus::Expirado, AceiteInscricaoStatus::Cancelado], true)
            || $inicioAceite === null
            || now()->lessThan($inicioAceite)
            || $aceite->prazo_aceite_em === null
            || now()->greaterThan($aceite->prazo_aceite_em)
        ) {
            return;
        }

        if (! filled($aceite->inscricao?->email)) {
            $aceite->fill([
                'lembrete_status' => AceiteNotificacaoStatus::NaoEnviada,
            ])->save();

            return;
        }

        Notification::sendNow($aceite, new LembreteAceiteDisciplinasNotification($aceite));

        $aceite->fill([
            'lembrete_status' => AceiteNotificacaoStatus::Enviada,
            'lembrete_enviado_em' => now(),
            'lembrete_falhou_em' => null,
            'lembrete_erro' => null,
            'lembrete_tentativas' => $aceite->lembrete_tentativas + 1,
        ])->save();
    }

    public function failed(Throwable $exception): void
    {
        $aceite = AceiteInscricao::query()->find($this->aceiteId);

        if ($aceite === null) {
            return;
        }

        $aceite->fill([
            'lembrete_status' => AceiteNotificacaoStatus::Falhou,
            'lembrete_falhou_em' => now(),
            'lembrete_erro' => mb_substr($exception->getMessage(), 0, 1000),
            'lembrete_tentativas' => $aceite->lembrete_tentativas + 1,
        ])->save();

        Log::warning('Falha ao enviar lembrete de aceite.', [
            'aceite_id' => $this->aceiteId,
            'erro' => $exception->getMessage(),
        ]);
    }
}
